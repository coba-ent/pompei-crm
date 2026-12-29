<?php

namespace Tests\Feature\Bot\Automatico;

use App\Jobs\EnviarRespuestaAutomaticaPostventa;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Spec 135 (US3): ante cualquier duda no sale. Cada exclusión deja la sugerencia a la vista, con el motivo, y no
 * escribe nada en Mercado Libre.
 */
class ExclusionesPostventaAutomaticaTest extends TestCase
{
    use PreparaPostventaAutomatica, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-15 15:00:00');
        Queue::fake();
        $this->prepararBot();
        $this->simularMl();
    }

    private function prendido(): void
    {
        $this->prenderPostventa('danado', 'embalaje');
        Carbon::setTestNow(now()->addMinute());
    }

    private function roto(): S
    {
        $this->mensaje('me llegó roto el espejo');

        return $this->evaluar();
    }

    private function assertNoSale(S $s, string $estado = S::AUTO_NO_HIZO_FALTA, ?string $motivo = null): void
    {
        $this->assertSame($estado, $s->automatica, (string) $s->automatica_detalle);
        if ($motivo) {
            $this->assertStringContainsString($motivo, (string) $s->automatica_detalle);
        }
        $this->assertSame([], $this->mensajesEnviados());
        $this->assertSame(S::LISTA, $s->estado); // sigue a la vista como sugerencia
    }

    public function test_con_el_general_apagado_no_se_programa(): void
    {
        MercadoLibreBotConfiguracion::actual()->cambiarCasoAutomatico('danado', true, null);
        Carbon::setTestNow(now()->addMinute());

        $this->assertNull($this->roto()->automatica);
        Queue::assertNotPushed(EnviarRespuestaAutomaticaPostventa::class);
    }

    public function test_con_el_caso_apagado_al_enviar_no_sale(): void
    {
        $this->prendido();
        $this->mensaje('me llegó roto');
        $s = $this->evaluar();

        MercadoLibreBotConfiguracion::actual()->cambiarCasoAutomatico('danado', false, null);
        $this->assertNoSale($this->correr($s), motivo: 'caso ya no estaba prendido');
    }

    public function test_caso_no_prendido_queda_como_sugerencia(): void
    {
        $this->prendido();
        $this->mensaje('cuando llega mi pedido?');

        $this->assertNull($this->evaluar()->automatica);
    }

    public function test_con_el_bot_apagado_al_enviar_no_sale(): void
    {
        $this->prendido();
        $s = $this->roto();
        MercadoLibreBotConfiguracion::actual()->update(['activo' => false]);

        $this->assertNoSale($this->correr($s), motivo: 'ya no estaba prendida');
    }

    public function test_lo_que_llego_antes_de_prender_no_sale(): void
    {
        $s = $this->roto();
        $s->update(['automatica' => S::AUTO_PROGRAMADA]); // forzado: el corte también se revisa al enviar
        Carbon::setTestNow(now()->addMinute());
        $this->prendido();

        $this->assertNoSale($this->correr($s), motivo: 'antes de prender');
    }

    public function test_confianza_baja_no_sale_sola(): void
    {
        // Embalaje se sugiere desde 0,7; para salir solo hace falta 0,8.
        $this->iaQueResponde(['embalado' => ['embalaje', 0.75]]);
        $this->simularEnvios([['self_service', 'shipped']]);
        $this->simularMl();
        $this->prendido();
        $this->mensaje('porfa que venga bien embalado');

        $s = $this->evaluar();
        $this->assertSame(S::LISTA, $s->estado);
        $this->assertNull($s->automatica);
    }

    public function test_un_caso_de_persona_nunca_sale(): void
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $configuracion->cambiarPostventaAutomatica(true, null);
        $configuracion->update(['postventa_casos' => ['equivocado' => ['en' => '2026-12-01 00:00:00', 'por' => null]]]);
        Carbon::setTestNow(now()->addMinute());
        $this->mensaje('me mandaron blanco y pedí negro');

        $this->assertNull($this->evaluar()->automatica);
    }

    public function test_contestado_desde_la_app_de_ml_no_sale(): void
    {
        $this->prendido();
        $s = $this->roto();
        $this->contestadoDesdeMl();

        $this->assertNoSale($this->correr($s), motivo: 'Alguien contestó');
        $this->assertSame(1, $this->conversacion->mensajes()->where('origen', 'negocio')->count()); // quedó en el CRM
    }

    public function test_el_comprador_volvio_a_escribir_no_sale(): void
    {
        $this->prendido();
        $s = $this->roto();
        Carbon::setTestNow(now()->addSeconds(30));
        $this->mensaje('y además falta un tornillo');

        $this->assertNoSale($this->correr($s), motivo: 'volvió a escribir');
    }

    public function test_conversacion_resuelta_no_sale(): void
    {
        $this->prendido();
        $s = $this->roto();
        $this->conversacion->update(['estado' => 'resuelta']);

        $this->assertNoSale($this->correr($s), motivo: 'resuelta');
    }

    public function test_conversacion_bloqueada_no_sale(): void
    {
        $this->prendido();
        $s = $this->roto();
        $this->estadoPack = ['status' => 'blocked', 'substatus' => 'blocked_by_claim'];

        $this->assertNoSale($this->correr($s), S::AUTO_FALLIDA, 'reclamo abierto');
    }

    public function test_si_no_se_puede_leer_la_conversacion_no_sale(): void
    {
        $this->prendido();
        $s = $this->roto();
        $this->statusLectura = 500;

        $this->assertNoSale($this->correr($s), S::AUTO_FALLIDA, 'No se pudo leer');
    }

    public function test_pasado_el_tope_no_sale(): void
    {
        config(['bot_mensajeria.postventa.automaticas.tope_por_dia' => 0]);
        $this->prendido();

        $this->assertNoSale($this->correr($this->roto()), S::AUTO_TOPE, 'tope');
    }

    public function test_el_tope_de_preguntas_no_cuenta_la_postventa(): void
    {
        $this->prendido();
        $this->assertSame(S::AUTO_ENVIADA, $this->correr($this->roto())->automatica);

        $this->assertSame(0, app(\App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomaticaPreguntas::class)->enviadasHoy());
        $this->assertSame(1, app(\App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomaticaPostventa::class)->enviadasHoy());
    }

    public function test_pedida_a_mano_no_sale_sola(): void
    {
        $this->prendido();
        $this->mensaje('me llegó roto');
        $pedida = S::create(['ml_conversacion_id' => $this->conversacion->id, 'ml_mensaje_id' => $this->conversacion->mensajes()->latest('id')->value('id'),
            'estado' => S::GENERANDO, 'pedida_por' => auth()->id()]);

        $s = app(\App\Services\MercadoLibre\Bot\SugeridorMercadoLibre::class)->evaluar($this->conversacion->fresh(), $pedida)->fresh();
        $this->assertNull($s->automatica);
    }
}
