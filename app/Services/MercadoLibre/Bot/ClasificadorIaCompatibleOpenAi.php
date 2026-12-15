<?php

namespace App\Services\MercadoLibre\Bot;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Clasificador contra una API compatible con OpenAI (OpenRouter por defecto)
 * — spec 125, research R2/R3 y contracts/clasificador-ia.md. Usa el cliente
 * HTTP de Laravel para poder configurar la dirección y leer `usage.cost`.
 * Nunca registra la clave ni el contenido de los mensajes.
 */
class ClasificadorIaCompatibleOpenAi implements ClasificadorIa
{
    public function clasificar(Tanda $tanda, ContextoTanda $contexto, CatalogoCasos $catalogo, ?string $modelo = null): ResultadoClasificacion
    {
        $modelo = $modelo ?: (string) config('bot_mensajeria.ia.modelo');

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
                        ['role' => 'system', 'content' => $this->promptSistema($catalogo)],
                        ['role' => 'user', 'content' => $this->promptUsuario($tanda, $contexto)],
                    ],
                ]);
        } catch (Throwable $e) {
            return $this->error('No se pudo consultar a la IA ('.class_basename($e).').', $modelo);
        }

        $costo = (float) ($respuesta->json('usage.cost') ?? 0);

        if (! $respuesta->successful()) {
            return $this->error('La IA respondió HTTP '.$respuesta->status().'.', $modelo, $costo);
        }

        $contenido = (string) $respuesta->json('choices.0.message.content', '');
        $datos = json_decode($this->limpiarJson($contenido), true);

        if (! is_array($datos)) {
            return $this->error('La IA no devolvió JSON válido.', $modelo, $costo);
        }

        $caso = $datos['caso'] ?? null;
        $confianza = $datos['confianza'] ?? null;

        if (! is_string($caso) || ($caso !== 'otro' && ! $catalogo->existe($caso))) {
            return $this->error('La IA devolvió un caso que no existe en el catálogo.', $modelo, $costo);
        }

        if (! is_numeric($confianza) || $confianza < 0 || $confianza > 1) {
            return $this->error('La IA devolvió una confianza inválida.', $modelo, $costo);
        }

        return new ResultadoClasificacion($caso, (float) $confianza, mb_substr((string) ($datos['motivo'] ?? ''), 0, 300), $costo, $modelo);
    }

    private function error(string $mensaje, string $modelo, float $costo = 0.0): ResultadoClasificacion
    {
        return new ResultadoClasificacion(null, null, '', $costo, $modelo, $mensaje);
    }

    private function limpiarJson(string $contenido): string
    {
        $contenido = trim($contenido);
        if (preg_match('/\{.*\}/s', $contenido, $m)) {
            return $m[0];
        }

        return $contenido;
    }

    public function promptSistema(CatalogoCasos $catalogo): string
    {
        $casos = collect($catalogo->todos())
            ->map(fn (array $c, string $codigo) => "- {$codigo}: {$c['descripcion']}")
            ->implode("\n");

        return "Sos el clasificador de mensajes post-venta de un vendedor de Mercado Libre en Argentina "
            ."(sanitarios, griferías y muebles de baño: botiquines, espejos, cajoneras, repuestos FV/Ferrum).\n"
            ."Te paso los mensajes NUEVOS del comprador (una tanda) y, como contexto, la conversación previa. "
            ."Clasificá SÓLO la tanda nueva en UNO de estos casos:\n{$casos}\n"
            ."- otro: cualquier otra cosa, saludos sin pedido concreto, mensajes que no se entienden, o mezcla de temas sin uno principal claro.\n\n"
            ."Reglas:\n"
            ."- Elegí el caso por lo que el comprador pide o informa en la tanda nueva, usando la conversación previa sólo para entenderla.\n"
            ."- Si la tanda trae dos pedidos distintos, elegí el más importante para el comprador y bajá la confianza.\n"
            ."- La confianza (0 a 1) es qué tan seguro estás de que ese es el caso correcto. Si dudás, usá 'otro' o una confianza baja.\n"
            ."- Respondé ÚNICAMENTE un objeto JSON: {\"caso\": \"<código>\", \"confianza\": <0..1>, \"motivo\": \"<máximo 15 palabras>\"}.";
    }

    public function promptUsuario(Tanda $tanda, ContextoTanda $contexto): string
    {
        $max = (int) config('bot_mensajeria.ia.mensajes_previos', 12);
        $previos = array_slice($contexto->previos, -$max);

        $lineas = array_map(function (MensajeTanda $m) {
            $quien = $m->esDelComprador() ? 'Comprador' : 'Vendedor';
            $texto = $m->tieneTexto() ? trim($m->texto) : '';

            return "{$quien}: ".trim($texto.($m->adjunto ? ' [adjuntó un archivo/foto]' : ''));
        }, $previos);

        $nuevos = array_map(fn (MensajeTanda $m) => '- '.trim(($m->tieneTexto() ? trim($m->texto) : '').($m->adjunto ? ' [adjuntó una foto]' : '')),
            $tanda->mensajes);

        return 'Conversación previa:'."\n".($lineas ? implode("\n", $lineas) : '(no hay)')
            ."\n\nMensajes NUEVOS del comprador a clasificar:\n".implode("\n", $nuevos);
    }
}
