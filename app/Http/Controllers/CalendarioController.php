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
        // Spec 123: horario de trabajo para `businessHours` de FullCalendar (una entrada por franja;
        // FullCalendar numera domingo = 0, nosotros 7).
        $businessHours = [];
        foreach (\App\Models\AgendaFranja::horarioPorDia() as $dia => $franjas) {
            foreach ($franjas as [$desde, $hasta]) {
                $businessHours[] = ['daysOfWeek' => [$dia % 7], 'startTime' => $desde, 'endTime' => $hasta];
            }
        }

        return view('calendario.index', ['CurrentPage' => 'calendario', 'businessHours' => $businessHours]);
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
            ->with(['tecnico:id,nombre', 'transportista:id,nombre', 'responsable:id,name', 'ventas.cliente:id,nombre', 'trabajos:id,nombre']);

        // Spec 120 (FR-011): por solapamiento — una planificación del 14 al 15 aparece mirando
        // sólo el 15. FullCalendar manda `end` exclusivo.
        $query->queSolapa($desde ? substr($desde, 0, 10) : null, $hasta ? substr($hasta, 0, 10) : null, true);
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

        $trabajos = $p->trabajos->pluck('nombre')->all();

        // Spec 120: trabajos después del técnico (FR-008); en varios días con horario, el horario
        // va al principio del texto porque el evento se dibuja como barra de días (FR-018).
        $titulo = $tipoLabel.($quien ? ' — '.$quien : '')
            .($trabajos ? ' · '.implode(', ', $trabajos) : '')
            .($ventasCount > 1 ? " ({$ventasCount} ventas)" : '');

        $fecha = optional($p->fecha)->format('Y-m-d');
        $hora = $p->hora ? substr($p->hora, 0, 5) : null;
        $horaHasta = $p->hora_hasta ? substr($p->hora_hasta, 0, 5) : null;
        $variosDias = $p->esDeVariosDias();

        if ($variosDias) {
            // Barra de días completos; `end` exclusivo en eventos de día completo.
            $allDay = true;
            $start = $fecha;
            $end = $p->fecha_hasta->copy()->addDay()->format('Y-m-d');
            if ($hora) {
                $titulo = $hora.($horaHasta ? '–'.$horaHasta : '').' · '.$titulo;
            }
        } else {
            $allDay = $hora === null;
            $start = $allDay ? $fecha : $fecha.'T'.$hora;
            $end = (! $allDay && $horaHasta) ? $fecha.'T'.$horaHasta : null;
        }

        $evento = [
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
                'fecha_hasta' => optional($p->fecha_hasta)->format('Y-m-d'),
                'hora' => $hora,
                'hora_hasta' => $horaHasta,
                'todo_el_dia' => $hora === null,
                'trabajos' => $trabajos,
            ],
        ];

        if ($end) {
            $evento['end'] = $end;
        }

        return $evento;
    }
}
