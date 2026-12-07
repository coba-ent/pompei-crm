<?php

namespace App\Services\Whatsapp;

use App\Enums\Whatsapp\DatoPlantilla;
use App\Models\Integraciones\WhatsappPlantilla;

/**
 * Spec 117 — arma, a partir de una plantilla, su mapa variable → dato y los datos de un documento,
 * tanto la vista previa (el texto que va a leer el cliente) como los `components` del envío.
 *
 * Ninguna variable sale vacía: un dato vacío usa el reemplazo neutro del catálogo. Los valores se
 * sanean según las reglas de Meta para parámetros (sin saltos de línea ni tabs, sin espacios de más).
 */
class RenderizadorPlantilla
{
    /**
     * @param  array<string, string>  $mapa  variable → dato
     * @param  array<string, ?string>  $datos  dato → valor
     * @return array<string, string> variable → valor final
     */
    public function valores(WhatsappPlantilla $plantilla, array $mapa, array $datos): array
    {
        $valores = [];
        foreach ($plantilla->listaVariables() as $variable) {
            $dato = DatoPlantilla::tryFrom((string) ($mapa[$variable] ?? ''));
            $crudo = $dato ? ($datos[$dato->value] ?? null) : null;
            $valor = self::sanear((string) $crudo);
            $valores[$variable] = $valor !== '' ? $valor : ($dato?->reemplazo() ?? '-');
        }

        return $valores;
    }

    /** @param  array<string, string>  $valores */
    public function vistaPrevia(WhatsappPlantilla $plantilla, array $valores): string
    {
        return (string) preg_replace_callback('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', fn ($m) => $valores[$m[1]] ?? $m[0], (string) $plantilla->cuerpo);
    }

    /**
     * @param  array<string, string>  $valores
     * @return array<int, array<string, mixed>>
     */
    public function componentes(WhatsappPlantilla $plantilla, array $valores, ?string $mediaId = null, ?string $nombreArchivo = null): array
    {
        $componentes = [];

        if ($plantilla->conDocumento() && $mediaId) {
            $documento = ['id' => $mediaId];
            if ($nombreArchivo) {
                $documento['filename'] = $nombreArchivo;
            }
            $componentes[] = ['type' => 'header', 'parameters' => [['type' => 'document', 'document' => $documento]]];
        }

        $parametros = [];
        foreach ($plantilla->listaVariables() as $variable) {
            $parametro = ['type' => 'text', 'text' => $valores[$variable] ?? '-'];
            if ($plantilla->formato_parametros === 'named') {
                $parametro['parameter_name'] = $variable;
            }
            $parametros[] = $parametro;
        }
        if ($parametros !== []) {
            $componentes[] = ['type' => 'body', 'parameters' => $parametros];
        }

        return $componentes;
    }

    /** Payload completo de un mensaje de plantilla. */
    public function payload(WhatsappPlantilla $plantilla, string $telefono, array $componentes): array
    {
        $template = ['name' => $plantilla->nombre, 'language' => ['code' => $plantilla->idioma]];
        if ($componentes !== []) {
            $template['components'] = $componentes;
        }

        return [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $telefono,
            'type' => 'template',
            'template' => $template,
        ];
    }

    public static function sanear(string $valor): string
    {
        $valor = preg_replace('/[\r\n\t]+/', ' ', $valor);
        $valor = preg_replace('/ {2,}/', ' ', (string) $valor);

        return trim(mb_substr((string) $valor, 0, 500));
    }
}
