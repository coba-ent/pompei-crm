<?php

namespace App\Services\MercadoLibre\Bot;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Pedido a la IA por una API compatible con OpenAI (OpenRouter por defecto) que tiene que contestar un
 * objeto JSON. Lo comparten el clasificador (spec 125) y el redactor de respuestas (spec 128). Nunca
 * registra la clave ni el contenido.
 */
class ConsultaIa
{
    /** @return array{datos: ?array<string, mixed>, costo: float, error: ?string} */
    public function json(string $modelo, string $sistema, string $usuario): array
    {
        try {
            $respuesta = Http::withToken((string) config('bot_mensajeria.ia.api_key'))
                ->acceptJson()
                ->timeout((int) config('bot_mensajeria.ia.timeout_segundos', 30))
                ->post(rtrim((string) config('bot_mensajeria.ia.base_uri'), '/').'/chat/completions', [
                    'model' => $modelo,
                    'temperature' => 0,
                    'response_format' => ['type' => 'json_object'],
                    'usage' => ['include' => true],
                    'messages' => [
                        ['role' => 'system', 'content' => $sistema],
                        ['role' => 'user', 'content' => $usuario],
                    ],
                ]);
        } catch (Throwable $e) {
            return ['datos' => null, 'costo' => 0.0, 'error' => 'No se pudo consultar a la IA ('.class_basename($e).').'];
        }

        $costo = (float) ($respuesta->json('usage.cost') ?? 0);

        if (! $respuesta->successful()) {
            return ['datos' => null, 'costo' => $costo, 'error' => 'La IA respondió HTTP '.$respuesta->status().'.'];
        }

        $contenido = trim((string) $respuesta->json('choices.0.message.content', ''));
        $datos = json_decode(preg_match('/\{.*\}/s', $contenido, $m) ? $m[0] : $contenido, true);

        return is_array($datos)
            ? ['datos' => $datos, 'costo' => $costo, 'error' => null]
            : ['datos' => null, 'costo' => $costo, 'error' => 'La IA no devolvió JSON válido.'];
    }
}
