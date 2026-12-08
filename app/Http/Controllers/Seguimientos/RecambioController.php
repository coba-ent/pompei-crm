<?php

namespace App\Http\Controllers\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Seguimientos\ProductoRecambio;
use App\Models\Seguimientos\RecambioCliente;
use App\Models\Seguimientos\Seguimiento;
use App\Services\Seguimientos\PresentadorSeguimiento;
use App\Services\Seguimientos\ProgramadorSeguimientos;
use App\Services\Seguimientos\ReconciliadorRecambio;
use App\Services\Whatsapp\NormalizadorTelefono;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

/** Spec 118 — US3: productos con recambio y su lista de clientes (sólo Admin). */
class RecambioController extends Controller
{
    public function __construct(
        private readonly ReconciliadorRecambio $reconciliador,
        private readonly ProgramadorSeguimientos $programador,
    ) {}

    public function productos(): JsonResponse
    {
        $productos = ProductoRecambio::query()->with('producto:id,codigo,nombre')->orderByDesc('activo')->orderBy('id')->get();

        return response()->json(['productos' => $productos->map(fn (ProductoRecambio $p) => [
            'id' => $p->id,
            'producto' => ['id' => $p->producto_id, 'codigo' => $p->producto?->codigo, 'nombre' => $p->producto?->nombre],
            'nombre_mensaje' => $p->nombre_mensaje,
            'intervalo_meses' => $p->intervalo_meses,
            'activo' => $p->activo,
            'integrantes' => $p->integrantes()->where('excluido', false)->count(),
            'excluidos' => $p->integrantes()->where('excluido', true)->count(),
            'vencidos_pendientes' => $p->integrantes()->where('vencido_pendiente', true)->where('excluido', false)->count(),
            'programados' => Seguimiento::query()->where('producto_recambio_id', $p->id)->where('estado', EstadoSeguimiento::Programado->value)->count(),
            'historicas_incluidas_en' => PresentadorSeguimiento::fecha($p->historicas_incluidas_en),
        ])->values()]);
    }

    public function guardar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'producto_id' => ['required', 'integer', 'exists:productos,id', Rule::unique('productos_recambio', 'producto_id')],
            'intervalo_meses' => ['required', 'integer', 'between:1,36'],
            'nombre_mensaje' => ['nullable', 'string', 'max:80'],
            'incluir_anteriores' => ['nullable', 'boolean'],
        ], ['producto_id.unique' => 'Ese producto ya tiene recambio.'], [
            'producto_id' => 'producto', 'intervalo_meses' => 'intervalo', 'nombre_mensaje' => 'nombre en el mensaje',
        ]);

        $producto = ProductoRecambio::create([
            'producto_id' => $datos['producto_id'],
            'intervalo_meses' => $datos['intervalo_meses'],
            'nombre_mensaje' => $datos['nombre_mensaje'] ?? null,
            'activo' => true,
            'desde' => now(),
            'creado_por_id' => $request->user()->id,
        ]);

        $resumen = $this->reconciliador->reconciliarProducto($producto, $request->boolean('incluir_anteriores'));

        return response()->json([
            'ok' => true,
            'mensaje' => $request->boolean('incluir_anteriores')
                ? "Producto con recambio. Compras anteriores: {$resumen['programados']} recordatorio(s) programado(s) y {$resumen['vencidos']} vencido(s) para revisar."
                : 'Producto con recambio. Las ventas nuevas van a programar el recordatorio.',
        ] + $resumen);
    }

    public function actualizar(Request $request, ProductoRecambio $productoRecambio): JsonResponse
    {
        $datos = $request->validate([
            'intervalo_meses' => ['required', 'integer', 'between:1,36'],
            'nombre_mensaje' => ['nullable', 'string', 'max:80'],
            'activo' => ['required', 'boolean'],
        ], [], ['intervalo_meses' => 'intervalo', 'nombre_mensaje' => 'nombre en el mensaje']);

        $cambiaIntervalo = (int) $datos['intervalo_meses'] !== $productoRecambio->intervalo_meses;
        $activo = (bool) $datos['activo'];
        $reactiva = $activo && ! $productoRecambio->activo;

        $productoRecambio->fill([
            'intervalo_meses' => $datos['intervalo_meses'],
            'nombre_mensaje' => $datos['nombre_mensaje'] ?? null,
            'activo' => $activo,
        ]);
        if ($reactiva) {
            $productoRecambio->desde = now();
        }
        $productoRecambio->save();

        if (! $activo) {
            $this->programador->cancelarTodos(
                Seguimiento::query()->where('producto_recambio_id', $productoRecambio->id),
                MotivoSeguimiento::ProductoSinRecambio,
                $request->user()->id,
            );
        } elseif ($cambiaIntervalo) {
            $this->reconciliador->recalcularIntervalo($productoRecambio);
        }

        return response()->json(['ok' => true, 'mensaje' => $activo ? 'Recambio actualizado.' : 'El producto ya no tiene recambio: se cancelaron sus recordatorios programados.']);
    }

    public function clientesData(Request $request, ProductoRecambio $productoRecambio): JsonResponse
    {
        $query = RecambioCliente::query()->where('producto_recambio_id', $productoRecambio->id)->with(['cliente', 'ultimaVenta']);

        match ($request->input('filtro')) {
            'excluidos' => $query->where('excluido', true),
            'vencidos' => $query->where('excluido', false)->where('vencido_pendiente', true),
            default => $query->where('excluido', false),
        };

        $programados = Seguimiento::query()->where('producto_recambio_id', $productoRecambio->id)
            ->where('estado', EstadoSeguimiento::Programado->value)->get()->keyBy('cliente_id');

        return DataTables::eloquent($query)
            ->addColumn('cliente_nombre', fn (RecambioCliente $i) => $i->cliente?->nombre)
            ->addColumn('ultima_compra', fn (RecambioCliente $i) => $i->ultima_compra_en?->format('d/m/Y'))
            ->addColumn('ultima_venta_url', fn (RecambioCliente $i) => $i->ultima_venta_id ? route('ventas.show', $i->ultima_venta_id) : null)
            ->addColumn('proximo', fn (RecambioCliente $i) => PresentadorSeguimiento::fecha($programados->get($i->cliente_id)?->programado_para))
            ->addColumn('origen_etiqueta', fn (RecambioCliente $i) => $i->origen === RecambioCliente::ORIGEN_MANUAL ? 'Manual' : 'Compra')
            ->filterColumn('cliente_nombre', fn ($q, $palabra) => $q->whereHas('cliente', fn ($c) => $c->where('nombre', 'like', '%'.$palabra.'%')))
            ->toJson();
    }

    public function agregar(Request $request, ProductoRecambio $productoRecambio): JsonResponse
    {
        $datos = $request->validate([
            'cliente_id' => ['required', 'integer', 'exists:clientes,id'],
            'proxima_fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'telefono' => ['nullable', 'string', 'max:30'],
        ], [], ['cliente_id' => 'cliente', 'proxima_fecha' => 'fecha del recordatorio', 'telefono' => 'teléfono']);

        $telefono = null;
        if (filled($datos['telefono'] ?? null)) {
            $telefono = app(NormalizadorTelefono::class)->paraEnvio($datos['telefono']);
            if (! $telefono) {
                return response()->json(['ok' => false, 'message' => NormalizadorTelefono::AYUDA_ENVIO, 'errors' => ['telefono' => [NormalizadorTelefono::AYUDA_ENVIO]]], 422);
            }
        }

        $cliente = Cliente::findOrFail($datos['cliente_id']);
        if ($cliente->no_enviar_seguimientos) {
            return response()->json(['ok' => false, 'mensaje' => 'El cliente está marcado "No enviar seguimientos".'], 422);
        }

        $integrante = RecambioCliente::query()->firstOrNew(['producto_recambio_id' => $productoRecambio->id, 'cliente_id' => $cliente->id]);
        if (! $integrante->exists) {
            $integrante->origen = RecambioCliente::ORIGEN_MANUAL;
        }
        $integrante->forceFill([
            'proxima_fecha' => $datos['proxima_fecha'],
            'telefono' => $telefono ?? $integrante->telefono,
            'excluido' => false,
            'excluido_en' => null,
            'vencido_pendiente' => false,
        ])->save();

        $this->reconciliador->programarIntegrante($productoRecambio, $integrante, Carbon::parse($datos['proxima_fecha']), OrigenSeguimiento::Manual, $request->user()->id);

        return response()->json(['ok' => true, 'mensaje' => 'Cliente agregado: recordatorio el '.Carbon::parse($datos['proxima_fecha'])->format('d/m/Y').'.']);
    }

    public function aceptarVencidos(Request $request, ProductoRecambio $productoRecambio): JsonResponse
    {
        $datos = $request->validate([
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'todos' => ['nullable', 'boolean'],
            'proxima_fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], [], ['proxima_fecha' => 'fecha del recordatorio']);

        $query = RecambioCliente::query()->where('producto_recambio_id', $productoRecambio->id)
            ->where('vencido_pendiente', true)->where('excluido', false);
        if (! $request->boolean('todos')) {
            $query->whereIn('id', $datos['ids'] ?? [0]);
        }

        $n = $this->reconciliador->aceptarVencidos($productoRecambio, $query->get(), Carbon::parse($datos['proxima_fecha']), $request->user()->id);

        return response()->json(['ok' => true, 'mensaje' => "{$n} recordatorio(s) programado(s) para el ".Carbon::parse($datos['proxima_fecha'])->format('d/m/Y').'.']);
    }

    public function quitar(Request $request, ProductoRecambio $productoRecambio, RecambioCliente $integrante): JsonResponse
    {
        abort_unless($integrante->producto_recambio_id === $productoRecambio->id, 404);

        $integrante->forceFill(['excluido' => true, 'excluido_en' => now(), 'vencido_pendiente' => false])->save();
        $this->programador->cancelarTodos(
            Seguimiento::query()->where('clave_programado', Seguimiento::claveRecambio($productoRecambio->id, $integrante->cliente_id)),
            MotivoSeguimiento::ClienteExcluido,
            $request->user()->id,
        );

        return response()->json(['ok' => true, 'mensaje' => 'Cliente quitado de la lista: no recibe más recordatorios de este producto.']);
    }

    public function restaurar(ProductoRecambio $productoRecambio, RecambioCliente $integrante): JsonResponse
    {
        abort_unless($integrante->producto_recambio_id === $productoRecambio->id, 404);

        // Vuelve a la lista sin fecha: la próxima compra la fija, o el admin lo agrega con fecha.
        $integrante->forceFill(['excluido' => false, 'excluido_en' => null, 'ultima_venta_id' => null])->save();

        return response()->json(['ok' => true, 'mensaje' => 'Cliente de nuevo en la lista. La próxima compra programa el recordatorio (o agregalo con una fecha).']);
    }
}
