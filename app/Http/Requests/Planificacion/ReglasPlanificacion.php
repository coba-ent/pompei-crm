<?php

namespace App\Http\Requests\Planificacion;

/**
 * Reglas de alta de una Planificación (spec 107), parametrizadas por prefijo para reusarlas tal
 * cual dentro de otro request: `''` en `StorePlanificacionRequest`, `'planificacion.'` en el bloque
 * opcional de `StoreVentaRequest` (US6). Una sola definición evita que el alta desde la venta
 * valide distinto que el alta normal.
 *
 * Coherencia tipo↔asignado (FR-008): `instalacion` prohíbe transportista, `envio` prohíbe
 * técnico. El `prohibited_if` referencia el campo `tipo` CON el prefijo.
 */
class ReglasPlanificacion
{
    /**
     * @return array<string, string>
     */
    public static function alta(string $prefijo = ''): array
    {
        $requerido = $prefijo === '' ? 'required' : 'required_with:'.rtrim($prefijo, '.');

        return [
            $prefijo.'tipo' => $requerido.'|in:instalacion,envio,otro',
            $prefijo.'fecha' => $requerido.'|date',
            $prefijo.'hora' => 'nullable|date_format:H:i',
            $prefijo.'direccion' => 'nullable|string|max:255',
            $prefijo.'notas' => 'nullable|string',
            $prefijo.'tecnico_id' => 'nullable|exists:tecnicos,id|prohibited_if:'.$prefijo.'tipo,envio',
            $prefijo.'transportista_id' => 'nullable|exists:transportistas,id|prohibited_if:'.$prefijo.'tipo,instalacion',
            $prefijo.'transportista_nombre' => 'nullable|string|max:255',
            $prefijo.'responsable_id' => 'nullable|exists:users,id',
        ];
    }
}
