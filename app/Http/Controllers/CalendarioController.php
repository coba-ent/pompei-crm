<?php

namespace App\Http\Controllers;

use App\Models\Planificacion;
use App\Services\Whatsapp\TelefonosCliente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Calendario de Planificaciones (spec 108): vista sobre las Planificaciones de la spec 107, sin
 * entidades ni tablas nuevas. Alta/edición/borrado/cambio de estado se hacen contra los endpoints
 * de `PlanificacionController` — acá sólo vive la pantalla y el endpoint de eventos para
 * FullCalendar.
 */
class CalendarioController extends Controller
{
    public function __construct(private readonly TelefonosCliente $telefonos) {}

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
            ->with(['tecnico:id,nombre', 'transportista:id,nombre', 'responsable:id,nombre', 'ventas.cliente', 'trabajos:id,nombre']);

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

    /** "13 a 19", "9:30 a 13", "9 hs" (sin hora hasta) o "Todo el día". */
    public static function textoHorario(?string $hora, ?string $horaHasta): string
    {
        if (! $hora) {
            return 'Todo el día';
        }
        $corta = fn (string $h) => preg_replace('/^0(?=\d)/', '', str_ends_with($h, ':00') ? substr($h, 0, 2) : $h);

        return $horaHasta ? $corta($hora).' a '.$corta($horaHasta) : $corta($hora).' hs';
    }

    /** Cliente(s) de las ventas, sin el teléfono que suelen llevar en el nombre; sin venta, la dirección. */
    private function quienRecibe(Planificacion $p): ?string
    {
        $clientes = $p->ventas->pluck('cliente')->filter()->unique('id')
            ->map(fn ($c) => trim(preg_replace('/[\s\-\/]*\+?\d[\d\s\-]{6,}\d\s*$/', '', (string) $c->nombre)) ?: $c->nombre)
            ->values();

        if ($clientes->isEmpty()) {
            return $p->direccion ? Str::limit($p->direccion, 40) : null;
        }

        return $clientes->take(2)->implode(', ').($clientes->count() > 2 ? ' y '.($clientes->count() - 2).' más' : '');
    }

    private function aEvento(Planificacion $p): array
    {
        $tipoLabel = self::TIPO_LABELS[$p->tipo] ?? $p->tipo;
        $estadoLabel = Planificacion::etiquetaEstado($p->tipo, $p->estado);

        $ventasCount = $p->ventas->count();
        // Pedido de Tania (16/12/2026): el cliente en lugar del técnico (hay uno solo). En los envíos
        // sigue el transportista, que sí cambia; el técnico queda en "Ver" y en los filtros.
        $quien = implode(' · ', array_filter([
            $this->quienRecibe($p),
            $p->tipo === 'envio' ? $p->transportista?->nombre : null,
        ]));

        $trabajos = $p->trabajos->pluck('nombre')->all();

        $fecha = optional($p->fecha)->format('Y-m-d');
        $hora = $p->hora ? substr($p->hora, 0, 5) : null;
        $horaHasta = $p->hora_hasta ? substr($p->hora_hasta, 0, 5) : null;
        $variosDias = $p->esDeVariosDias();

        // Pedido de Tania (11/12/2026): el texto arranca con el horario ("13 a 19", "Todo el día")
        // en vez de "Instalación", para leer la agenda de un vistazo sin abrir cada trabajo. Como casi
        // todo es instalación, el tipo sólo se escribe cuando NO lo es (Envío / Otro); igual lo marca
        // el color. Spec 120: trabajos al final (FR-008).
        $titulo = self::textoHorario($hora, $horaHasta)
            .($p->tipo !== 'instalacion' ? ' · '.$tipoLabel : '')
            .($quien ? ' — '.$quien : '')
            .($trabajos ? ' · '.implode(', ', $trabajos) : '')
            .($ventasCount > 1 ? " ({$ventasCount} ventas)" : '');

        if ($variosDias) {
            // Barra de días completos; `end` exclusivo en eventos de día completo.
            $allDay = true;
            $start = $fecha;
            $end = $p->fecha_hasta->copy()->addDay()->format('Y-m-d');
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
            // Pedido de Tania (11/12/2026): lo que ocupa todo el día va en rojo (pisa el color del
            // tipo); lo que es de medio día (tiene hora) conserva el color de su tipo. Los envíos van
            // siempre con el suyo (16/12/2026): en rojo se confundían con el trabajo del técnico.
            'className' => 'evt-'.$p->tipo.' evt-'.$p->estado.($hora === null && $p->tipo !== 'envio' ? ' evt-todo-dia' : ''),
            'extendedProps' => [
                'tipo' => $p->tipo,
                'tipo_label' => $tipoLabel,
                'estado' => $p->estado,
                'estado_label' => $estadoLabel,
                'direccion' => $p->direccion,
                'tecnico' => $p->tecnico->nombre ?? null,
                'transportista' => $p->transportista->nombre ?? null,
                'responsable' => $p->responsable->nombre ?? null,
                'ventas_count' => $ventasCount,
                'notas' => $p->notas,
                'fecha_hasta' => optional($p->fecha_hasta)->format('Y-m-d'),
                'hora' => $hora,
                'hora_hasta' => $horaHasta,
                'todo_el_dia' => $hora === null,
                'trabajos' => $trabajos,
                // Chat de WhatsApp con cada cliente (link común, sin API): uno por cliente distinto.
                'whatsapp' => $p->ventas->pluck('cliente')->filter()->unique('id')
                    ->map(fn ($cliente) => $this->telefonos->enlaceChat($cliente))->filter()->values(),
            ],
        ];

        if ($end) {
            $evento['end'] = $end;
        }

        return $evento;
    }
}
