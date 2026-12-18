<?php

namespace Tests\Feature\Bot\FueraHorario;

use App\Jobs\EnviarRespuestaFueraHorario;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\Bot\FueraHorario\RespuestaFueraHorario;
use App\Services\MercadoLibre\Bot\SugeridorMercadoLibre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Bot\Preguntas\PreparaPregunta;
use Tests\TestCase;

/**
 * Spec 131 (US1 y US2): la respuesta fuera de horario sale una vez, a la espera, y nunca cuando no
 * corresponde. Mercado Libre y la IA simulados; la cola falsa para controlar la espera.
 */
class RespuestaFueraHorarioTest extends TestCase
{
    use PreparaPregunta, RefreshDatabase;

    private const MARTES_22 = '2026-12-16 01:00:00';   // martes 15/12 22:00 en Argentina (UTC)

    private const MARTES_11 = '2026-12-15 14:00:00';   // martes 15/12 11:00 en Argentina

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow(self::MARTES_22);
        $this->prepararPregunta();
        MercadoLibreBotConfiguracion::actual()->update(['automatico' => true]);
        Queue::fake();
    }

    /** La IA no encuentra la respuesta, la pregunta sigue abierta en ML y el envío sale bien. */
    private function simular(string $resultado = 'nada', string $estadoPregunta = 'UNANSWERED', int $statusEnvio = 200, int $statusPregunta = 200): void
    {
        $this->iaPropone(['resultado' => $resultado, 'respuesta' => $resultado === 'responde' ? 'Mide 20 cm de ancho.' : '',
            'citas' => $resultado === 'responde' ? [['fuente' => 'F1', 'texto' => 'Ancho: 20 cm']] : []]);
        Http::fake([
            'api.argentinadatos.com/*' => Http::response([['fecha' => '2026-12-25', 'tipo' => 'inamovible', 'nombre' => 'Navidad']]),
            'api.mercadolibre.com/oauth/token' => Http::response(['access_token' => 'nuevo', 'refresh_token' => 'otro', 'expires_in' => 21600, 'user_id' => 1]),
            'api.mercadolibre.com/questions/search*' => Http::response(['questions' => []]),
            'api.mercadolibre.com/questions/*' => Http::response(['status' => $estadoPregunta], $statusPregunta),
            'api.mercadolibre.com/answers' => Http::response(['id' => 1], $statusEnvio),
        ]);
    }

    private function preguntar(string $texto = '¿Viene con las correderas?', ?string $fecha = null): ?S
    {
        $this->mensaje($texto, 'comprador', $fecha);

        return $this->evaluar();
    }

    /** Pasa la espera y corre el trabajo, como lo haría la cola. */
    private function correrTrabajo(S $s, int $minutos = 10): S
    {
        Carbon::setTestNow(now()->addMinutes($minutos));
        (new EnviarRespuestaFueraHorario($s->id))->handle(app(RespuestaFueraHorario::class));

        return $s->fresh();
    }

    private function enviados(): int
    {
        return count(Http::recorded(fn ($r) => str_ends_with($r->url(), '/answers') && $r->method() === 'POST'));
    }

    // ---- US1 ----

    public function test_de_noche_sale_una_sola_vez_con_el_horario_y_queda_marcada(): void
    {
        $this->simular();
        $s = $this->preguntar();

        $this->assertSame([S::PERSONA, S::FH_PROGRAMADA], [$s->estado, $s->fuera_horario]);
        Queue::assertPushed(EnviarRespuestaFueraHorario::class, fn ($job) => $job->sugerenciaId === $s->id
            && $job->delay instanceof \DateTimeInterface && (int) round(now()->diffInMinutes($job->delay)) === 10);

        $s = $this->correrTrabajo($s);
        $this->assertSame(S::FH_ENVIADA, $s->fuera_horario);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/answers')
            && $r['text'] === '¡Hola! Gracias por tu consulta. En este momento estamos fuera del horario de atención (lunes a viernes de 9 a 19 y sábados de 9 a 13). Volvé a escribirnos en ese horario y un asesor te responde en el momento.');

        $respuesta = MercadoLibreMensaje::where('origen', 'negocio')->sole();
        $this->assertTrue($respuesta->automatica);
        $this->assertDatabaseHas('ml_respuestas_enviadas', ['usuario_id' => null, 'resultado' => 'exito']);
        $this->getJson("/mensajeria/{$this->conversacion->id}")->assertJsonFragment(['automatica' => true]);

        // Sin gestiones ni avisos (FR-011), y correrlo de nuevo no manda otra.
        $this->assertDatabaseCount('ml_gestiones', 0);
        $this->correrTrabajo($s);
        $this->assertSame(1, $this->enviados());
    }

    public function test_si_alguien_contesta_antes_no_sale(): void
    {
        $this->simular();
        $s = $this->preguntar();
        $this->mensaje('Hola, sí, vienen incluidas.', 'negocio', now()->addMinutes(3)->toDateTimeString());

        $this->assertSame(S::FH_NO_HIZO_FALTA, $this->correrTrabajo($s)->fuera_horario);
        $this->assertSame(0, $this->enviados());
    }

    public function test_si_mercado_libre_ya_no_la_tiene_abierta_no_sale(): void
    {
        foreach (['ANSWERED', 'CLOSED_UNANSWERED', 'DELETED'] as $i => $estado) {
            $this->simular('nada', $estado);
            $s = $this->preguntar('¿Pregunta '.$i.'?', now()->toDateTimeString());
            $this->assertSame(S::FH_NO_HIZO_FALTA, $this->correrTrabajo($s)->fuera_horario, $estado);
            Carbon::setTestNow(self::MARTES_22);
        }
        $this->assertSame(0, $this->enviados());
    }

    public function test_en_horario_no_se_programa_y_en_feriado_si(): void
    {
        Carbon::setTestNow(self::MARTES_11);
        $this->simular();
        $this->assertNull($this->preguntar()->fuera_horario);

        Carbon::setTestNow('2026-12-25 14:00:00'); // viernes 25/12 11:00, Navidad
        $this->assertSame(S::FH_PROGRAMADA, $this->preguntar('¿Y en negro?')->fuera_horario);
    }

    // ---- US2 ----

    public function test_si_encontro_la_respuesta_no_sale_el_aviso_sino_la_respuesta(): void
    {
        $this->simular('responde');
        $s = $this->preguntar('¿cuánto mide de ancho?');

        $this->assertSame([S::LISTA, null], [$s->estado, $s->fuera_horario]);
        Queue::assertNotPushed(EnviarRespuestaFueraHorario::class);
        // Con el modo Automático la respuesta encontrada sale sola (spec 132).
        Queue::assertPushed(\App\Jobs\EnviarRespuestaAutomatica::class);
    }

    public function test_riesgo_cierre_y_falla_de_la_ia_no_se_programan(): void
    {
        $this->simular();
        $this->assertNull($this->preguntar('son una estafa')->fuera_horario);
        $this->assertNull($this->preguntar('muchas gracias', now()->addMinute()->toDateTimeString())->fuera_horario);

        $this->iaConContenido('no es json', 500);
        $s = $this->preguntar('¿Tiene garantía?', now()->addMinutes(2)->toDateTimeString());
        $this->assertSame([S::ERROR, null], [$s->estado, $s->fuera_horario]);
        Queue::assertNothingPushed();
    }

    public function test_pedida_a_mano_no_se_programa(): void
    {
        $this->simular();
        $m = $this->mensaje('¿Viene con las correderas?');
        $pedida = S::create(['ml_conversacion_id' => $this->conversacion->id, 'ml_mensaje_id' => $m->id, 'estado' => 'generando', 'pedida_por' => auth()->id()]);

        $s = app(SugeridorMercadoLibre::class)->evaluar($this->conversacion->fresh(), $pedida)->fresh();
        $this->assertSame([S::PERSONA, null], [$s->estado, $s->fuera_horario]);
    }

    public function test_post_venta_y_compras_nunca(): void
    {
        $this->simular();
        foreach (['post_venta', MercadoLibreConversacion::COMPRA] as $tipo) {
            $conversacion = MercadoLibreConversacion::create(['tipo' => $tipo, 'comprador_ml_id' => $tipo, 'pack_id_ml' => $tipo.'1', 'estado' => 'pendiente']);
            $m = MercadoLibreMensaje::create(['ml_conversacion_id' => $conversacion->id, 'ml_id' => $tipo, 'origen' => 'comprador', 'texto' => 'hola', 'enviado_en' => now()]);
            $s = S::create(['ml_conversacion_id' => $conversacion->id, 'ml_mensaje_id' => $m->id, 'estado' => S::PERSONA, 'modo' => 'persona', 'caso' => S::PREGUNTA]);

            app(RespuestaFueraHorario::class)->programar($s);
            $this->assertNull($s->fresh()->fuera_horario, $tipo);
        }
        Queue::assertNothingPushed();
    }

    public function test_apagada_simula_y_con_el_bot_apagado_no_anota(): void
    {
        $this->simular();
        MercadoLibreBotConfiguracion::actual()->update(['automatico' => false]);
        $s = $this->preguntar();
        $this->assertSame(S::FH_SIMULADA, $this->correrTrabajo($s)->fuera_horario);

        Carbon::setTestNow(self::MARTES_22);
        $otra = $this->preguntar('¿Y la otra medida?', now()->addSecond()->toDateTimeString());
        MercadoLibreBotConfiguracion::actual()->update(['activo' => false]);
        $this->assertNull($this->correrTrabajo($otra)->fuera_horario);

        $this->assertSame(0, $this->enviados());
    }

    public function test_tope_del_dia_y_una_por_comprador_cada_12_horas(): void
    {
        $this->simular();
        $s = $this->preguntar();
        S::where('id', $s->id)->update(['fuera_horario' => S::FH_ENVIADA, 'fuera_horario_en' => now()->subHours(2)]);

        $segunda = $this->preguntar('¿Y en negro?', now()->addMinute()->toDateTimeString());
        $this->assertSame(S::FH_REPETIDA, $this->correrTrabajo($segunda)->fuera_horario);

        Carbon::setTestNow(self::MARTES_22);
        $otra = MercadoLibreConversacion::create(['tipo' => 'pregunta', 'comprador_ml_id' => '111', 'publicacion_id_ml' => 'MLA500', 'estado' => 'pendiente']);
        $base = MercadoLibreMensaje::create(['ml_conversacion_id' => $otra->id, 'ml_id' => 'viejo', 'origen' => 'comprador', 'texto' => 'x', 'enviado_en' => now()->subHour()]);
        for ($i = 0; $i < 30; $i++) {
            S::create(['ml_conversacion_id' => $otra->id, 'ml_mensaje_id' => $base->id, 'estado' => S::PERSONA, 'fuera_horario' => S::FH_ENVIADA, 'fuera_horario_en' => now()->subMinutes($i)]);
        }
        $this->conversacion = $otra;
        $tercera = $this->preguntar('¿Hacen envíos?');
        $this->assertSame(S::FH_TOPE, $this->correrTrabajo($tercera)->fuera_horario);
        $this->assertSame(0, $this->enviados());
    }

    public function test_entra_en_horario_o_ya_abrio_al_enviar(): void
    {
        $this->simular();
        Carbon::setTestNow('2026-12-15 11:55:00'); // martes 8:55: entra fuera de horario
        $s = $this->preguntar('¿Y en negro?', now()->toDateTimeString());
        $this->assertSame(S::FH_PROGRAMADA, $s->fuera_horario);
        $this->assertSame(S::FH_EN_HORARIO, $this->correrTrabajo($s)->fuera_horario); // al enviar son las 9:05

        Carbon::setTestNow('2026-12-15 21:58:00'); // martes 18:58: entra en horario
        $this->assertNull($this->preguntar('¿Hacen envíos?', now()->toDateTimeString())->fuera_horario);
        $this->assertSame(0, $this->enviados());
    }

    public function test_fallas_de_mercado_libre_no_se_reintentan_ni_guardan_textos(): void
    {
        Log::spy();
        $this->simular('nada', 'UNANSWERED', 200, 500);
        $s = $this->preguntar('TEXTO-PRIVADO-DEL-COMPRADOR');
        $this->assertSame(S::FH_FALLIDA, $this->correrTrabajo($s)->fuera_horario);
        $this->assertSame(0, $this->enviados());

        Carbon::setTestNow(self::MARTES_22);
        $this->simular('nada', 'UNANSWERED', 400);
        $otra = $this->preguntar('TEXTO-PRIVADO-2', now()->addMinute()->toDateTimeString());
        $otra = $this->correrTrabajo($otra);
        $this->assertSame(S::FH_FALLIDA, $otra->fuera_horario);
        $this->assertSame(1, $this->enviados());
        $this->assertSame(1, (new EnviarRespuestaFueraHorario($otra->id))->tries);

        Log::shouldHaveReceived('warning')->withArgs(fn ($m, $ctx = []) => ! str_contains(json_encode($ctx), 'TEXTO-PRIVADO'));
        Log::shouldNotHaveReceived('warning', [\Mockery::any(), \Mockery::on(fn ($ctx) => str_contains(json_encode($ctx), 'TEXTO-PRIVADO'))]);
    }

    public function test_dos_preguntas_seguidas_se_programa_solo_la_ultima(): void
    {
        $this->simular();
        $this->mensaje('¿Viene con correderas?');
        $s = $this->preguntar('¿Y en negro?', now()->addSeconds(30)->toDateTimeString());

        $this->assertSame(1, S::where('fuera_horario', S::FH_PROGRAMADA)->count());
        $this->assertSame('¿Y en negro?', $s->mensaje->texto);
    }
}
