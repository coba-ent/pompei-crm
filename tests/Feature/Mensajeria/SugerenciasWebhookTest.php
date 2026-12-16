<?php

namespace Tests\Feature\Mensajeria;

use App\Jobs\EvaluarTandaMercadoLibre;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Bot\SugeridorMercadoLibre;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Feature\Bot\PreparaBot;
use Tests\TestCase;

/** Spec 126 (T014): del aviso de Mercado Libre a la sugerencia en la bandeja. */
class SugerenciasWebhookTest extends TestCase
{
    use PreparaBot, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
        $this->prepararBot();
    }

    /** Llega un mensaje post-venta por el webhook. */
    private function llega(string $id, string $texto, string $fecha, int $de = 987): void
    {
        Http::fake(["api.mercadolibre.com/messages/{$id}*" => Http::response(['messages' => [[
            'id' => $id, 'from' => ['user_id' => $de], 'to' => ['user_id' => $de === 1 ? 987 : 1], 'text' => $texto,
            'message_date' => ['created' => $fecha],
            'message_resources' => [['id' => '555000111', 'name' => 'packs'], ['id' => '1', 'name' => 'sellers']],
        ]]])]);
        $this->notificar('messages', $id)->assertOk();
    }

    /** Corre los trabajos encolados, como el worker cuando vence la demora. */
    private function correrEncolados(): void
    {
        Queue::pushed(EvaluarTandaMercadoLibre::class)->each(fn ($job) => $job->handle(app(SugeridorMercadoLibre::class)));
    }

    public function test_rafaga_una_sola_decision_con_todos_los_mensajes(): void
    {
        Queue::fake();
        $this->llega('w1', 'hola', '2026-12-15T14:59:00.000Z');
        $this->llega('w2', 'necesito factura', '2026-12-15T14:59:20.000Z');
        $this->llega('w3', 'CUIT 30-1', '2026-12-15T14:59:40.000Z');

        Queue::assertPushed(EvaluarTandaMercadoLibre::class, 3);
        Queue::assertPushed(EvaluarTandaMercadoLibre::class, fn ($job) => $job->delay->equalTo(now()->addSeconds(60)));
        $this->correrEncolados();

        $s = MercadoLibreSugerencia::sole();
        $this->assertSame(['lista', 'factura'], [$s->estado, $s->caso]);
        $this->assertSame('w3', $s->mensaje->ml_id);
        $this->assertNadaEnviado();

        // Un reintento del mismo trabajo no paga ni decide de nuevo.
        $this->correrEncolados();
        $this->assertDatabaseCount('ml_sugerencias', 1);
    }

    public function test_el_aviso_repetido_no_encola_de_nuevo(): void
    {
        Queue::fake();
        $this->llega('w1', 'necesito factura', '2026-12-15T14:59:00.000Z');
        $this->llega('w1', 'necesito factura', '2026-12-15T14:59:00.000Z');

        Queue::assertPushed(EvaluarTandaMercadoLibre::class, 1);
    }

    public function test_contestada_antes_del_minuto_no_decide(): void
    {
        Queue::fake();
        $this->llega('w1', 'necesito factura', '2026-12-15T14:59:00.000Z');
        $this->llega('w2', 'Ya te la mandamos', '2026-12-15T14:59:30.000Z', de: 1);

        Queue::assertPushed(EvaluarTandaMercadoLibre::class, 1);
        $this->correrEncolados();
        $this->assertDatabaseCount('ml_sugerencias', 0);
    }

    public function test_bot_apagado_no_encola_y_apagarlo_frena_lo_encolado(): void
    {
        Queue::fake();
        $this->llega('w1', 'necesito factura', '2026-12-15T14:59:00.000Z');
        MercadoLibreBotConfiguracion::actual()->update(['activo' => false]);
        $this->llega('w2', 'hola?', '2026-12-15T14:59:30.000Z');

        Queue::assertPushed(EvaluarTandaMercadoLibre::class, 1);
        $this->correrEncolados();
        $this->assertDatabaseCount('ml_sugerencias', 0);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'ia.test'));
    }

    public function test_una_pregunta_de_publicacion_tambien_encola(): void
    {
        Queue::fake();
        Http::fake([
            'api.mercadolibre.com/questions/5' => Http::response(['id' => 5, 'item_id' => 'MLA111', 'from' => ['id' => 987],
                'text' => '¿Hacen factura?', 'status' => 'UNANSWERED', 'date_created' => '2026-12-15T14:59:00.000Z']),
            'api.mercadolibre.com/users/*' => Http::response(['nickname' => 'X']),
        ]);
        $this->notificar('questions', '/questions/5')->assertOk();

        $this->assertDatabaseHas('ml_mensajes', ['texto' => '¿Hacen factura?']);
        Queue::assertPushed(EvaluarTandaMercadoLibre::class, 1); // spec 128
    }

    public function test_si_la_cola_falla_el_mensaje_se_guarda_igual(): void
    {
        $this->mock(Dispatcher::class)->shouldReceive('dispatch')->andThrow(new RuntimeException('sin cola'));

        $this->llega('w1', 'necesito factura', '2026-12-15T14:59:00.000Z');

        $this->assertDatabaseHas('ml_mensajes', ['ml_id' => 'w1']);
        $this->assertDatabaseCount('ml_sugerencias', 0);
    }

    public function test_el_importador_de_historial_no_encola(): void
    {
        Queue::fake();
        Http::fake([
            'api.mercadolibre.com/questions/search*' => Http::response(['questions' => []]),
            'api.mercadolibre.com/messages/packs/*' => Http::response(['paging' => ['total' => 1], 'messages' => [[
                'id' => 'imp1', 'from' => ['user_id' => 987], 'to' => ['user_id' => 1], 'text' => 'necesito factura',
                'message_date' => ['created' => '2026-12-15T10:00:00.000Z'],
            ]]]),
            'api.mercadolibre.com/users/*' => Http::response(['nickname' => 'X']),
        ]);

        $this->artisan('mensajeria:importar-historial')->assertSuccessful();

        $this->assertDatabaseHas('ml_mensajes', ['ml_id' => 'imp1']);
        Queue::assertNothingPushed();
    }

    public function test_la_bandeja_recibe_la_sugerencia_y_el_cambio_por_el_polling(): void
    {
        $this->mensaje('necesito factura', 'comprador', '2026-12-15 14:59:00');
        Carbon::setTestNow('2026-12-15 15:01:00');
        $desde = now()->toJSON();
        Carbon::setTestNow('2026-12-15 15:01:10');
        $this->evaluar();

        $this->getJson('/mensajeria/actualizaciones?desde='.urlencode($desde))
            ->assertOk()->assertJsonPath('conversaciones.0.id', $this->conversacion->id)->assertJsonMissingPath('sugerencias');

        $this->getJson("/mensajeria/{$this->conversacion->id}")->assertOk()
            ->assertJsonPath('conversacion.sugerencias.0.caso', 'factura')
            ->assertJsonPath('conversacion.sugerencias.0.estado', 'lista')
            ->assertJsonPath('conversacion.sugerencias.0.texto', config('bot_mensajeria.casos.factura.textos.default'))
            ->assertJsonPath('conversacion.gestiones.0.tipo', 'factura');

        // Apagado: sin sugerencias, pero lo pendiente sigue a la vista (FR-026).
        MercadoLibreBotConfiguracion::actual()->update(['activo' => false]);
        $this->getJson("/mensajeria/{$this->conversacion->id}")->assertOk()
            ->assertJsonPath('conversacion.sugerencias', [])
            ->assertJsonPath('conversacion.gestiones.0.tipo', 'factura');
    }

    public function test_una_generacion_colgada_se_informa_como_error(): void
    {
        $m = $this->mensaje('necesito factura');
        $s = MercadoLibreSugerencia::create(['ml_mensaje_id' => $m->id, 'estado' => 'generando']);
        $ver = fn () => $this->getJson("/mensajeria/{$this->conversacion->id}")->json('conversacion.sugerencias.0.estado');
        $this->assertSame('generando', $ver());

        Carbon::setTestNow(now()->addMinutes(3));
        $this->assertSame('error', $ver());

        (new EvaluarTandaMercadoLibre($m->id, $s->id))->failed(null);
        $this->assertSame('error', $s->fresh()->estado);
    }

    public function test_un_mensaje_borrado_no_rompe_el_trabajo(): void
    {
        (new EvaluarTandaMercadoLibre(999999))->handle(app(SugeridorMercadoLibre::class));
        $this->assertSame(0, MercadoLibreMensaje::count());
    }
}
