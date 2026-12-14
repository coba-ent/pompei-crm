<?php

namespace App\Http\Controllers;

use App\Http\Requests\Planificacion\StorePlanificacionRequest;
use App\Http\Requests\Planificacion\UpdatePlanificacionRequest;
use App\Models\Planificacion;
use App\Models\Transportista;
use App\Models\Venta;
use App\Services\Planificaciones\CrearPlanificacion;
use App\Services\Whatsapp\TelefonosCliente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/**
 * Planificaciones de Venta (spec 107): agenda de instalaciones/envíos/otros trabajos sobre una o
 * varias Ventas. Módulo aditivo puro: ninguna operación mueve stock, tesorería ni comprobantes
 * fiscales (FR-011, verificado por PlanificacionSinEfectosTest).
 */
class PlanificacionController extends Controller
{
    private const TIPO_LABELS = [
        'instalacion' => 'Instalación',
        'envio' => 'Envío',
        'otro' => 'Otro',
    ];

    public function data(Request $request): JsonResponse
    {
        $query = Planificacion::query()->with(['tecnico:id,nombre', 'transportista:id,nombre', 'responsable:id,nombre', 'ventas.cliente:id,nombre', 'trabajos:id,nombre']);

        if ($request->filled('venta_id')) {
            $ventaId = (int) $request->input('venta_id');
            $query->whereHas('ventas', fn (Builder $q) => $q->where('ventas.id', $ventaId));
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
        // Spec 120 (FR-012): por solapamiento — entra si alguno de sus días cae en el período.
        $query->queSolapa($request->input('desde') ?: null, $request->input('hasta') ?: null);

        return DataTables::eloquent($query)
            ->addColumn('tipo_label', fn (Planificacion $p) => self::TIPO_LABELS[$p->tipo] ?? $p->tipo)
            ->addColumn('estado_label', fn (Planificacion $p) => Planificacion::etiquetaEstado($p->tipo, $p->estado))
            ->addColumn('fecha_ar', fn (Planificacion $p) => $p->textoFecha())
            ->addColumn('horario_ar', fn (Planificacion $p) => $p->textoHorario())
            ->addColumn('todo_el_dia', fn (Planificacion $p) => $p->esTodoElDia())
            ->addColumn('trabajos', fn (Planificacion $p) => $p->trabajos->pluck('nombre')->all())
            ->editColumn('fecha', fn (Planificacion $p) => optional($p->fecha)->format('Y-m-d'))
            // `hora` es TIME de MySQL ("HH:MM:SS" crudo); se recorta a "HH:MM" para que la
            // columna de la tabla no muestre segundos de más (ver mismo ajuste en show()).
            ->editColumn('hora', fn (Planificacion $p) => $p->hora ? substr($p->hora, 0, 5) : null)
            ->editColumn('hora_hasta', fn (Planificacion $p) => $p->hora_hasta ? substr($p->hora_hasta, 0, 5) : null)
            ->editColumn('fecha_hasta', fn (Planificacion $p) => optional($p->fecha_hasta)->format('Y-m-d'))
            ->addColumn('tecnico', fn (Planificacion $p) => $p->tecnico ? ['id' => $p->tecnico->id, 'nombre' => $p->tecnico->nombre] : null)
            ->addColumn('transportista', fn (Planificacion $p) => $p->transportista ? ['id' => $p->transportista->id, 'nombre' => $p->transportista->nombre] : null)
            ->addColumn('responsable', fn (Planificacion $p) => $p->responsable ? ['id' => $p->responsable->id, 'name' => $p->responsable->nombre] : null)
            ->addColumn('ventas_count', fn (Planificacion $p) => $p->ventas->count())
            ->addColumn('ventas', fn (Planificacion $p) => $p->ventas->map(fn (Venta $v) => [
                'id' => $v->id,
                'cliente' => optional($v->cliente)->nombre,
            ])->values())
            ->rawColumns([])
            ->toJson();
    }

    public function opcionesVentas(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));

        $query = Venta::query()->with('cliente:id,nombre,domicilio')->orderByDesc('id');

        if ($q !== '') {
            $query->where(function (Builder $builder) use ($q) {
                $builder->where('id', 'like', "%{$q}%")
                    ->orWhereHas('cliente', fn (Builder $c) => $c->where('nombre', 'like', "%{$q}%"));
            });
        }

        $porPagina = 20;
        $pagina = max(1, (int) $request->input('page', 1));

        $paginator = $query->paginate($porPagina, ['id', 'cliente_id', 'fecha_emision'], 'page', $pagina);

        return response()->json([
            'data' => collect($paginator->items())->map(fn (Venta $v) => [
                'id' => $v->id,
                'nombre' => '#'.$v->id.' — '.(optional($v->cliente)->nombre ?: 'Sin cliente')
                    .($v->fecha_emision ? ' — '.$v->fecha_emision->format('d/m/Y') : ''),
                // FR-007: para precargar la dirección cuando el evento queda con una sola venta,
                // también desde el Calendario (antes sólo se conocía el domicilio de la venta
                // de la página).
                'cliente_domicilio' => optional($v->cliente)->domicilio,
            ]),
            'pagination' => ['more' => $paginator->hasMorePages()],
        ]);
    }

    public function store(StorePlanificacionRequest $request, CrearPlanificacion $crear): JsonResponse
    {
        $datos = $request->validated();

        $planificacion = DB::transaction(fn () => $crear->ejecutar($datos, $datos['venta_ids'] ?? []));

        return response()->json([
            'ok' => true,
            'mensaje' => 'Planificación creada.',
            'planificacion' => $planificacion->fresh(['tecnico', 'transportista', 'responsable', 'ventas', 'trabajos']),
        ], 201);
    }

    /**
     * Vista de sólo lectura de la Planificación (spec 108, modal "Ver" del Calendario): todo
     * formateado y con etiquetas legibles, a diferencia de show() que sirve al formulario de
     * edición (ids crudos, hora sin segundos). No comparten contrato a propósito: si el modal
     * de edición necesitara más datos, no hay que tocar este.
     */
    public function detalle(Planificacion $planificacion, TelefonosCliente $telefonos): JsonResponse
    {
        $planificacion->load(['tecnico', 'transportista', 'responsable', 'creadoPor', 'ventas.cliente', 'trabajos:id,nombre']);

        return response()->json([
            'id' => $planificacion->id,
            'tipo' => $planificacion->tipo,
            'tipo_label' => self::TIPO_LABELS[$planificacion->tipo] ?? $planificacion->tipo,
            'estado' => $planificacion->estado,
            'estado_label' => Planificacion::etiquetaEstado($planificacion->tipo, $planificacion->estado),
            'fecha_ar' => $planificacion->textoFecha(), // "14/12/2026" o "14/12/2026 al 15/12/2026"
            'fecha_hasta_ar' => optional($planificacion->fecha_hasta)->format('d/m/Y'),
            'hora' => $planificacion->hora ? substr($planificacion->hora, 0, 5) : null,
            'hora_hasta' => $planificacion->hora_hasta ? substr($planificacion->hora_hasta, 0, 5) : null,
            'todo_el_dia' => $planificacion->esTodoElDia(),
            'horario_ar' => $planificacion->textoHorario(),
            'trabajos' => $planificacion->trabajos->map(fn ($t) => ['id' => $t->id, 'nombre' => $t->nombre])->values(),
            'direccion' => $planificacion->direccion,
            'notas' => $planificacion->notas,
            'tecnico' => $planificacion->tecnico ? [
                'nombre' => $planificacion->tecnico->nombre,
                'telefono' => $planificacion->tecnico->telefono,
                'especialidad' => $planificacion->tecnico->especialidad,
            ] : null,
            'transportista' => $planificacion->transportista ? ['nombre' => $planificacion->transportista->nombre] : null,
            'responsable' => $planificacion->responsable ? ['nombre' => $planificacion->responsable->nombre] : null,
            'creado_por' => $planificacion->creadoPor ? $planificacion->creadoPor->name : null,
            'creado_en' => $planificacion->created_at?->local()->format('d/m/Y H:i'), // UTC en base → hora argentina en pantalla
            'ventas' => $planificacion->ventas->map(fn (Venta $v) => [
                'id' => $v->id,
                'cliente' => optional($v->cliente)->nombre ?: 'Sin cliente',
                'comprobante' => $v->nro_comprobante,
                'total' => (float) $v->total,
                'fecha_ar' => optional($v->fecha_emision)->format('d/m/Y'),
                'url' => route('ventas.show', $v),
                'whatsapp' => $telefonos->enlaceChat($v->cliente),
            ])->values(),
        ]);
    }

    public function show(Planificacion $planificacion): JsonResponse
    {
        $planificacion->load(['ventas.cliente:id,nombre,domicilio', 'tecnico:id,nombre,activo', 'transportista:id,nombre', 'trabajos:id,nombre']);

        return response()->json([
            'id' => $planificacion->id,
            'tipo' => $planificacion->tipo,
            'fecha' => optional($planificacion->fecha)->format('Y-m-d'),
            // La columna `hora` es TIME de MySQL; Eloquent la devuelve cruda como "HH:MM:SS".
            // Se recorta a "HH:MM" porque el frontend la carga en un <input type="time"> sin
            // `step` (spec 108), que sólo acepta minutos y rechaza el valor con segundos
            // (queda el campo en rojo con "no corresponde al formato H:i" al editar).
            'hora' => $planificacion->hora ? substr($planificacion->hora, 0, 5) : null,
            'fecha_hasta' => optional($planificacion->fecha_hasta)->format('Y-m-d'),
            'hora_hasta' => $planificacion->hora_hasta ? substr($planificacion->hora_hasta, 0, 5) : null,
            'todo_el_dia' => $planificacion->esTodoElDia(),
            'trabajos' => $planificacion->trabajos->map(fn ($t) => ['id' => $t->id, 'nombre' => $t->nombre])->values(),
            'estado' => $planificacion->estado,
            'direccion' => $planificacion->direccion,
            'notas' => $planificacion->notas,
            'tecnico_id' => $planificacion->tecnico_id,
            'transportista_id' => $planificacion->transportista_id,
            'responsable_id' => $planificacion->responsable_id,
            // El asignado actual viaja aparte porque el catálogo del select sólo trae técnicos
            // activos (FR-019): sin esto, editar una planificación de un técnico dado de baja lo
            // mostraba vacío y al guardar se borraba.
            'tecnico' => $planificacion->tecnico ? [
                'id' => $planificacion->tecnico->id,
                'nombre' => $planificacion->tecnico->nombre,
                'activo' => (bool) $planificacion->tecnico->activo,
            ] : null,
            'transportista' => $planificacion->transportista ? [
                'id' => $planificacion->transportista->id,
                'nombre' => $planificacion->transportista->nombre,
            ] : null,
            'ventas' => $planificacion->ventas->map(fn (Venta $v) => [
                'id' => $v->id,
                'texto' => '#'.$v->id.' — '.(optional($v->cliente)->nombre ?: 'Sin cliente'),
                'cliente_domicilio' => optional($v->cliente)->domicilio,
            ]),
        ]);
    }

    public function update(UpdatePlanificacionRequest $request, Planificacion $planificacion): JsonResponse
    {
        $datos = CrearPlanificacion::normalizar($request->validated());

        DB::transaction(function () use ($datos, $planificacion) {
            $transportistaId = $datos['transportista_id'] ?? null;

            if (empty($transportistaId) && ! empty($datos['transportista_nombre'])) {
                $transportistaId = Transportista::create(['nombre' => $datos['transportista_nombre']])->id;
            }

            $planificacion->update([
                'tipo' => $datos['tipo'],
                'fecha' => $datos['fecha'],
                'fecha_hasta' => $datos['fecha_hasta'],
                'hora' => $datos['hora'],
                'hora_hasta' => $datos['hora_hasta'],
                'estado' => $datos['estado'] ?? $planificacion->estado,
                'direccion' => $datos['direccion'] ?? null,
                'notas' => $datos['notas'] ?? null,
                'tecnico_id' => $datos['tecnico_id'] ?? null,
                'transportista_id' => $transportistaId,
                'responsable_id' => $datos['responsable_id'] ?? null,
            ]);

            $planificacion->ventas()->sync($datos['venta_ids'] ?? []);
            CrearPlanificacion::sincronizarTrabajos($planificacion, $datos);
        });

        return response()->json([
            'ok' => true,
            'mensaje' => 'Planificación actualizada.',
            'planificacion' => $planificacion->fresh(['tecnico', 'transportista', 'responsable', 'ventas', 'trabajos']),
        ]);
    }

    public function estado(Request $request, Planificacion $planificacion): JsonResponse
    {
        $datos = $request->validate([
            'estado' => 'required|in:pendiente,realizada,cancelada',
        ]);

        // 10/12/2026 (pedido del usuario): cancelar una planificación es ELIMINARLA — no queda en el
        // Calendario como "cancelada". Se hace acá (y no con DELETE) para que cancelar siga
        // necesitando sólo `planificaciones.editar`, como antes.
        if ($datos['estado'] === 'cancelada') {
            $planificacion->delete();

            return response()->json([
                'ok' => true,
                'mensaje' => 'Planificación cancelada: se quitó del calendario.',
                'eliminada' => true,
            ]);
        }

        $planificacion->update(['estado' => $datos['estado']]);

        $mensaje = $datos['estado'] === 'realizada'
            ? 'Quedó marcada como "'.Planificacion::etiquetaEstado($planificacion->tipo, 'realizada').'".'
            : 'Planificación vuelta a pendiente.';

        return response()->json([
            'ok' => true,
            'mensaje' => $mensaje,
            'planificacion' => $planificacion->fresh(),
        ]);
    }

    public function destroy(Planificacion $planificacion): JsonResponse
    {
        $planificacion->delete();

        return response()->json(['ok' => true, 'mensaje' => 'Planificación eliminada.']);
    }
}
