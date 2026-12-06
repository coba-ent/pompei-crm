<?php

namespace App\Http\Controllers;

use App\Models\Planificacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Calendario de Planificaciones (spec 108): vista sobre las Planificaciones de la spec 107, sin
 * entidades ni tablas nuevas. Alta/edición/borrado/cambio de estado se hacen contra los endpoints
 * de `PlanificacionController` — acá sólo vive la pantalla y el endpoint de eventos para
 * FullCalendar.
 */
class CalendarioController extends Controller
{
    private const TIPO_LABELS = [
        'instalacion' => 'Instalación',
        'envio' => 'Envío',
        'otro' => 'Otro',
    ];

    public function index(): View
    {
        return view('calendario.index', ['CurrentPage' => 'calendario']);
    }

    /**
     * Eventos del rango visible, una entrada por Planificación aunque agrupe N ventas (FR-006).
     * El frontend es responsable de descartar respuestas cuyo rango no coincida con el visible
     * (FR-008, carrera de navegación rápida entre meses) — acá sólo se filtra por lo pedido.
     */
    public function eventos(Request $request): JsonResponse
    {
        $desde = $request->input('start');
        $hasta = $request->input('end');

        $query = Planificacion::query()
            ->with(['tecnico:id,nombre', 'transportista:id,nombre', 'responsable:id,name', 'ventas.cliente:id,nombre']);

        if ($desde) {
            $query->whereDate('fecha', '>=', $desde);
        }
        if ($hasta) {
            $query->whereDate('fecha', '<', $hasta);
        }
        if ($request->filled('tipo')) {
            $query->whereIn('tipo', (array) $request->input('tipo'));
        }
        if ($request->filled('estado')) {
            $query->whereIn('estado', (array) $request->input('estado'));
        }
        if ($request->filled('tecnico_id')) {
            $query->whereIn('tecnico_id', (array) $request->input('tecnico_id'));
        }
        if ($request->filled('transportista_id')) {
            $query->whereIn('transportista_id', (array) $request->input('transportista_id'));
        }

        $planificaciones = $query->orderBy('fecha')->get();

        return response()->json($planificaciones->map(fn (Planificacion $p) => $this->aEvento($p))->values());
    }

    private function aEvento(Planificacion $p): array
    {
        $tipoLabel = self::TIPO_LABELS[$p->tipo] ?? $p->tipo;
        $estadoLabel = Planificacion::etiquetaEstado($p->tipo, $p->estado);

        $ventasCount = $p->ventas->count();
        $quien = $p->tipo === 'envio'
            ? ($p->transportista->nombre ?? null)
            : ($p->tecnico->nombre ?? null);

        $titulo = $tipoLabel.($quien ? ' — '.$quien : '')
            .($ventasCount > 1 ? " ({$ventasCount} ventas)" : '');

        $fecha = optional($p->fecha)->format('Y-m-d');
        $allDay = empty($p->hora);
        $start = $allDay ? $fecha : $fecha.'T'.$p->hora;

        return [
            'id' => $p->id,
            'title' => $titulo,
            'start' => $start,
            'allDay' => $allDay,
            'className' => 'evt-'.$p->tipo.' evt-'.$p->estado,
            'extendedProps' => [
                'tipo' => $p->tipo,
                'tipo_label' => $tipoLabel,
                'estado' => $p->estado,
                'estado_label' => $estadoLabel,
                'direccion' => $p->direccion,
                'tecnico' => $p->tecnico->nombre ?? null,
                'transportista' => $p->transportista->nombre ?? null,
                'responsable' => $p->responsable->name ?? null,
                'ventas_count' => $ventasCount,
                'notas' => $p->notas,
            ],
        ];
    }
}
