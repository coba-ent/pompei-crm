<?php

namespace Tests\Feature\Bot\Automatico;

use App\Jobs\EnviarRespuestaAutomatica;
use App\Models\Integraciones\MercadoLibreBotConfiguracion as Config;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomatica;
use App\Services\MercadoLibre\Bot\SugerenciasDeFactura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Bot\PreparaFactura;
use Tests\TestCase;

/**
 * Spec 132 (US3): nada sale solo fuera de "lo que sale solo", y lo programado no sale si algo cambió
 * antes de enviar. Mercado Libre y la IA simulados; la cola falsa.
 */
class ExclusionesAutomaticoTest extends TestCase
{
    use PreparaFactura, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-15 15:00:00');
        Queue::fake();
        $this->prepararBot();
        Config::actual()->cambiarModo(Config::AUTOMATICO, null);
        $this->simularEnvioMl();
    }

    private function correr(S $s): S
    {
        (new EnviarRespuestaAutomatica($s->id))->handle(app(RespuestaAutomatica::class));

        return $s->fresh();
    }

    private function pedirFactura(): S
    {
        $this->mensaje('me pasás la factura?');

        return $this->evaluar();
    }

    private function preguntaConRespuesta(string $estado = 'UNANSWERED', int $status = 200): S
    {
        $this->conversacion->update(['tipo' => 'pregunta', 'publicacion_id_ml' => 'MLA500', 'pack_id_ml' => null]);
        $this->iaConContenido(json_encode(['resultado' => 'responde', 'respuesta' => 'Mide 20 cm.', 'sobre' => 'producto', 'confianza' => 0.9,
            'citas' => [['fuente' => 'F1', 'texto' => 'Ancho: 20 cm']]]));
        Http::fake([
            'api.mercadolibre.com/items/MLA500/description*' => Http::response(['plain_text' => 'Cajonera.']),
            'api.mercadolibre.com/items/MLA500*' => Http::response(['id' => 'MLA500', 'title' => 'Cajonera', 'price' => 1, 'available_quantity' => 1,
                'status' => 'active', 'attributes' => [['id' => 'WIDTH', 'name' => 'Ancho', 'value_name' => '20 cm']]]),
            'api.mercadolibre.com/questions/search*' => Http::response(['questions' => []]),
            'api.mercadolibre.com/questions/*' => Http::response(['status' => $estado], $status),
            'api.mercadolibre.com/answers' => Http::response(['id' => 1]),
        ]);
        $this->mensaje('¿Cuánto mide de ancho?');

        return $this->evaluar();
    }

    private function assertNoProgramada(?S $s): void
    {
        $this->assertNull($s?->automatica);
        Queue::assertNotPushed(EnviarRespuestaAutomatica::class);
    }

    public function test_casos_que_son_sugerencia_o_persona_no_salen_solos(): void
    {
        foreach (['cuando llega?', 'cuelgo el botiquín?', 'lo quiero bien embalado', 'me mandaron blanco', 'hola qué tal'] as $i => $texto) {
            Carbon::setTestNow(now()->addMinutes(5));
            $this->mensaje($texto);
            $s = $this->evaluar();
            $this->assertNull($s?->automatica, $texto);
        }

        Queue::assertNotPushed(EnviarRespuestaAutomatica::class);
    }

    public function test_riesgo_no_sale(): void
    {
        $this->mensaje('voy a hacer la denuncia, quiero la factura');

        $this->assertNoProgramada($this->evaluar());
    }

    public function test_con_sugerencias_o_apagado_no_se_programa(): void
    {
        Config::actual()->cambiarModo(Config::SUGERENCIAS, null);
        $this->assertNoProgramada($this->pedirFactura());
        $this->assertFalse(Config::actual()->automatico);

        Config::actual()->cambiarModo(Config::APAGADO, null);
        $this->assertFalse(Config::actual()->fresh()->automatico);
    }

    public function test_pedida_a_mano_no_sale(): void
    {
        $this->mensaje('me pasás la factura?');
        $pedida = S::create(['ml_conversacion_id' => $this->conversacion->id, 'ml_mensaje_id' => $this->conversacion->mensajes()->value('id'),
            'estado' => S::GENERANDO, 'pedida_por' => auth()->id()]);

        $this->assertNoProgramada(app(\App\Services\MercadoLibre\Bot\SugeridorMercadoLibre::class)->evaluar($this->conversacion->fresh(), $pedida)?->fresh());
    }

    public function test_compra_de_pompei_no_sale(): void
    {
        $s = $this->pedirFactura();
        $this->conversacion->update(['tipo' => 'compra']);

        $s = $this->correr($s);

        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $s->automatica);
        $this->assertCount(0, $this->escrituras());
    }

    public function test_lo_anterior_a_la_activacion_no_sale(): void
    {
        Config::actual()->cambiarModo(Config::SUGERENCIAS, null);
        $s = $this->pedirFactura();
        Config::actual()->cambiarModo(Config::AUTOMATICO, null);

        $this->assertNull($s->fresh()->automatica);
        Queue::assertNotPushed(EnviarRespuestaAutomatica::class);
    }

    public function test_si_cambia_el_modo_con_el_trabajo_en_cola_no_sale_y_queda_a_la_vista(): void
    {
        $s = $this->pedirFactura();
        Config::actual()->cambiarModo(Config::SUGERENCIAS, null);

        $s = $this->correr($s);

        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $s->automatica);
        $this->assertCount(0, $this->escrituras());
        $this->assertTrue($this->conversacion->sugerencias()->vigentes()->whereKey($s->id)->exists());
    }

    public function test_si_la_conversacion_cambio_no_sale(): void
    {
        // El comprador escribió otra cosa.
        $s = $this->pedirFactura();
        Carbon::setTestNow(now()->addMinute());
        $this->mensaje('ah, y es para A');
        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $this->correr($s)->automatica);

        // Una persona contestó.
        Carbon::setTestNow(now()->addMinute());
        $this->mensaje('me llegó roto');
        $s = $this->evaluar();
        $this->assertSame(S::AUTO_PROGRAMADA, $s->automatica);
        Carbon::setTestNow(now()->addMinute());
        $this->mensaje('Ya va.', 'negocio');
        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $this->correr($s)->automatica);

        $this->assertCount(0, $this->escrituras());
    }

    public function test_conversacion_resuelta_no_sale(): void
    {
        $s = $this->pedirFactura();
        $this->conversacion->update(['estado' => 'resuelta']);

        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $this->correr($s)->automatica);
        $this->assertCount(0, $this->escrituras());
    }

    public function test_descartada_o_reemplazada_no_sale(): void
    {
        $s = $this->pedirFactura();
        $s->update(['descartada_en' => now()]);
        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $this->correr($s)->automatica);

        Carbon::setTestNow(now()->addMinute());
        $s = $this->pedirFactura();
        $s->update(['reemplazada_en' => now()]);
        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $this->correr($s)->automatica);

        $this->assertCount(0, $this->escrituras());
    }

    public function test_factura_posterior_ya_mandada_o_con_un_mensaje_nuevo_no_sale(): void
    {
        $this->correr($this->pedirFactura());
        Carbon::setTestNow(now()->addHour());
        $this->facturar();
        app(SugerenciasDeFactura::class)->revisar();
        $posterior = $this->conversacion->sugerencias()->where('origen', S::DE_FACTURA)->sole();

        Carbon::setTestNow(now()->addMinute());
        $this->mensaje('gracias, ya la tengo');

        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $this->correr($posterior)->automatica);
        $this->assertCount(1, $this->escrituras()); // sólo el primer "ya la solicitamos"
    }

    public function test_tope_del_dia_deja_la_sugerencia_a_la_vista(): void
    {
        config(['bot_mensajeria.automatico.tope_por_dia' => 1]);
        $this->correr($this->pedirFactura());

        Carbon::setTestNow(now()->addMinute());
        $this->mensaje('tocar timbre 2B');
        $s = $this->correr($this->evaluar());

        $this->assertSame(S::AUTO_TOPE, $s->automatica);
        $this->assertCount(1, $this->escrituras());
        $this->assertTrue($this->conversacion->sugerencias()->vigentes()->whereKey($s->id)->exists());
    }

    public function test_pregunta_ya_respondida_o_que_no_se_puede_consultar_no_sale(): void
    {
        $s = $this->correr($this->preguntaConRespuesta('ANSWERED'));
        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $s->automatica);

        $this->reiniciarHttp();
        Carbon::setTestNow(now()->addMinute());
        $s = $this->correr($this->preguntaConRespuesta('UNANSWERED', 500));
        $this->assertSame(S::AUTO_FALLIDA, $s->automatica);

        $this->assertCount(0, Http::recorded(fn ($r) => str_ends_with($r->url(), '/answers')));
    }

    public function test_si_mercado_libre_rechaza_no_reintenta_y_queda_a_la_vista_sin_textos_en_el_log(): void
    {
        Log::spy();
        $this->fallaMensaje = true;
        $s = $this->correr($this->pedirFactura());

        $this->assertSame(S::AUTO_FALLIDA, $s->automatica);
        $this->assertTrue($this->conversacion->sugerencias()->vigentes()->whereKey($s->id)->exists());

        $this->correr($s);
        $this->assertCount(1, $this->escrituras()); // sin reintento

        Log::shouldHaveReceived('warning')->withArgs(fn ($m, $c = []) => ! str_contains(json_encode($c), 'factura?'));
    }
}
