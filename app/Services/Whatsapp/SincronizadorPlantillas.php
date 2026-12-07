<?php

namespace App\Services\Whatsapp;

use App\Models\Integraciones\WhatsappConfiguracion;
use App\Models\Integraciones\WhatsappPlantilla;
use Illuminate\Support\Carbon;

/**
 * Spec 117 (FR-008) — trae de Meta las plantillas de la cuenta y actualiza la copia local.
 * Una plantilla que ya no está en Meta no se borra (puede haber mensajes que la referencian):
 * queda `ELIMINADA` y deja de servir para enviar.
 */
class SincronizadorPlantillas
{
    public function __construct(private readonly ClienteWhatsapp $cliente) {}

    public function sincronizar(): RespuestaWhatsapp
    {
        $respuesta = $this->cliente->plantillas();
        if (! $respuesta->ok) {
            return $respuesta;
        }

        $ahora = Carbon::now();
        $vistos = [];

        foreach ($respuesta->get('data', []) as $item) {
            $metaId = (string) ($item['id'] ?? '');
            if ($metaId === '') {
                continue;
            }
            $vistos[] = $metaId;

            $this->guardar($item, $ahora);
        }

        WhatsappPlantilla::query()
            ->whereNotIn('meta_id', $vistos === [] ? [''] : $vistos)
            ->update(['estado' => WhatsappPlantilla::ESTADO_ELIMINADA, 'updated_at' => $ahora]);

        WhatsappConfiguracion::instancia()->forceFill(['plantillas_sincronizadas_en' => $ahora])->save();

        return $respuesta;
    }

    /** Guarda (crea o actualiza) una plantilla a partir de la representación de Meta. */
    public function guardar(array $item, ?Carbon $cuando = null): WhatsappPlantilla
    {
        $encabezado = null;
        $cuerpo = null;
        foreach ($item['components'] ?? [] as $componente) {
            $tipo = strtoupper((string) ($componente['type'] ?? ''));
            if ($tipo === 'HEADER') {
                $encabezado = strtoupper((string) ($componente['format'] ?? 'TEXT'));
            } elseif ($tipo === 'BODY') {
                $cuerpo = (string) ($componente['text'] ?? '');
            }
        }

        $datos = [
            'nombre' => (string) ($item['name'] ?? ''),
            'idioma' => (string) ($item['language'] ?? ''),
            'categoria' => strtoupper((string) ($item['category'] ?? '')),
            'estado' => strtoupper((string) ($item['status'] ?? '')),
            'formato_parametros' => strtolower((string) ($item['parameter_format'] ?? 'positional')) === 'named' ? 'named' : 'positional',
            'tipo_encabezado' => $encabezado,
            'cuerpo' => $cuerpo,
            'variables' => WhatsappPlantilla::extraerVariables($cuerpo),
            'motivo_rechazo' => self::motivo($item['rejected_reason'] ?? null),
            'sincronizada_en' => $cuando ?? Carbon::now(),
        ];

        $plantilla = WhatsappPlantilla::query()->where('meta_id', (string) $item['id'])->first()
            ?? WhatsappPlantilla::query()->where('nombre', $datos['nombre'])->where('idioma', $datos['idioma'])->first()
            ?? new WhatsappPlantilla;

        $plantilla->fill($datos + ['meta_id' => (string) $item['id']])->save();

        return $plantilla;
    }

    private static function motivo(mixed $motivo): ?string
    {
        $motivo = is_string($motivo) ? trim($motivo) : '';

        return $motivo === '' || strtoupper($motivo) === 'NONE' ? null : mb_substr($motivo, 0, 255);
    }
}
