<?php

namespace Tests\Feature\Bot\Automatico;

use App\Jobs\EnviarRespuestaAutomatica;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomaticaPreguntas;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Bot\Preguntas\PreparaPregunta;

/** Pregunta de publicación con el interruptor de preguntas automáticas (spec 133). ML y la IA simulados. */
trait PreparaPreguntaAutomatica
{
    use PreparaPregunta;

    private int $preguntas = 0;

    protected function prenderAutomaticas(): void
    {
        MercadoLibreBotConfiguracion::actual()->cambiarPreguntasAutomaticas(true, null);
    }

    /** La IA encuentra (o no) la respuesta; ML informa el estado de la pregunta y acepta (o no) la respuesta. */
    protected function simular(string $resultado = 'responde', string $estado = 'UNANSWERED', int $statusPregunta = 200, int $statusEnvio = 200): void
    {
        $this->iaPropone(['resultado' => $resultado, 'respuesta' => $resultado === 'responde' ? 'Mide 20 cm de ancho.' : '',
            'citas' => $resultado === 'responde' ? [['fuente' => 'F1', 'texto' => 'Ancho: 20 cm']] : []]);
        Http::fake([
            'api.argentinadatos.com/*' => Http::response([]),
            'api.mercadolibre.com/oauth/token' => Http::response(['access_token' => 'nuevo', 'refresh_token' => 'otro', 'expires_in' => 21600, 'user_id' => 1]),
            'api.mercadolibre.com/questions/*' => Http::response(['status' => $estado], $statusPregunta),
            'api.mercadolibre.com/answers' => Http::response(['id' => 1], $statusEnvio),
        ]);
    }

    protected function preguntar(string $texto = '¿Cuánto mide de ancho?'): ?S
    {
        $this->mensaje($texto.(++$this->preguntas > 1 ? ' ('.$this->preguntas.')' : ''));

        return $this->evaluar();
    }

    protected function correr(S $s): S
    {
        (new EnviarRespuestaAutomatica($s->id))->handle(app(RespuestaAutomaticaPreguntas::class));

        return $s->fresh();
    }

    protected function enviados(): int
    {
        return count(Http::recorded(fn ($r) => str_ends_with($r->url(), '/answers') && $r->method() === 'POST'));
    }
}
