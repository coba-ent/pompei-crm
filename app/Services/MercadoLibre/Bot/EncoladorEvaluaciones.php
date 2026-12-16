<?php

namespace App\Services\MercadoLibre\Bot;

use App\Jobs\EvaluarTandaMercadoLibre;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreMensaje;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Encola al bot lo recién recibido, venga del aviso de Mercado Libre o de la relectura (spec 126, R1). */
class EncoladorEvaluaciones
{
    /**
     * Una evaluación por conversación con mensajes nuevos del comprador, con demora para que termine de
     * escribir. Las preguntas de publicaciones también: se les busca la respuesta (spec 128).
     *
     * @param  list<MercadoLibreMensaje>  $mensajes
     */
    public function encolar(array $mensajes): void
    {
        try {
            $delComprador = collect($mensajes)->where('origen', 'comprador');

            if ($delComprador->isEmpty() || ! MercadoLibreBotConfiguracion::actual()->activo) {
                return;
            }

            $delComprador->groupBy('ml_conversacion_id')
                ->each(fn ($grupo) => EvaluarTandaMercadoLibre::dispatch(
                    $grupo->sortBy([['enviado_en', 'asc'], ['id', 'asc']])->last()->id
                )->delay(now()->addSeconds((int) config('bot_mensajeria.espera_segundos', 60))));
        } catch (Throwable $e) {
            // El mensaje ya está guardado: una falla del bot no puede hacer fallar la recepción (FR-029).
            Log::warning('[bot-ml] no se pudo encolar la evaluación', ['error' => class_basename($e)]);
        }
    }
}
