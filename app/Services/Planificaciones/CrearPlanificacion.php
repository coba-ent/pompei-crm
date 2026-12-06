<?php

namespace App\Services\Planificaciones;

use App\Models\Planificacion;
use App\Models\Transportista;

/**
 * Alta de una Planificación (spec 107). Una sola implementación para los dos caminos de alta:
 * el modal de Planificaciones (`PlanificacionController::store`) y la emisión de la Venta con el
 * bloque opcional `planificacion` (US6, `VentaController::store`). No abre transacción propia: la
 * del llamador decide la atomicidad (en la emisión, la misma que la de la venta — FR-036).
 *
 * El estado siempre arranca `pendiente` (FR-004), aunque los datos traigan otro.
 */
class CrearPlanificacion
{
    /**
     * @param  array<string, mixed>  $datos  datos ya validados
     * @param  list<int>  $ventaIds  ventas a asociar
     */
    public function ejecutar(array $datos, array $ventaIds = []): Planificacion
    {
        $transportistaId = $datos['transportista_id'] ?? null;

        if (empty($transportistaId) && ! empty($datos['transportista_nombre'])) {
            $transportistaId = Transportista::create(['nombre' => $datos['transportista_nombre']])->id;
        }

        $planificacion = Planificacion::create([
            'tipo' => $datos['tipo'],
            'fecha' => $datos['fecha'],
            'hora' => $datos['hora'] ?? null,
            'estado' => 'pendiente',
            'direccion' => $datos['direccion'] ?? null,
            'notas' => $datos['notas'] ?? null,
            'tecnico_id' => $datos['tecnico_id'] ?? null,
            'transportista_id' => $transportistaId,
            'responsable_id' => $datos['responsable_id'] ?? null,
            'creado_por_id' => auth()->id(),
        ]);

        if (! empty($ventaIds)) {
            $planificacion->ventas()->sync($ventaIds);
        }

        return $planificacion;
    }
}
