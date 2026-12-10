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
        $datos = self::normalizar($datos);
        $transportistaId = $datos['transportista_id'] ?? null;

        if (empty($transportistaId) && ! empty($datos['transportista_nombre'])) {
            $transportistaId = Transportista::create(['nombre' => $datos['transportista_nombre']])->id;
        }

        $planificacion = Planificacion::create([
            'tipo' => $datos['tipo'],
            'fecha' => $datos['fecha'],
            'fecha_hasta' => $datos['fecha_hasta'],
            'hora' => $datos['hora'],
            'hora_hasta' => $datos['hora_hasta'],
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

        self::sincronizarTrabajos($planificacion, $datos);

        return $planificacion;
    }

    /**
     * Spec 120 — rango y horario ya validados → valores a guardar (alta y edición):
     * fecha hasta vacía ⇒ un solo día; "Todo el día" ⇒ sin horas; sin hora desde no hay hora hasta.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public static function normalizar(array $datos): array
    {
        $datos['fecha_hasta'] = ! empty($datos['fecha_hasta']) ? $datos['fecha_hasta'] : $datos['fecha'];

        $todoElDia = filter_var($datos['todo_el_dia'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $datos['hora'] = $todoElDia || empty($datos['hora']) ? null : $datos['hora'];
        $datos['hora_hasta'] = $datos['hora'] && ! empty($datos['hora_hasta']) ? $datos['hora_hasta'] : null;

        return $datos;
    }

    /**
     * Trabajos a realizar (spec 120): sólo Instalación y Otro. Guardar como Envío los limpia en
     * vez de rechazar (research D4: un PUT del arrastre del Calendario nunca debe fallar por esto).
     *
     * @param  array<string, mixed>  $datos
     */
    public static function sincronizarTrabajos(Planificacion $planificacion, array $datos): void
    {
        $ids = ($datos['tipo'] ?? $planificacion->tipo) === 'envio' ? [] : array_map('intval', $datos['trabajo_ids'] ?? []);

        $planificacion->trabajos()->sync($ids);
    }
}
