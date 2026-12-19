<?php

namespace Tests\Feature\Bot\Automatico;

use App\Jobs\EnviarRespuestaAutomatica;
use App\Models\Integraciones\MercadoLibreRespuestaEnviada;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\Mensajeria\NotificacionesMensajes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Spec 133 (US2): con el interruptor prendido, la respuesta encontrada sale sola una vez, por el circuito
 * normal, sin usuario y marcada como automática. Mercado Libre y la IA simulados; la cola falsa.
 */
class EnvioPreguntasAutomaticasTest extends TestCase
{
    use PreparaPreguntaAutomatica, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-15 15:00:00'); // martes 12:00 en Argentina: en horario
        Queue::fake();
        $this->prepararPregunta();
        $this->prenderAutomaticas();
    }

    private function assertEnviadaSola(S $s): void
    {
        $this->assertSame(S::AUTO_ENVIADA, $s->automatica, (string) $s->automatica_detalle);
        $respuesta = MercadoLibreRespuestaEnviada::where('ml_sugerencia_id', $s->id)->sole();
        $this->assertNull($respuesta->usuario_id);
        $this->assertSame('exito', $respuesta->resultado);
        $ultimo = $this->conversacion->mensajes()->where('origen', 'negocio')->latest('id')->first();
        $this->assertTrue($ultimo->automatica);
        $this->assertSame('respondida', $this->conversacion->fresh()->estado);
    }

    public function test_respuesta_encontrada_sale_sola_una_sola_vez(): void
    {
        $this->simular();
        $s = $this->preguntar();

        $this->assertSame([S::LISTA, S::AUTO_PROGRAMADA], [$s->estado, $s->automatica]);
        // Sale apenas está la sugerencia: sin demora extra (SC-003).
        Queue::assertPushed(EnviarRespuestaAutomatica::class, fn ($job) => $job->sugerenciaId === $s->id && $job->delay === null);

        $s = $this->correr($s);
        $this->assertEnviadaSola($s);
        $this->assertSame(1, $this->enviados());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/answers') && str_contains((string) $r['text'], 'Mide 20 cm de ancho.'));

        $this->correr($s); // una sola vez
        $this->assertSame(1, $this->enviados());
    }

    public function test_de_noche_sale_la_respuesta_y_no_el_aviso_de_fuera_de_horario(): void
    {
        Carbon::setTestNow('2026-12-16 01:00:00'); // martes 22:00 en Argentina
        \App\Models\Integraciones\MercadoLibreBotConfiguracion::actual()->update(['fuera_horario_activa' => true]);
        $this->simular();

        $s = $this->correr($this->preguntar());

        $this->assertNull($s->fuera_horario);
        $this->assertEnviadaSola($s);
        $this->assertSame(1, $this->enviados());
    }

    public function test_no_deja_aviso_en_la_campanita(): void
    {
        $this->simular();
        $this->correr($this->preguntar());

        $items = app(NotificacionesMensajes::class)->para((int) auth()->id())['items'];
        $this->assertSame([], array_values(array_filter($items, fn ($i) => $i['conversacion'] === $this->conversacion->id)));
    }

    public function test_la_bandeja_la_muestra_como_automatica(): void
    {
        $this->simular();
        $this->correr($this->preguntar());

        $this->getJson("/mensajeria/{$this->conversacion->id}")->assertOk()->assertJsonFragment(['automatica' => true]);
    }
}
