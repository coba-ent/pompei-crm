<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConfiguracion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Models\Venta;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use App\Services\MercadoLibre\Mensajeria\RecepcionMensajeMercadoLibre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Bot\PreparaFactura;
use Tests\TestCase;

/** Spec 127 (T004, T014, T027): subir, guardar y ver archivos. */
class AdjuntosTest extends TestCase
{
    use PreparaFactura, RefreshDatabase;

    private function conAdjunto(string $tipo, bool $peligroso = false): string
    {
        $m = $this->mensaje('mirá [Adjunto: ver en Mercado Libre]');
        $m->update(['adjuntos' => [['id' => '1_abc', 'nombre' => 'foto "rota".jpg', 'tipo' => $tipo, 'tamano' => 10, 'peligroso' => $peligroso]]]);

        return "/mensajeria/mensajes/{$m->id}/adjunto/0";
    }

    private function usuario(string ...$permisos): User
    {
        $rol = Rol::create(['nombre' => 'Rol '.implode($permisos)]);
        $rol->permisos()->attach(Permiso::whereIn('codigo', $permisos)->pluck('id'));
        $usuario = User::factory()->create();
        $usuario->roles()->attach($rol->id);

        return $usuario;
    }

    public function test_subir_renueva_el_token_reintenta_y_no_guarda_el_contenido(): void
    {
        $this->prepararMensajeria();
        $codigos = [401, 503, 201];
        Http::fake([
            '*/oauth/token' => Http::response(['access_token' => 'nuevo', 'refresh_token' => 'r2', 'expires_in' => 21600]),
            '*/messages/attachments*' => function () use (&$codigos) {
                return Http::response(['id' => 'x.pdf'], array_shift($codigos));
            },
        ]);
        $subir = fn () => app(ClienteMercadoLibre::class)->subirArchivo('op', '/messages/attachments?tag=post_sale&site_id=MLA', 'F.pdf', '%PDF-secreto');

        $this->assertSame('x.pdf', $subir()->datos['id']);
        Http::assertSent(fn (Request $p) => $p->isMultipart() && $p->hasHeader('Authorization', 'Bearer nuevo') && str_contains($p->body(), 'filename="F.pdf"'));

        MercadoLibreConfiguracion::actual()->update(['modo_solo_lectura' => true]);
        $antes = count(Http::recorded());
        $this->assertTrue($subir()->fallo());
        $this->assertCount($antes, Http::recorded());

        $log = DB::table('ml_operaciones_log')->get();
        $this->assertNotEmpty($log);
        $this->assertStringNotContainsString('secreto', $log->toJson());
    }

    public function test_guarda_los_adjuntos_y_al_reimportar_completa_sin_duplicar(): void
    {
        $this->prepararBot();
        $crudo = fn (string $id, array $extra = []) => ['id' => $id, 'from' => ['user_id' => 987], 'text' => 'mirá', 'message_date' => ['created' => '2026-12-14T10:00:00Z']] + $extra;
        $adjuntos = [
            ['filename' => '9_f.jpeg', 'original_filename' => 'foto.jpeg', 'type' => 'image/jpeg', 'size' => 5, 'potential_security_threat' => false],
            ['original_filename' => 'sin id, no se puede pedir.jpg'],
        ];
        $registrar = fn (array $mensajes) => app(RecepcionMensajeMercadoLibre::class)->registrarMensajesPost($mensajes, '555000111');

        $registrar([$crudo('a1')]);
        $this->assertNull(MercadoLibreMensaje::sole()->adjuntos);

        $registrar([$crudo('a1', ['message_attachments' => $adjuntos]), $crudo('a2', ['attachments' => $adjuntos])]);
        $this->assertDatabaseCount('ml_mensajes', 2);
        foreach (MercadoLibreMensaje::all() as $m) {
            $this->assertEquals([['id' => '9_f.jpeg', 'nombre' => 'foto.jpeg', 'tipo' => 'image/jpeg', 'tamano' => 5, 'peligroso' => false]], $m->adjuntos);
        }
    }

    public function test_imagen_en_pantalla_y_lo_demas_como_descarga(): void
    {
        $this->prepararBot();
        Http::fake(['api.mercadolibre.com/messages/attachments/*' => Http::response('BYTES', 200, ['Content-Type' => 'text/html'])]);

        $r = $this->get($this->conAdjunto('image/jpeg'))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('BYTES', $r->getContent());
        $this->assertSame('inline; filename="foto _rota_.jpg"', $r->headers->get('Content-Disposition'));
        Http::assertSent(fn (Request $p) => str_contains($p->url(), '/messages/attachments/1_abc') && str_contains($p->url(), 'tag=post_sale') && str_contains($p->url(), 'site_id=MLA'));

        foreach (['text/html', 'image/svg+xml', 'image/heic'] as $tipo) {
            $r = $this->get($this->conAdjunto($tipo))->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
            $this->assertStringStartsWith('attachment', $r->headers->get('Content-Disposition'));
        }
    }

    public function test_archivo_peligroso_inexistente_caido_y_sin_permiso(): void
    {
        $this->prepararBot();
        Http::fake(['api.mercadolibre.com/messages/attachments/*' => Http::response(['message' => 'no'], 404)]);

        $this->get($this->conAdjunto('application/pdf', peligroso: true))->assertForbidden();
        Http::assertNotSent(fn (Request $p) => str_contains($p->url(), '/messages/attachments'));

        $url = $this->conAdjunto('application/pdf');
        $this->get(str_replace('/adjunto/0', '/adjunto/7', $url))->assertNotFound();
        $this->get($url)->assertStatus(502);

        $this->actingAs($this->usuario())->getJson($url)->assertForbidden();
    }

    public function test_ver_la_factura_de_la_sugerencia_y_ninguna_otra(): void
    {
        $this->prepararBot();
        $venta = $this->facturar();
        $ajena = $this->comprobante(Venta::factory()->create(['nro_comprobante' => '0001-00009999']));
        $this->mensaje('me pasás la factura?');
        $s = $this->evaluar();

        $this->actingAs($this->usuario('mensajeria.ver'));
        $url = $this->getJson("/mensajeria/{$this->conversacion->id}")->assertOk()->json('conversacion.sugerencias.0.adjuntos.0.url');
        $this->assertStringContainsString("/factura/{$venta->comprobanteFiscal->id}", (string) $url);
        $r = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->get("/mensajeria/sugerencias/{$s->id}/factura/{$ajena->id}")->assertNotFound();

        $this->actingAs($this->usuario())->getJson($url)->assertForbidden();
    }
}
