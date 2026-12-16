<?php

namespace App\Services\MercadoLibre\Bot;

/**
 * Clasificador contra una API compatible con OpenAI (OpenRouter por defecto)
 * — spec 125, research R2/R3 y contracts/clasificador-ia.md.
 */
class ClasificadorIaCompatibleOpenAi implements ClasificadorIa
{
    public function __construct(private readonly ConsultaIa $ia) {}

    public function clasificar(Tanda $tanda, ContextoTanda $contexto, CatalogoCasos $catalogo, ?string $modelo = null): ResultadoClasificacion
    {
        $modelo = $modelo ?: (string) config('bot_mensajeria.ia.modelo');

        ['datos' => $datos, 'costo' => $costo, 'error' => $error] = $this->ia->json(
            $modelo, $this->promptSistema($catalogo), $this->promptUsuario($tanda, $contexto)
        );

        if ($datos === null) {
            return $this->error((string) $error, $modelo, $costo);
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
