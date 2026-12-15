<?php

namespace Tests\Feature\Mensajeria;

use App\Jobs\EvaluarTandaMercadoLibre;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Models\Integraciones\MercadoLibreMensaje;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Bot\PreparaBot;
use Tests\TestCase;

/** Lo que el negocio contesta desde Mercado Libre no genera aviso: se relee (arreglo del 15/12/2026). */
class ReleerConversacionesTest extends TestCase
{
    use PreparaBot, RefreshDatabase;

    /** @var array<string, array|int> respuesta de ML por pack: mensajes, o código de error */
    private array $ml = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
        Queue::fake();
        $this->prepararBot();
        $this->mensaje('necesito factura', fecha: '2026-12-15 14:00');
        $this->conversacion->update(['ultimo_mensaje_en' => '2026-12-15 14:00:00']);
        $this->ml['555000111'] = [$this->crudo('m1', 987, 'necesito factura', '2026-12-15T14:00:00.000Z')];

        Http::fake(['api.mercadolibre.com/messages/packs/*' => function ($r) {
            $pack = explode('/', parse_url($r->url(), PHP_URL_PATH))[3];
            $que = $this->ml[$pack] ?? [];

            return is_int($que) ? Http::response(['message' => 'error'], $que) : Http::response(['messages' => $que]);
        }]);
    }

    private function crudo(string $id, int $de, string $texto, string $fecha, string $pack = '555000111', ?array $adjuntos = null): array
    {
        return [
            'id' => $id, 'from' => ['user_id' => $de], 'to' => ['user_id' => $de === 1 ? 987 : 1], 'text' => $texto,
            'message_date' => ['created' => $fecha], 'message_attachments' => $adjuntos,
            'message_resources' => [['id' => $pack, 'name' => 'packs'], ['id' => '1', 'name' => 'sellers']],
        ];
    }

    private function contestadaEnMl(): void
    {
        array_unshift($this->ml['555000111'], $this->crudo('r1', 1, 'Te dejamos por este medio', '2026-12-15T14:30:00.000Z',
            adjuntos: [['filename' => '1_a.pdf', 'original_filename' => 'factura.pdf', 'type' => 'application/pdf', 'size' => 10]]));
    }

    private function otra(string $pack, string $ultimo, string $estado = 'pendiente', string $tipo = 'post_venta'): MercadoLibreConversacion
    {
        return MercadoLibreConversacion::create([
            'tipo' => $tipo, 'comprador_ml_id' => '988', 'pack_id_ml' => $pack, 'estado' => $estado, 'ultimo_mensaje_en' => $ultimo,
        ]);
    }

    /** @return list<string> packs leídos en ML, en orden */
    private function leidos(): array
    {
        return Http::recorded(fn ($r) => str_contains($r->url(), '/messages/packs/'))
            ->map(fn ($par) => explode('/', parse_url($par[0]->url(), PHP_URL_PATH))[3])->values()->all();
    }

    public function test_lo_contestado_en_ml_pasa_a_respondida_desde_la_pantalla(): void
    {
        $this->contestadaEnMl();

        $this->postJson('/mensajeria/releer')->assertOk()->assertJson(['nuevos' => 1]);

        $this->assertSame('respondida', $this->conversacion->fresh()->estado);
        $m = MercadoLibreMensaje::where('ml_id', 'r1')->sole();
        $this->assertSame(['negocio', 'factura.pdf'], [$m->origen, $m->adjuntos[0]['nombre']]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'mark_as_read=false'));
        $this->assertNadaEnviado();
        Queue::assertNothingPushed();
        $this->assertDatabaseMissing('ml_operaciones_log', ['operacion' => 'mensajeria_relectura']);
    }

    public function test_la_tarea_tambien_y_es_la_misma_respuesta(): void
    {
        $this->contestadaEnMl();

        $this->artisan('mensajeria:releer')->expectsOutputToContain('Mensajes nuevos: 1')->assertSuccessful();
        $this->artisan('mensajeria:releer')->expectsOutputToContain('Mensajes nuevos: 0')->assertSuccessful();

        $this->assertSame('respondida', $this->conversacion->fresh()->estado);
        $this->assertDatabaseCount('ml_mensajes', 2);
    }

    public function test_sin_cambios_no_toca_la_conversacion(): void
    {
        $this->artisan('mensajeria:releer');
        $antes = $this->conversacion->fresh()->updated_at;
        $this->travel(5)->minutes();

        $this->artisan('mensajeria:releer');

        $this->assertEquals($antes, $this->conversacion->fresh()->updated_at);
        $this->assertSame('pendiente', $this->conversacion->fresh()->estado);
    }

    public function test_una_fecha_mal_guardada_se_corrige_con_la_de_ml(): void
    {
        // Como quedó en producción: la respuesta, más nueva en ML, con el pedido corrido de fecha.
        $this->contestadaEnMl();
        $this->mensaje('Te dejamos por este medio', 'negocio', '2026-12-15 14:30')->update(['ml_id' => 'r1']);
        MercadoLibreMensaje::where('ml_id', 'm1')->update(['enviado_en' => '2026-12-15 14:50:00']);

        $this->artisan('mensajeria:releer')->expectsOutputToContain('Mensajes nuevos: 0');

        $this->assertSame('2026-12-15 14:00:00', MercadoLibreMensaje::where('ml_id', 'm1')->sole()->enviado_en->toDateTimeString());
        $this->assertSame('respondida', $this->conversacion->fresh()->estado);
    }

    public function test_varias_pestanas_comparten_la_tanda(): void
    {
        $this->postJson('/mensajeria/releer');
        $this->postJson('/mensajeria/releer');
        $this->assertCount(1, $this->leidos());

        $this->travel(10)->seconds();
        $this->postJson('/mensajeria/releer');
        $this->assertCount(2, $this->leidos());
    }

    public function test_que_conversaciones_se_releen(): void
    {
        $this->otra('801', '2026-12-01 10:00:00');
        $this->otra('802', '2026-10-01 10:00:00');
        $this->otra('803', '2026-12-15 10:00:00', 'respondida');
        $this->otra('804', '2026-12-15 10:00:00', 'pendiente', 'pregunta');
        $abierta = $this->otra('805', '2026-12-10 10:00:00', 'respondida');

        $this->postJson('/mensajeria/releer', ['conversacion' => $abierta->id]);
        $this->assertSame(['805', '555000111'], $this->leidos());

        $this->artisan('mensajeria:releer');
        $this->assertSame(['805', '555000111', '555000111', '801'], $this->leidos());
    }

    public function test_la_que_falla_no_frena_a_las_demas_ni_se_reintenta_enseguida(): void
    {
        $this->otra('801', '2026-12-15 14:59:00');
        $this->ml['801'] = 403;
        $this->contestadaEnMl();

        $this->artisan('mensajeria:releer')->assertSuccessful();
        $this->assertSame('respondida', $this->conversacion->fresh()->estado);
        $this->artisan('mensajeria:releer');
        $this->assertSame(['801', '555000111'], $this->leidos());

        $this->travel(31)->minutes();
        $this->artisan('mensajeria:releer');
        $this->assertSame(['801', '555000111', '801'], $this->leidos());
        $this->assertDatabaseHas('ml_operaciones_log', ['operacion' => 'mensajeria_relectura', 'resultado' => 'error']);
    }

    public function test_un_mensaje_del_comprador_que_no_aviso_ml_entra_y_va_al_bot(): void
    {
        array_unshift($this->ml['555000111'], $this->crudo('m9', 987, 'cuando llega?', '2026-12-15T14:40:00.000Z'));

        $this->artisan('mensajeria:releer');

        $nuevo = MercadoLibreMensaje::where('ml_id', 'm9')->sole();
        Queue::assertPushed(EvaluarTandaMercadoLibre::class, 1);
        $this->assertSame($nuevo->ml_conversacion_id, $this->conversacion->id);
    }

    public function test_sin_cuenta_conectada_no_consulta(): void
    {
        MercadoLibreCuenta::query()->update(['estado' => 'desconectada']);

        $this->artisan('mensajeria:releer')->assertSuccessful();
        $this->assertSame([], $this->leidos());
    }

    public function test_exige_el_permiso_de_ver(): void
    {
        auth()->user()->roles()->detach();
        auth()->user()->refresh();

        $this->postJson('/mensajeria/releer')->assertForbidden();
        $this->assertSame([], $this->leidos());
    }
}
