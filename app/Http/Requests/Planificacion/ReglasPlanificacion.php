<?php

namespace App\Http\Requests\Planificacion;

use Carbon\Carbon;
use Closure;

/**
 * Reglas de alta/edición de una Planificación (specs 107 y 120), parametrizadas por prefijo para
 * reusarlas tal cual dentro de otro request: `''` en `Store/UpdatePlanificacionRequest`,
 * `'planificacion.'` en el bloque opcional de `StoreVentaRequest` (US6). Una sola definición evita
 * que el alta desde la venta valide distinto que el alta normal.
 *
 * Coherencia tipo↔asignado (FR-008 de la 107): `instalacion` prohíbe transportista, `envio` prohíbe
 * técnico. El `prohibited_if` referencia el campo `tipo` CON el prefijo.
 *
 * Spec 120: `fecha`/`hora` son la fecha/hora DESDE. `todo_el_dia`:
 * - `1` ⇒ se descartan las horas (`exclude_if`);
 * - `0` ⇒ la hora desde es obligatoria (`required_if_declined`);
 * - ausente ⇒ hora opcional, como en la 107 (compatibilidad del contrato).
 * `trabajo_ids` se acepta siempre; con tipo envío se ignora y se limpia (research D4).
 */
class ReglasPlanificacion
{
    public const MAX_DIAS_RANGO = 31;

    /**
     * @return array<string, mixed>
     */
    public static function alta(string $prefijo = ''): array
    {
        $requerido = $prefijo === '' ? 'required' : 'required_with:'.rtrim($prefijo, '.');
        $todoElDia = $prefijo.'todo_el_dia';

        return [
            $prefijo.'tipo' => $requerido.'|in:instalacion,envio,otro',
            $prefijo.'fecha' => $requerido.'|date',
            $prefijo.'fecha_hasta' => [
                'nullable', 'date', 'after_or_equal:'.$prefijo.'fecha',
                function (string $atributo, mixed $valor, Closure $falla) use ($prefijo) {
                    $desde = request()->input($prefijo.'fecha');
                    if (! $valor || ! $desde) {
                        return;
                    }
                    try {
                        $dias = Carbon::parse($desde)->startOfDay()->diffInDays(Carbon::parse($valor)->startOfDay(), false);
                    } catch (\Throwable) {
                        return; // el formato lo informa la regla `date`
                    }
                    if ($dias > self::MAX_DIAS_RANGO) {
                        $falla('El rango no puede superar los '.self::MAX_DIAS_RANGO.' días.');
                    }
                },
            ],
            $todoElDia => 'nullable|boolean',
            $prefijo.'hora' => 'exclude_if:'.$todoElDia.',1,true|required_if_declined:'.$todoElDia.'|required_with:'.$prefijo.'hora_hasta|nullable|date_format:H:i',
            $prefijo.'hora_hasta' => 'exclude_if:'.$todoElDia.',1,true|nullable|date_format:H:i|after:'.$prefijo.'hora',
            $prefijo.'direccion' => 'nullable|string|max:255',
            $prefijo.'notas' => 'nullable|string',
            $prefijo.'tecnico_id' => 'nullable|exists:tecnicos,id|prohibited_if:'.$prefijo.'tipo,envio',
            $prefijo.'transportista_id' => 'nullable|exists:transportistas,id|prohibited_if:'.$prefijo.'tipo,instalacion',
            $prefijo.'transportista_nombre' => 'nullable|string|max:255',
            $prefijo.'responsable_id' => 'nullable|exists:users,id',
            $prefijo.'trabajo_ids' => 'nullable|array',
            $prefijo.'trabajo_ids.*' => 'integer|exists:trabajos,id',
        ];
    }

    /**
     * Mensajes del contrato (contracts/planificaciones-api.md), en español y en el campo.
     *
     * @return array<string, string>
     */
    public static function mensajes(string $prefijo = ''): array
    {
        return [
            $prefijo.'fecha_hasta.after_or_equal' => 'La fecha hasta no puede ser anterior a la fecha desde.',
            $prefijo.'hora.required_if_declined' => 'Ingresá la hora desde o marcá Todo el día.',
            $prefijo.'hora.required_with' => 'Para cargar la hora hasta, ingresá la hora desde.',
            $prefijo.'hora.date_format' => 'La hora tiene que ser HH:MM, por ejemplo 09:30.',
            $prefijo.'hora_hasta.date_format' => 'La hora tiene que ser HH:MM, por ejemplo 17:00.',
            $prefijo.'hora_hasta.after' => 'La hora hasta tiene que ser posterior a la hora desde.',
        ];
    }
}
