<?php

namespace Tests\Feature\Reclamos;

use App\Models\ComprobanteFiscal;
use App\Models\Integraciones\MercadoLibreConfiguracion;
use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\Venta;
use App\Services\Documentos\GeneradorPdf;
use App\Services\Documentos\PdfGenerado;
use App\Services\MercadoLibre\Bot\FacturasDeLaCompra;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 134, US2 — contestar un reclamo: sólo el mensaje y sus archivos llegan a Mercado Libre. */
class ResponderReclamoTest extends TestCase
{
    use RefreshDatabase, SimulaReclamosMl;

    private MercadoLibreReclamo $reclamo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
        $this->simularMl();
        $this->mlReclamos[77] = $this->reclamoMl(77, [], [$this->accion('send_message_to_complainant', true, '2026-12-29T22:43:00.000-04:00')]);
        $this->mlDetalles[77] = ['action_responsible' => 'respondent'];
        $this->sincronizar();
        $this->reclamo = MercadoLibreReclamo::firstOrFail();
        Http::fake(); // no-op: el fake de simularMl sigue siendo el primero
    }

    private function responder(array $datos = [])
    {
        return $this->post("/mensajeria/reclamos/{$this->reclamo->id}/responder", $datos + ['texto' => 'Te lo cambiamos sin cargo.'],
            ['Accept' => 'application/json']);
    }

    /** Escrituras hacia Mercado Libre: sólo pueden ser subir archivos y mandar el mensaje (FR-024). */
    private function escrituras(): array
    {
        return collect(Http::recorded())->map(fn ($par) => $par[0])->filter(fn (Request $r) => $r->method() !== 'GET')
            ->map(fn (Request $r) => preg_replace('#^.*/claims/\d+#', '', parse_url($r->url(), PHP_URL_PATH)))->values()->all();
    }

    public function test_envia_al_comprador_con_archivos_y_queda_quien_lo_mando(): void
    {
        $this->responder(['archivos' => [UploadedFile::fake()->image('foto rota/1.jpg'), UploadedFile::fake()->create('remito.pdf', 100, 'application/pdf')]])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('ficha.mensajes.0.texto', 'Te lo cambiamos sin cargo.');

        $this->assertSame(['/attachments', '/attachments', '/actions/send-message'], $this->escrituras());
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/actions/send-message') && $r['receiver_role'] === 'complainant'
            && count($r['attachments']) === 2);

        $m = $this->reclamo->mensajes()->sole();
        $this->assertSame(auth()->id(), $m->enviado_por_user_id);
    }

    public function test_al_mediador_en_mediacion(): void
    {
        $this->mlReclamos[77] = $this->reclamoMl(77, ['stage' => 'dispute', 'last_updated' => '2026-12-28T10:00:00.000-04:00'],
            [$this->accion('send_message_to_mediator')]);

        $this->responder()->assertOk();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/actions/send-message') && $r['receiver_role'] === 'mediator');
    }

    public function test_validaciones_no_llaman_a_mercado_libre(): void
    {
        $this->responder(['texto' => ''])->assertStatus(422);
        $this->responder(['texto' => str_repeat('a', 2001)])->assertStatus(422);
        $this->responder(['archivos' => [UploadedFile::fake()->create('virus.exe', 10)]])->assertStatus(422);
        $this->responder(['archivos' => [UploadedFile::fake()->create('grande.pdf', 6000, 'application/pdf')]])->assertStatus(422);
        $this->responder(['archivos' => array_map(fn ($i) => UploadedFile::fake()->image("f{$i}.jpg"), range(1, 6))])->assertStatus(422);

        $this->assertSame([], $this->escrituras());
    }

    public function test_falla_un_adjunto_no_sale_nada(): void
    {
        $this->mlCodigoSubida = 400;
        $this->responder(['archivos' => [UploadedFile::fake()->image('a.jpg')]])->assertStatus(422)
            ->assertJsonPath('message', fn ($t) => str_contains($t, 'no se envió nada'));

        $this->assertNotContains('/actions/send-message', $this->escrituras());
    }

    public function test_ml_ya_no_habilita_responder(): void
    {
        $this->mlReclamos[77] = $this->reclamoMl(77, ['last_updated' => '2026-12-28T10:00:00.000-04:00'], []);
        $this->mlDetalles[77] = ['action_responsible' => 'complainant'];

        $this->responder()->assertStatus(422)->assertJsonPath('message', fn ($t) => str_contains($t, 'le toca al comprador'));
        $this->assertSame([], $this->escrituras());
    }

    public function test_rechazos_de_mercado_libre_y_modo_solo_lectura(): void
    {
        $this->mlCodigoEnvio = 400;
        $this->responder()->assertStatus(422)->assertJsonPath('message', fn ($t) => str_contains($t, 'no aceptó el mensaje'));

        $this->mlCodigoEnvio = 403;
        $this->responder()->assertStatus(422)->assertJsonPath('message', 'La aplicación de Mercado Libre no tiene permiso para responder reclamos.');

        MercadoLibreConfiguracion::actual()->update(['modo_solo_lectura' => true]);
        $this->mlCodigoEnvio = 201;
        $antes = count($this->escrituras());
        $this->responder()->assertStatus(422)->assertJsonPath('message', fn ($t) => str_contains($t, 'sólo lectura'));
        $this->assertSame($antes, count($this->escrituras()));
        $this->assertSame(0, $this->reclamo->mensajes()->count());
    }

    public function test_adjunta_la_factura_de_la_venta(): void
    {
        $factura = new ComprobanteFiscal(['tipo_comprobante' => 'B', 'numero' => '0003-00000123']);
        $factura->id = 9;
        $factura->setRelation('comprobantable', new Venta);
        $facturas = $this->createMock(FacturasDeLaCompra::class);
        $facturas->method('paraOrden')->willReturn(['facturas' => [$factura], 'aviso' => null]);
        $pdf = $this->createMock(GeneradorPdf::class);
        $pdf->method('factura')->willReturn(new PdfGenerado('%PDF', 'Factura B 0003-00000123.pdf'));
        $this->app->instance(FacturasDeLaCompra::class, $facturas);
        $this->app->instance(GeneradorPdf::class, $pdf);

        $this->responder(['adjuntar_factura' => 1])->assertOk();
        $this->assertSame(['/attachments', '/actions/send-message'], $this->escrituras());
    }

    public function test_candado_contra_doble_envio(): void
    {
        $candado = Cache::lock("ml:reclamo:responder:{$this->reclamo->id}", 60);
        $candado->get();

        $this->responder()->assertStatus(422)->assertJsonPath('message', fn ($t) => str_contains($t, 'Ya se está enviando'));
        $candado->release();
    }
}
