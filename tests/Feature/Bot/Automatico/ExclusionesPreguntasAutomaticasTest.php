<?php

namespace Tests\Feature\Bot\Automatico;

use App\Jobs\EnviarRespuestaAutomatica;
use App\Jobs\EnviarRespuestaFueraHorario;
use App\Models\Integraciones\MercadoLibreBotConfiguracion as Config;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomaticaPreguntas;
use App\Services\MercadoLibre\Bot\SugeridorMercadoLibre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Spec 133 (US3): nunca sale lo que no corresponde, y lo programado no sale si algo cambió antes de
 * enviar. Mercado Libre y la IA simulados; la cola falsa.
 */
class ExclusionesPreguntasAutomaticasTest extends TestCase
{
    use PreparaPreguntaAutomatica, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-15 15:00:00');
        Queue::fake();
        $this->prepararPregunta();
        $this->prenderAutomaticas();
    }

    private function assertNoProgramada(?S $s): void
    {
        $this->assertNull($s?->automatica);
        Queue::assertNotPushed(EnviarRespuestaAutomatica::class);
    }

    public function test_con_el_interruptor_apagado_queda_como_sugerencia(): void
    {
        Config::actual()->cambiarPreguntasAutomaticas(false, null);
        $this->simular();

        $s = $this->preguntar();

        $this->assertSame(S::LISTA, $s->estado);
        $this->assertNoProgramada($s);
    }

    public function test_con_el_bot_apagado_no_sale(): void
    {
        Config::actual()->update(['activo' => false]);

        $this->assertFalse(Config::actual()->preguntasAutomaticas());
        $this->simular();
        $s = S::create(['ml_conversacion_id' => $this->conversacion->id, 'ml_mensaje_id' => $this->mensaje('¿Mide 20?')->id,
            'caso' => S::PREGUNTA, 'estado' => S::LISTA, 'texto_sugerido' => 'Sí.']);
        app(RespuestaAutomaticaPreguntas::class)->programar($s);

        $this->assertNoProgramada($s->fresh());
    }

    public function test_sin_respuesta_encontrada_queda_para_una_persona(): void
    {
        $this->simular('nada');

        $s = $this->preguntar();

        $this->assertSame(S::PERSONA, $s->estado);
        $this->assertNoProgramada($s);
    }

    public function test_de_noche_sin_respuesta_encontrada_sale_el_aviso_131_y_no_la_automatica(): void
    {
        Carbon::setTestNow('2026-12-16 01:00:00'); // martes 22:00 en Argentina
        Config::actual()->update(['fuera_horario_activa' => true]);
        $this->simular('nada');

        $s = $this->preguntar();

        $this->assertSame(S::FH_PROGRAMADA, $s->fuera_horario);
        $this->assertNoProgramada($s);
        Queue::assertPushed(EnviarRespuestaFueraHorario::class);
    }

    public function test_pedida_a_mano_no_sale(): void
    {
        $this->simular();
        $m = $this->mensaje('¿Cuánto mide de ancho?');
        $pedida = S::create(['ml_conversacion_id' => $this->conversacion->id, 'ml_mensaje_id' => $m->id,
            'estado' => S::GENERANDO, 'pedida_por' => auth()->id()]);

        $s = app(SugeridorMercadoLibre::class)->evaluar($this->conversacion->fresh(), $pedida)?->fresh();

        $this->assertSame(S::LISTA, $s->estado);
        $this->assertNoProgramada($s);
    }

    public function test_lo_anterior_al_prendido_no_sale(): void
    {
        $this->simular();
        $s = $this->preguntar();
        $this->assertSame(S::AUTO_PROGRAMADA, $s->automatica);

        // Se apaga y se vuelve a prender con el trabajo en cola: la pregunta es anterior al nuevo prendido.
        Carbon::setTestNow(now()->addMinute());
        Config::actual()->cambiarPreguntasAutomaticas(false, null);
        Config::actual()->cambiarPreguntasAutomaticas(true, null);

        $s = $this->correr($s);
        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $s->automatica);
        $this->assertSame(0, $this->enviados());

        // Y una sugerencia que nació con el interruptor apagado no se programa al prenderlo.
        Config::actual()->cambiarPreguntasAutomaticas(false, null);
        Carbon::setTestNow(now()->addMinute());
        $vieja = $this->preguntar();
        Config::actual()->cambiarPreguntasAutomaticas(true, null);
        $this->assertNull($vieja->fresh()->automatica);
    }

    public function test_si_se_apaga_con_el_trabajo_en_cola_no_sale_y_queda_a_la_vista(): void
    {
        $this->simular();
        $s = $this->preguntar();
        Config::actual()->cambiarPreguntasAutomaticas(false, null);

        $s = $this->correr($s);

        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $s->automatica);
        $this->assertSame(0, $this->enviados());
        $this->assertTrue($this->conversacion->sugerencias()->vigentes()->whereKey($s->id)->exists());
    }

    public function test_ya_respondida_en_mercado_libre_no_sale(): void
    {
        $this->simular('responde', 'ANSWERED');

        $s = $this->correr($this->preguntar());

        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $s->automatica);
        $this->assertSame(0, $this->enviados());
    }

    public function test_si_no_se_puede_consultar_la_pregunta_no_sale(): void
    {
        $this->simular('responde', 'UNANSWERED', 500);

        $s = $this->correr($this->preguntar());

        $this->assertSame(S::AUTO_FALLIDA, $s->automatica);
        $this->assertSame(0, $this->enviados());
    }

    public function test_si_alguien_contesta_antes_no_sale(): void
    {
        $this->simular();
        $s = $this->preguntar();
        Carbon::setTestNow(now()->addMinute());
        $this->mensaje('Mide 20 cm.', 'negocio');

        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $this->correr($s)->automatica);
        $this->assertSame(0, $this->enviados());
    }

    public function test_conversacion_resuelta_no_sale(): void
    {
        $this->simular();
        $s = $this->preguntar();
        $this->conversacion->update(['estado' => 'resuelta']);

        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $this->correr($s)->automatica);
        $this->assertSame(0, $this->enviados());
    }

    public function test_descartada_no_sale(): void
    {
        $this->simular();
        $s = $this->preguntar();
        $s->update(['descartada_en' => now()]);

        $this->assertSame(S::AUTO_NO_HIZO_FALTA, $this->correr($s)->automatica);
        $this->assertSame(0, $this->enviados());
    }

    public function test_tope_del_dia_deja_la_sugerencia_a_la_vista(): void
    {
        config(['bot_mensajeria.preguntas.automaticas.tope_por_dia' => 1]);
        $this->simular();
        $this->assertSame(S::AUTO_ENVIADA, $this->correr($this->preguntar())->automatica);

        Carbon::setTestNow(now()->addMinute());
        $this->simular();
        $s = $this->correr($this->preguntar('¿Y de alto?'));

        $this->assertSame(S::AUTO_TOPE, $s->automatica);
        $this->assertSame(0, $this->enviados()); // simular() reinicia lo registrado: la segunda no salió
        $this->assertSame(1, \App\Models\Integraciones\MercadoLibreRespuestaEnviada::count());
        $this->assertTrue($this->conversacion->sugerencias()->vigentes()->whereKey($s->id)->exists());
    }

    public function test_si_mercado_libre_rechaza_no_reintenta_y_no_deja_textos_en_el_log(): void
    {
        Log::spy();
        $this->simular('responde', 'UNANSWERED', 200, 400);

        $s = $this->correr($this->preguntar());

        $this->assertSame(S::AUTO_FALLIDA, $s->automatica);
        $this->assertTrue($this->conversacion->sugerencias()->vigentes()->whereKey($s->id)->exists());
        $this->correr($s);
        $this->assertSame(1, $this->enviados()); // sin reintento
        Log::shouldHaveReceived('warning')->withArgs(fn ($m, $c = []) => ! str_contains(json_encode($c), 'ancho'));
    }

    public function test_dos_trabajos_seguidos_mandan_una_sola_vez(): void
    {
        $this->simular();
        $s = $this->preguntar();

        $this->correr($s);
        $this->correr($s);

        $this->assertSame(1, $this->enviados());
    }

    public function test_un_caso_post_venta_no_se_programa(): void
    {
        $this->conversacion->update(['tipo' => 'post_venta', 'publicacion_id_ml' => null, 'pack_id_ml' => '555000111']);
        $this->iaQueResponde(['timbre' => ['entrega', 0.9]]);
        $this->simularEnvios([['self_service', 'shipped']]);
        $this->mensaje('tocar timbre 2B');

        $this->assertNoProgramada($this->evaluar());
    }
}
