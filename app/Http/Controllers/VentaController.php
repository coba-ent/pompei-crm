<?php

namespace App\Http\Controllers;

use App\Services\MercadoLibre\Bot\GestionesMercadoLibre;
use App\Services\Planificaciones\CrearPlanificacion;
use App\Enums\MercadoLibre\EstadoConversion;
use App\Enums\MercadoLibre\MotivoRequiereAtencion;
use App\Http\Requests\StoreCobroRequest;
use App\Http\Requests\StoreVentaRequest;
use App\Http\Requests\UpdateCobroRequest;
use App\Http\Requests\UpdateVentaRequest;
use App\Http\Requests\Venta\EnvioMasivoArcaRequest;
use App\Http\Requests\Venta\EnvioMasivoArcaTandaRequest;
use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\Categoria;
use App\Models\CertificadoFiscal;
use App\Models\Cobro;
use App\Models\CondicionIva;
use App\Models\ConfiguracionVentas;
use App\Models\CuentaTesoreria;
use App\Models\DatosEmpresa;
use App\Models\Deposito;
use App\Models\Etiqueta;
use App\Models\ListaPrecio;
use App\Models\MovimientoTesoreria;
use App\Models\Presupuesto;
use App\Models\Proveedor;
use App\Models\Provincia;
use App\Models\TipoProducto;
use App\Models\User;
use App\Models\Vendedor;
use App\Models\Venta;
use App\Models\VentaItem;
use App\Services\Arca\EnvioArcaVenta;
use App\Services\Arca\EnvioMasivoVentas;
use App\Services\Arca\Excepciones\ArcaNoDisponibleException;
use App\Services\Arca\Excepciones\ArcaRechazoException;
use App\Services\Arca\Excepciones\CertificadoNoConfiguradoException;
use App\Services\Arca\ResultadoEnvio;
use App\Services\Ingresos\CalculoComprobante;
use App\Services\Ingresos\Cobranzas;
use App\Services\Ingresos\SqlCredito;
use App\Services\Ingresos\StockDeVenta;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Facades\DataTables;

/** Ventas (US2): listado, formulario de página completa, detalle con cobranza. */
class VentaController extends Controller
{
    public function __construct(
        private readonly CalculoComprobante $calculo,
        private readonly Cobranzas $cobranzas,
        private readonly StockDeVenta $stockDeVenta,
        private readonly EnvioArcaVenta $envioArcaVenta,
        private readonly EnvioMasivoVentas $envioMasivoVentas,
    ) {}

    public function index(Request $request)
    {
        $CurrentPage = 'ventas';

        return view('ventas.index', [
            'CurrentPage' => $CurrentPage,
            'kpis' => $this->kpis($request),
            'categoriasVenta' => Categoria::venta()->activas()->orderBy('nombre')->get(['id', 'nombre']),
            'vendedores' => Vendedor::activos()->orderBy('nombre')->get(['id', 'nombre']),
            'etiquetas' => Etiqueta::orderBy('nombre')->get(['id', 'nombre']),
            // paraCobrar(): en una cobranza sólo tienen sentido las cuentas donde entra plata.
            // orderBy('nombre') y NO ordenadas() (spec 111): ese scope ordena por la columna
            // `orden`, que es el orden manual de las **cards de Tesorería** —configurado por el
            // cliente para tener arriba lo que más mira— y en un modal de 23 botones volvía
            // imposible encontrar una caja. Las cards conservan su orden.
            'cuentasTesoreria' => CuentaTesoreria::visibles()->paraCobrar()->orderBy('nombre')->get(['id', 'nombre']),
            'depositos' => Deposito::activos()->orderBy('nombre')->get(['id', 'nombre']),
            'usuarios' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Barra de 5 KPIs del listado, espejo de Compras (documentacion_principal_crm.md §4.1):
     * Cantidad, Cobrado, A Cobrar, Vencido, Total.
     *
     * Se calcula con **una sola consulta agregada**. La versión anterior hacía `Venta::all()` y
     * recorría la colección llamando `aCobrar()` por fila, que a su vez dispara 3 consultas
     * (cobros + NC + ND). Con las 138 ventas de prueba ni se notaba; con el histórico de Contagram
     * cargado son ~24.000 modelos hidratados y ~70.000 consultas **en cada carga de la pantalla**,
     * que la dejaba en más de un minuto (medido el 10/08/2026 al importar).
     *
     * Los subselects mantienen la definición exacta de los métodos del modelo:
     * `A Cobrar = Total + Σ ND − Σ NC − Cobrado`, y "vencido" es el A Cobrar > 0 de las ventas con
     * `fecha_vto_cobro` pasada. Si cambia esa fórmula en Venta, hay que reflejarla acá.
     *
     * ## Los cuatro importes cierran entre sí: `Cobrado + A Cobrar + Vencido = Total`
     *
     * Es la misma ecuación que muestra Contagram arriba de su listado, y se adoptó para que las
     * dos pantallas se lean igual (16/08/2026). Implica dos cosas que antes no valían:
     *
     * - **Total es el neto**, `Σ (total + ND − NC)`, no `Σ total`. Sobre el histórico entero la
     *   diferencia eran ~56 millones de notas de crédito que la pantalla no descontaba: el KPI
     *   decía "Total Ventas" pero mostraba el facturado bruto.
     * - **A Cobrar y Vencido son excluyentes.** Antes "A Cobrar" era todo lo pendiente y "Vencido"
     *   un subconjunto suyo, así que sumarlos contaba dos veces lo vencido. Ahora "A Cobrar" es lo
     *   pendiente **que todavía no venció**, y puede dar negativo cuando hay cobros adelantados
     *   —igual que en Contagram—.
     */
    /**
     * A Cobrar real de la Venta en SQL: total + ND − NC − cobrado, la misma fórmula que
     * `Venta::aCobrar()`. Vive acá para que los filtros del listado no vuelvan a divergir
     * entre sí (los KPIs arman la suya con JOINs por una cuestión de performance, ver kpis()).
     */
    private function sqlACobrar(): string
    {
        return "(ventas.total
            + COALESCE((SELECT SUM(monto) FROM notas_credito_debito WHERE venta_id = ventas.id AND tipo = 'debito' AND deleted_at IS NULL), 0)
            - COALESCE((SELECT SUM(monto) FROM notas_credito_debito WHERE venta_id = ventas.id AND tipo = 'credito' AND deleted_at IS NULL), 0)
            - COALESCE((SELECT SUM(monto) FROM cobros WHERE venta_id = ventas.id AND deleted_at IS NULL), 0)
            ".SqlCredito::terminos('ventas').'
        )';
    }

    private function kpis(Request $request): array
    {
        // JOIN contra subconsultas ya agrupadas, no subselects correlacionados: éstos se evalúan
        // una vez por fila (1,5s con 23.659 ventas), mientras que así cada tabla se recorre una
        // sola vez y el motor une por clave.
        $cobrado = 'COALESCE(c.monto, 0)';
        $nc = 'COALESCE(n.credito, 0)';
        $nd = 'COALESCE(n.debito, 0)';
        // Los dos términos de crédito (spec 072) van como subselect y no como otro JOIN: la
        // aplicación de saldo a favor es de unidades por semana, así que la subconsulta apenas
        // toca filas, mientras que un tercer leftJoinSub sobre una tabla polimórfica obligaría a
        // agrupar por tipo y complicaría el JOIN a cambio de nada.
        $credito = SqlCredito::terminos('ventas');
        $aCobrar = "(ventas.total + {$nd} - {$nc} - {$cobrado} {$credito})";
        // El neto NO lleva los términos de crédito: aplicar saldo a favor no cambia lo facturado.
        $neto = "(ventas.total + {$nd} - {$nc})";
        // "Hoy" va como parámetro y no como `CURDATE()`: esa función no existe fuera de MySQL y
        // dejaba el endpoint reventando en los tests (que corren sobre SQLite). De paso el corte
        // pasa a ser el día del negocio y no el del servidor, que es UTC.
        $hoy = now()->setTimezone(config('app.display_timezone'))->toDateString();
        $estaVencido = "ventas.fecha_vto_cobro IS NOT NULL AND ventas.fecha_vto_cobro < ? AND {$aCobrar} > 0.005";

        $r = $this->aplicarFiltros(Venta::query(), $request)
            ->leftJoinSub(
                DB::table('cobros')->selectRaw('venta_id, SUM(monto) AS monto')
                    ->whereNull('deleted_at')->groupBy('venta_id'),
                'c', 'c.venta_id', '=', 'ventas.id'
            )
            ->leftJoinSub(
                DB::table('notas_credito_debito')->selectRaw("
                        venta_id,
                        SUM(CASE WHEN tipo = 'credito' THEN monto ELSE 0 END) AS credito,
                        SUM(CASE WHEN tipo = 'debito'  THEN monto ELSE 0 END) AS debito
                    ")->whereNull('deleted_at')->whereNotNull('venta_id')->groupBy('venta_id'),
                'n', 'n.venta_id', '=', 'ventas.id'
            )
            ->selectRaw("
                COUNT(*) AS cantidad,
                COALESCE(SUM({$neto}), 0) AS total,
                COALESCE(SUM({$cobrado}), 0) AS cobrado,
                COALESCE(SUM(CASE WHEN {$estaVencido} THEN 0 ELSE {$aCobrar} END), 0) AS a_cobrar,
                COALESCE(SUM(CASE WHEN {$estaVencido} THEN {$aCobrar} ELSE 0 END), 0) AS vencido
            ", [$hoy, $hoy])
            ->first();

        return [
            'cantidad' => (int) $r->cantidad,
            'cobrado' => round((float) $r->cobrado, 2),
            'a_cobrar' => round((float) $r->a_cobrar, 2),
            'vencido' => round((float) $r->vencido, 2),
            'total' => round((float) $r->total, 2),
        ];
    }

    /**
     * Panel de Filtros de Ventas (informe §3.5 `[90]` + captura real 06/08/2026 con 20 campos).
     * Transportista no tiene tabla/columna propia en el CRM — se omite (brecha documentada en
     * documentacion_principal_crm.md §5).
     */
    private function queryFiltrada(Request $request): Builder
    {
        $query = Venta::query()->with(['cliente:id,nombre', 'categoria:id,nombre', 'presupuesto:id', 'listaPrecio:id,nombre', 'vendedor:id,nombre', 'etiquetas:id,nombre', 'cobros.cuentaTesoreria:id,nombre', 'comprobanteFiscal:id,comprobantable_type,comprobantable_id,estado', 'items.producto:id,nombre', 'mlOrden:id,venta_id,estado_conversion,motivo,motivo_detalle']);

        return $this->aplicarFiltros($query, $request);
    }

    /** Filtros del listado, aplicados tanto sobre el listado (data()) como sobre los KPIs (kpis()). */
    private function aplicarFiltros(Builder $query, Request $request): Builder
    {
        if ($request->filled('id')) {
            // Busca por el id del CRM **y** por el número que la venta tenía en Contagram: los
            // comprobantes en papel y los reclamos de clientes traen el número viejo, que es el
            // único dato con el que se puede encontrar una venta de 2021 años después.
            // `legacy_id` es `{año}-{familia}-{Id}`, así que se ancla al final para que "2140"
            // encuentre `2021-FC-2140` y no cualquier cosa que contenga esos dígitos.
            $id = trim((string) $request->input('id'));
            $query->where(fn (Builder $q) => $q
                ->where('id', (int) $id)
                ->orWhere('legacy_id', 'like', '%-'.$id)
            );
        }
        if ($request->filled('cliente_id')) {
            $query->whereIn('cliente_id', (array) $request->input('cliente_id'));
        }
        if ($request->filled('buscar')) {
            $kw = $request->input('buscar');
            $query->where('nro_comprobante', 'like', "%{$kw}%");
        }
        if ($request->filled('creada_desde')) {
            // FR-035a (spec 017): "Creada Desde" agrega Tiendanube como cuarto valor,
            // junto a MercadoLibre / Presupuesto / Venta directa — sin filtro separado.
            match ($request->input('creada_desde')) {
                'mercadolibre' => $query->where('origen', 'mercadolibre'),
                'tiendanube' => $query->where('origen', 'tiendanube'),
                'presupuesto' => $query->whereNotNull('presupuesto_id'),
                default => $query->whereNull('presupuesto_id')->whereNotIn('origen', ['mercadolibre', 'tiendanube']),
            };
        }
        if ($request->filled('estado_cobro')) {
            // Multi-select (spec de filtros múltiples): cada estado elegido se agrupa con OR
            // dentro de un único where anidado, para no pisar el resto de los filtros con AND.
            $estados = (array) $request->input('estado_cobro');
            $query->where(function (Builder $q) use ($estados) {
                foreach ($estados as $estado) {
                    $q->orWhere(function (Builder $qq) use ($estado) {
                        // Los cuatro casos miden contra el mismo A Cobrar real que Venta::estadoCobro(),
                        // para que filtrar por un estado devuelva exactamente las filas que el listado
                        // muestra con ese badge. Antes sólo "vencido" restaba las NC y los otros tres
                        // comparaban cobros contra ventas.total pelado: una venta saldada con NC salía
                        // en "Sin Cobrar" y no aparecía en "Cobrada".
                        $aCobrar = $this->sqlACobrar();

                        match ($estado) {
                            'sin_cobrar' => $qq->whereDoesntHave('cobros')->whereRaw("{$aCobrar} > 0.005"),
                            'cobrada' => $qq->whereRaw("{$aCobrar} <= 0.005"),
                            'parcial' => $qq->whereHas('cobros')->whereRaw("{$aCobrar} > 0.005"),
                            // Mismo criterio que la card KPI "Vencido": vto. pasado y todavía queda saldo.
                            'vencido' => $qq->whereNotNull('fecha_vto_cobro')->whereDate('fecha_vto_cobro', '<', now())->whereRaw("{$aCobrar} > 0.005"),
                            default => $qq->whereRaw('1 = 0'),
                        };
                    });
                }
            });
        }
        if ($request->filled('categoria_id')) {
            $query->whereIn('categoria_id', (array) $request->input('categoria_id'));
        }
        if ($request->filled('estado_factura')) {
            $estados = (array) $request->input('estado_factura');
            $query->where(function (Builder $q) use ($estados) {
                foreach ($estados as $estado) {
                    // Sobre el historial completo, no sobre el vigente: una Venta rechazada y luego
                    // aprobada aparece bajo ambos filtros, que es el comportamiento previo.
                    $q->orWhere(fn (Builder $qq) => $estado === 'sin_emitir'
                        ? $qq->whereDoesntHave('comprobantesFiscales')
                        : $qq->whereHas('comprobantesFiscales', fn (Builder $qqq) => $qqq->where('estado', $estado)));
                }
            });
        }
        if ($request->filled('factura_buscar')) {
            $kw = $request->input('factura_buscar');
            $query->where(function (Builder $q) use ($kw) {
                $q->where('tipo_comprobante', 'like', "%{$kw}%")
                    ->orWhereHas('comprobantesFiscales', fn (Builder $qq) => $qq->where('numero', 'like', "%{$kw}%"));
            });
        }
        if ($request->filled('etiqueta_id')) {
            $query->whereHas('etiquetas', fn (Builder $q) => $q->whereIn('etiquetas.id', (array) $request->input('etiqueta_id')));
        }
        if ($request->filled('vendedor_id')) {
            $query->whereIn('vendedor_id', (array) $request->input('vendedor_id'));
        }
        if ($request->filled('remitos')) {
            $request->input('remitos') === '1' ? $query->whereHas('remitos') : $query->whereDoesntHave('remitos');
        }
        if ($request->filled('remito_buscar')) {
            $query->whereHas('remitos', fn (Builder $q) => $q->where('nro_remito', 'like', '%'.$request->input('remito_buscar').'%'));
        }
        if ($request->filled('deposito_id')) {
            $query->whereHas('movimientosStock', fn (Builder $q) => $q->whereIn('deposito_id', (array) $request->input('deposito_id')));
        }
        if ($request->filled('medio_cobro_id')) {
            $query->whereHas('cobros', fn (Builder $q) => $q->whereIn('cuenta_tesoreria_id', (array) $request->input('medio_cobro_id')));
        }
        if ($request->filled('usuario_id')) {
            $query->whereIn('creado_por_id', (array) $request->input('usuario_id'));
        }
        if ($request->filled('nota_cliente')) {
            $query->where('nota_cliente', 'like', '%'.$request->input('nota_cliente').'%');
        }
        if ($request->filled('nota_interna')) {
            $query->where('nota_interna', 'like', '%'.$request->input('nota_interna').'%');
        }
        if ($request->filled('emision_desde')) {
            $query->whereDate('fecha_emision', '>=', $request->input('emision_desde'));
        }
        if ($request->filled('emision_hasta')) {
            $query->whereDate('fecha_emision', '<=', $request->input('emision_hasta'));
        }
        if ($request->filled('vencimiento_desde')) {
            $query->whereDate('fecha_vto_cobro', '>=', $request->input('vencimiento_desde'));
        }
        if ($request->filled('vencimiento_hasta')) {
            $query->whereDate('fecha_vto_cobro', '<=', $request->input('vencimiento_hasta'));
        }
        if ($request->filled('servicio_desde')) {
            $query->whereDate('servicio_desde', '>=', $request->input('servicio_desde'));
        }
        if ($request->filled('servicio_hasta')) {
            $query->whereDate('servicio_hasta', '<=', $request->input('servicio_hasta'));
        }

        return $query;
    }

    /** KPIs recalculados contra los mismos filtros del listado (AJAX, panel de Filtros). */
    public function kpisData(Request $request): JsonResponse
    {
        return response()->json($this->kpis($request));
    }

    public function data(Request $request): JsonResponse
    {
        return $this->tablaListado($request)->toJson();
    }

    /**
     * La DataTable del listado, compartida por `data()` y por `idsDelFiltro()` (spec 109). Que sea
     * la MISMA instancia de configuración es lo que garantiza que "Seleccionar las N ventas" tome
     * exactamente las N que la tabla dice tener — incluido el buscador global de DataTables, que
     * `queryFiltrada()` sola no aplica.
     */
    private function tablaListado(Request $request): EloquentDataTable
    {
        $query = $this->queryFiltrada($request);
        $gestiones = null; // spec 126: gestiones de mensajería abiertas, leídas una sola vez por pedido

        return DataTables::eloquent($query)
            ->addColumn('acciones', fn (Venta $v) => view('ventas._row_actions', ['venta' => $v])->render())
            ->addColumn('estado_cobro', fn (Venta $v) => $v->estadoCobro())
            // Id numérico limpio para el checkbox de selección (spec 109): `id` se edita abajo y
            // puede traer el badge HTML de aviso de ML, que roto dentro de un atributo mostraba
            // `" aria-label="Seleccionar venta …">` como texto en la fila (10/12/2026).
            ->addColumn('id_num', fn (Venta $v) => $v->id)
            ->addColumn('creada_desde', fn (Venta $v) => match (true) {
                $v->origen === 'mercadolibre' => 'MercadoLibre',
                $v->origen === 'tiendanube' => 'Tiendanube',
                (bool) $v->presupuesto_id => 'Presupuesto '.$v->presupuesto_id,
                default => 'Venta',
            })
            ->addColumn('cliente', fn (Venta $v) => optional($v->cliente)->nombre)
            ->editColumn('id', function (Venta $v) use (&$gestiones) {
                $gestiones ??= app(GestionesMercadoLibre::class)->abiertasPorVenta();
                $html = (string) $v->id;

                // spec 063 (T015, FR-008): indicador de aviso pendiente (cancelación/reembolso
                // parcial/mediación posterior a la conversión) en el listado de Ventas.
                if ($v->mlOrden
                    && $v->mlOrden->estado_conversion === EstadoConversion::RequiereAtencion
                    && in_array($v->mlOrden->motivo, MotivoRequiereAtencion::motivosDeCancelacionPosterior(), true)) {
                    // Sólo el ícono: la etiqueta completa ("La orden fue cancelada en Mercado Libre
                    // después de facturarse") ensanchaba la columna del id. El texto pasa al tooltip.
                    //
                    // `motivo_detalle` ya arranca con la etiqueta y le agrega el estado informado por
                    // ML y la fecha de detección, así que se prefiere ese texto tal cual: anteponerle
                    // la etiqueta otra vez la duplicaría.
                    $detalle = trim((string) $v->mlOrden->motivo_detalle);
                    $titulo = $detalle !== '' ? $detalle : $v->mlOrden->motivo->etiqueta();

                    $html .= ' <span class="badge bg-warning text-dark" data-bs-toggle="tooltip"'
                        .' title="'.e($titulo).'" aria-label="'.e($titulo).'">'
                        .'<i class="fas fa-triangle-exclamation"></i></span>';
                }

                // Spec 126 (FR-017): algo que pidió el comprador por mensaje y falta hacer.
                foreach ($gestiones[$v->id] ?? [] as $gestion) {
                    $titulo = $gestion->etiqueta().' (mensaje de Mercado Libre)';
                    $html .= ' <span class="badge bg-info text-dark" data-bs-toggle="tooltip"'
                        .' title="'.e($titulo).'" aria-label="'.e($titulo).'">'
                        .'<i class="fas '.e($gestion->icono()).'"></i></span>';
                }

                return $html;
            })
            ->addColumn('productos', fn (Venta $v) => $v->items->map(fn (VentaItem $i) => $i->producto?->nombre ?? $i->descripcion)->filter()->implode(', '))
            ->addColumn('categoria', fn (Venta $v) => optional($v->categoria)->nombre)
            ->addColumn('cobrado', fn (Venta $v) => $v->cobrado())
            ->addColumn('a_cobrar', fn (Venta $v) => $v->aCobrar())
            ->addColumn('medio_de_cobro', fn (Venta $v) => optional($v->cobros->last()?->cuentaTesoreria)->nombre)
            ->addColumn('etiquetas', fn (Venta $v) => $v->etiquetas->pluck('nombre')->implode(', '))
            ->addColumn('lista_precio', fn (Venta $v) => optional($v->listaPrecio)->nombre)
            ->addColumn('vendedor', fn (Venta $v) => optional($v->vendedor)->nombre)
            ->editColumn('created_at', fn (Venta $v) => $v->created_at?->local()->format('d/m/Y H:i'))
            ->editColumn('fecha_emision', fn (Venta $v) => optional($v->fecha_emision)->format('d/m/Y'))
            ->editColumn('fecha_validez', fn (Venta $v) => optional($v->fecha_validez)->format('d/m/Y'))
            ->editColumn('subtotal_sin_descuento', fn (Venta $v) => (float) $v->subtotal_sin_descuento)
            ->editColumn('descuento', fn (Venta $v) => (float) $v->descuento)
            ->editColumn('subtotal_con_descuento', fn (Venta $v) => (float) $v->subtotal_con_descuento)
            ->editColumn('total', fn (Venta $v) => (float) $v->total)
            ->rawColumns(['acciones', 'id']);
    }

    /**
     * Spec 109: ids de TODAS las Ventas que matchean el filtro y la búsqueda actuales del listado
     * (para "Seleccionar las N ventas"). Recibe los mismos parámetros que manda la DataTable y los
     * corre por el mismo pipeline, sin paginar. La selección resultante es una lista explícita de
     * ids: lo que después se confirma y se envía no se vuelve a resolver contra un filtro.
     */
    public function idsDelFiltro(Request $request): JsonResponse
    {
        $request->merge(['start' => 0, 'length' => -1]);

        $ids = $this->tablaListado($request)
            ->getFilteredQuery()
            ->reorder()
            ->pluck('ventas.id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        return response()->json(['ok' => true, 'ids' => $ids, 'total' => $ids->count()]);
    }

    public function create(Request $request)
    {
        $CurrentPage = 'ventas';
        $submitToken = (string) Str::uuid();
        $presupuesto = null;

        if ($request->filled('presupuesto')) {
            $presupuesto = Presupuesto::with(['items', 'conceptos', 'etiquetas', 'cliente'])->find($request->input('presupuesto'));
            if ($presupuesto?->convertido()) {
                $presupuesto = null;
            }
        }

        // Defaults de Configuración & Ajustes → Ventas (spec 043, FR-010/FR-012/FR-013): sólo
        // aplican en alta nueva (no edición), y sólo si el registro referenciado sigue existiendo
        // y activo en su catálogo. La conversión desde Presupuesto SÍ hereda categoría/vendedor/
        // lista de precio/depósito/tipo de comprobante del presupuesto (más abajo, fuera de este
        // bloque) — pero no sus fechas, así que 'fechaVtoCobro' se calcula igual que en un alta
        // nueva tanto acá como en conversión, para que el Vto. del Cobro no quede pisado por la
        // fecha vieja del presupuesto ni vacío.
        $defaults = null;
        $configuracionVentas = ConfiguracionVentas::first();
        if (! $presupuesto && $configuracionVentas) {
            $categoriaDefault = $configuracionVentas->categoria_id
                ? Categoria::venta()->activas()->find($configuracionVentas->categoria_id)
                : null;
            $vendedorDefault = $configuracionVentas->vendedor_id
                ? Vendedor::activos()->find($configuracionVentas->vendedor_id)
                : null;
            $listaPrecioDefault = $configuracionVentas->lista_precio_id
                ? ListaPrecio::where('activo', true)->find($configuracionVentas->lista_precio_id)
                : null;
            $depositoDefault = $configuracionVentas->deposito_id
                ? Deposito::activos()->find($configuracionVentas->deposito_id)
                : null;

            $defaults = [
                'categoriaId' => $categoriaDefault?->id,
                'vendedorId' => $vendedorDefault?->id,
                'listaPrecioId' => $listaPrecioDefault?->id,
                'depositoId' => $depositoDefault?->id,
                'tipoComprobante' => $configuracionVentas->tipo_comprobante,
                'fechaVtoCobro' => $configuracionVentas->dias_vto_cobro !== null
                    ? now()->addDays($configuracionVentas->dias_vto_cobro)->format('Y-m-d')
                    : null,
            ];
        } elseif ($presupuesto && $configuracionVentas?->dias_vto_cobro !== null) {
            $defaults = ['fechaVtoCobro' => now()->addDays($configuracionVentas->dias_vto_cobro)->format('Y-m-d')];
        }

        return view('ventas.form', [
            'CurrentPage' => $CurrentPage,
            'venta' => null,
            'presupuestoOrigen' => $presupuesto,
            'submitToken' => $submitToken,
            'defaults' => $defaults,
            'categoriasVenta' => Categoria::venta()->activas()->orderBy('nombre')->get(),
            'listasPrecio' => ListaPrecio::where('activo', true)->orderBy('nombre')->get(),
            'vendedores' => Vendedor::activos()->orderBy('nombre')->get(),
            'depositos' => Deposito::activos()->orderBy('nombre')->get(),
            // Para el modal completo de alta/edición de Cliente reutilizado desde el select (clientes._modal_form).
            'categorias' => Categoria::venta()->orderBy('nombre')->get(),
            'condicionesIva' => CondicionIva::orderBy('nombre')->get(),
            'provincias' => Provincia::orderBy('nombre')->pluck('nombre'),
            // Catálogos para los modales Ver/Editar de Producto reutilizados desde el
            // detalle de la Venta (spec 052).
            'tiposProducto' => TipoProducto::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'proveedores' => Proveedor::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function store(StoreVentaRequest $request, CrearPlanificacion $crearPlanificacion): JsonResponse
    {
        $datos = $request->validated();

        if (Venta::withTrashed()->where('submit_token', $datos['submit_token'])->exists()) {
            $existente = Venta::withTrashed()->where('submit_token', $datos['submit_token'])->first();

            return response()->json([
                'ok' => true,
                'mensaje' => 'Venta '.$existente->nro_comprobante.' creada con éxito.',
                'venta' => $existente,
                'redirect' => route('ventas.show', $existente),
            ], 201);
        }

        $venta = DB::transaction(function () use ($datos, $crearPlanificacion) {
            $descuentoGeneralTipo = $datos['descuento_general_tipo'] ?? 'porcentaje';
            $descuentoGeneralValor = $descuentoGeneralTipo === 'monto'
                ? ($datos['descuento_general_monto'] ?? null)
                : ($datos['descuento_general_pct'] ?? null);
            $resultado = $this->calculo->calcular($datos['items'], $descuentoGeneralTipo, $descuentoGeneralValor, $datos['conceptos'] ?? []);

            $venta = Venta::create([
                'presupuesto_id' => $datos['presupuesto_id'] ?? null,
                'cliente_id' => $datos['cliente_id'],
                'categoria_id' => $datos['categoria_id'] ?? null,
                'lista_precio_id' => $datos['lista_precio_id'] ?? null,
                'deposito_id' => $datos['deposito_id'],
                'fecha_emision' => $datos['fecha_emision'],
                'fecha_validez' => $datos['fecha_validez'] ?? null,
                'servicio_desde' => $datos['servicio_desde'] ?? null,
                'servicio_hasta' => $datos['servicio_hasta'] ?? null,
                'tipo_comprobante' => $datos['tipo_comprobante'],
                'nro_comprobante' => Venta::siguienteNroComprobante($datos['tipo_comprobante']),
                'fecha_vto_cobro' => $datos['fecha_vto_cobro'] ?? null,
                'descuento_general_tipo' => $descuentoGeneralTipo,
                'descuento_general_pct' => $descuentoGeneralTipo === 'porcentaje' ? ($datos['descuento_general_pct'] ?? null) : null,
                'descuento_general_monto' => $descuentoGeneralTipo === 'monto' ? ($datos['descuento_general_monto'] ?? null) : null,
                'subtotal_sin_descuento' => $resultado['subtotal_sin_descuento'],
                'descuento' => $resultado['descuento'],
                'subtotal_con_descuento' => $resultado['subtotal_con_descuento'],
                'total' => $resultado['total'],
                'nota_cliente' => $datos['nota_cliente'] ?? null,
                'nota_interna' => $datos['nota_interna'] ?? null,
                'formas_pago' => $datos['formas_pago'] ?? null,
                'metodos_envio' => $datos['metodos_envio'] ?? null,
                'vendedor_id' => $datos['vendedor_id'] ?? null,
                'creado_por_id' => auth()->id(),
                'submit_token' => $datos['submit_token'],
            ]);

            $this->guardarItems($venta, $resultado['items']);
            $this->guardarConceptos($venta, $datos['conceptos'] ?? []);
            $this->sincronizarEtiquetas($venta, $datos['etiquetas'] ?? []);

            $this->stockDeVenta->aplicarAlta($venta->load('items.producto'));

            if (! empty($datos['presupuesto_id'])) {
                $presupuesto = Presupuesto::find($datos['presupuesto_id']);
                if ($presupuesto && ! $presupuesto->convertido()) {
                    $presupuesto->update(['venta_id' => $venta->id, 'estado' => 'aceptado']);
                }
            }

            // Spec 107 US6: planificación cargada desde el modal de Nueva Venta. Dentro de esta
            // misma transacción (FR-036): o quedan venta y planificación, o ninguna. El reintento
            // con el mismo submit_token corta antes de llegar acá (FR-038).
            if (! empty($datos['planificacion'])) {
                $crearPlanificacion->ejecutar($datos['planificacion'], [$venta->id]);
            }

            return $venta;
        });

        return response()->json([
            'ok' => true,
            'mensaje' => 'Venta '.$venta->nro_comprobante.' creada con éxito'
                .(! empty($datos['planificacion']) ? ' y planificación agendada.' : '.'),
            'venta' => $venta,
            'redirect' => route('ventas.show', $venta),
        ], 201);
    }

    public function edit(Venta $venta)
    {
        if ($venta->estaFacturada()) {
            abort(403, 'Esta venta ya fue enviada a ARCA y no se puede editar.');
        }

        $CurrentPage = 'ventas';
        $venta->load(['items', 'conceptos', 'etiquetas', 'cliente', 'categoria', 'listaPrecio', 'vendedor', 'deposito']);
        $categoriasVenta = Categoria::venta()->activas()->orderBy('nombre')->get();
        $listasPrecio = ListaPrecio::where('activo', true)->orderBy('nombre')->get();
        $vendedores = Vendedor::activos()->orderBy('nombre')->get();
        if ($venta->vendedor && ! $venta->vendedor->activo && ! $vendedores->contains('id', $venta->vendedor->id)) {
            $vendedores->push($venta->vendedor);
        }
        $depositos = Deposito::activos()->orderBy('nombre')->get();
        $categorias = Categoria::venta()->orderBy('nombre')->get();
        $condicionesIva = CondicionIva::orderBy('nombre')->get();
        $provincias = Provincia::orderBy('nombre')->pluck('nombre');

        $presupuestoOrigen = null;
        $tiposProducto = TipoProducto::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']);
        $proveedores = Proveedor::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']);

        return view('ventas.form', compact('CurrentPage', 'venta', 'categoriasVenta', 'listasPrecio', 'vendedores', 'depositos', 'presupuestoOrigen', 'categorias', 'condicionesIva', 'provincias', 'tiposProducto', 'proveedores'));
    }

    public function update(UpdateVentaRequest $request, Venta $venta): JsonResponse
    {
        if ($venta->estaFacturada()) {
            return response()->json([
                'ok' => false,
                'mensaje' => 'Esta venta ya fue enviada a ARCA y no se puede editar.',
            ], 403);
        }

        $datos = $request->validated();

        DB::transaction(function () use ($datos, $venta) {
            $descuentoGeneralTipo = $datos['descuento_general_tipo'] ?? 'porcentaje';
            $descuentoGeneralValor = $descuentoGeneralTipo === 'monto'
                ? ($datos['descuento_general_monto'] ?? null)
                : ($datos['descuento_general_pct'] ?? null);
            $resultado = $this->calculo->calcular($datos['items'], $descuentoGeneralTipo, $descuentoGeneralValor, $datos['conceptos'] ?? []);
            $itemsAnteriores = $venta->items()->with('producto')->get();
            $depositoAnteriorId = $venta->deposito_id;

            $venta->update([
                'cliente_id' => $datos['cliente_id'],
                'categoria_id' => $datos['categoria_id'] ?? null,
                'lista_precio_id' => $datos['lista_precio_id'] ?? null,
                'deposito_id' => $datos['deposito_id'],
                'fecha_emision' => $datos['fecha_emision'],
                'fecha_validez' => $datos['fecha_validez'] ?? null,
                'servicio_desde' => $datos['servicio_desde'] ?? null,
                'servicio_hasta' => $datos['servicio_hasta'] ?? null,
                'tipo_comprobante' => $datos['tipo_comprobante'],
                // La numeración interna es por letra: si cambia la letra, cambia el número.
                'nro_comprobante' => $venta->nroComprobanteParaTipo($datos['tipo_comprobante']),
                'fecha_vto_cobro' => $datos['fecha_vto_cobro'] ?? null,
                'descuento_general_tipo' => $descuentoGeneralTipo,
                'descuento_general_pct' => $descuentoGeneralTipo === 'porcentaje' ? ($datos['descuento_general_pct'] ?? null) : null,
                'descuento_general_monto' => $descuentoGeneralTipo === 'monto' ? ($datos['descuento_general_monto'] ?? null) : null,
                'subtotal_sin_descuento' => $resultado['subtotal_sin_descuento'],
                'descuento' => $resultado['descuento'],
                'subtotal_con_descuento' => $resultado['subtotal_con_descuento'],
                'total' => $resultado['total'],
                'nota_cliente' => $datos['nota_cliente'] ?? null,
                'nota_interna' => $datos['nota_interna'] ?? null,
                'formas_pago' => $datos['formas_pago'] ?? null,
                'metodos_envio' => $datos['metodos_envio'] ?? null,
                'vendedor_id' => $datos['vendedor_id'] ?? null,
            ]);

            // Los movimientos de tesorería guardan una copia del número de la venta.
            if ($venta->wasChanged('nro_comprobante')) {
                MovimientoTesoreria::where('origen_type', (new Cobro)->getMorphClass())
                    ->whereIn('origen_id', $venta->cobros()->select('id'))
                    ->update(['nro_comprobante' => $venta->nro_comprobante]);
            }

            $venta->items()->delete();
            $venta->conceptos()->delete();
            // La edición borra y recrea los ítems, así que sin esto una venta editada
            // recongelaría el costo del día y el CMV volvería a moverse (spec 075, FR-009).
            $this->guardarItems($venta, $this->conservarCostosCongelados($resultado['items'], $itemsAnteriores));
            $this->guardarConceptos($venta, $datos['conceptos'] ?? []);
            $this->sincronizarEtiquetas($venta, $datos['etiquetas'] ?? []);

            $depositoAnterior = $depositoAnteriorId ? Deposito::find($depositoAnteriorId) : null;
            $this->stockDeVenta->reaplicarPorEdicion($venta->load('items.producto'), $itemsAnteriores, $depositoAnterior);
        });

        return response()->json([
            'ok' => true,
            'mensaje' => 'Venta '.$venta->nro_comprobante.' actualizada con éxito.',
            'venta' => $venta->fresh(),
            // Tras editar se vuelve al detalle de ESA venta, no al listado.
            'redirect' => route('ventas.show', $venta),
        ]);
    }

    public function destroy(Venta $venta): JsonResponse
    {
        $venta->delete();

        return response()->json(['ok' => true, 'mensaje' => 'Venta eliminada.']);
    }

    /** Detalle: barra de ecuación, cobranzas, documento con watermark, NC/ND (informe §3.8). */
    public function show(Venta $venta)
    {
        $CurrentPage = 'ventas';
        $venta->load(['items', 'conceptos', 'cliente.condicionIva', 'categoria', 'listaPrecio', 'vendedor', 'etiquetas', 'cobros.cuentaTesoreria', 'cobros.cuentaVuelto', 'comprobanteFiscal', 'notasCreditoDebito.comprobanteFiscal', 'notasCreditoDebito.notaAjustada.comprobanteFiscal', 'remitos.transportista', 'remitos.items', 'mlOrden.items', 'movimientosStock.deposito', 'creditosRecibidos.origen', 'creditosRecibidos.notaCreditoDebito', 'creditosCedidos.destino']);
        $cuentas = CuentaTesoreria::visibles()->paraCobrar()->orderBy('nombre')->get();
        $depositos = Deposito::activos()->orderBy('nombre')->get();

        // Depósitos de los que salió el stock de esta Venta (normalmente uno solo).
        $depositosDescontados = $venta->movimientosStock
            ->where('tipo', 'salida')
            ->map(fn ($m) => $m->deposito?->nombre)
            ->filter()
            ->unique()
            ->values();

        $descuentoMl = $this->descuentoMercadoLibre($venta);
        $gestionesMl = $venta->mlOrden ? (app(GestionesMercadoLibre::class)->abiertasPorVenta()[$venta->id] ?? collect()) : collect();
        // Spec 134: reclamo de Mercado Libre de cualquiera de las órdenes de la venta; primero el abierto.
        $reclamoMl = $venta->mlOrden ? MercadoLibreReclamo::whereHas('orden', fn ($q) => $q->where('venta_id', $venta->id))
            ->visiblesPorDefecto()->orderByRaw('estado = ? desc', [MercadoLibreReclamo::ABIERTO])->orderByDesc('abierto_en')->first() : null;

        return view('ventas.detalle', compact('CurrentPage', 'venta', 'cuentas', 'depositos', 'depositosDescontados', 'descuentoMl', 'gestionesMl', 'reclamoMl'));
    }

    /**
     * Cascada de precios de una Venta que vino de Mercado Libre: precio de lista de la publicación,
     * aporte del vendedor a la promoción, precio registrado en la Venta, aporte de ML (cupón) y lo que
     * terminó pagando el comprador. Todo sale de lo ya sincronizado (`ml_orden_items` + el payload
     * crudo de la orden): no se consulta la API, así que también funciona para órdenes viejas.
     *
     * Sirve para explicar por qué el total de la Venta no coincide con el precio publicado — el nombre
     * y los porcentajes de la promoción NO se pueden reconstruir hacia atrás (viven en el ítem, no en
     * la orden, y reflejan la promoción vigente hoy), por eso sólo se muestran importes.
     *
     * @return array<string, mixed>|null
     */
    private function descuentoMercadoLibre(Venta $venta): ?array
    {
        $orden = $venta->mlOrden;

        if (! $orden || $orden->items->isEmpty()) {
            return null;
        }

        $precioLista = (float) $orden->items->sum(fn ($i) => (float) ($i->precio_bruto ?? 0) * (float) $i->cantidad);
        $precioVenta = (float) $orden->items->sum(fn ($i) => (float) $i->precio_unitario * (float) $i->cantidad);
        $comision = (float) $orden->items->sum(fn ($i) => (float) ($i->comision_ml ?? 0));

        if ($precioLista <= 0) {
            return null;
        }

        $payload = is_array($orden->payload) ? $orden->payload : (json_decode((string) $orden->payload, true) ?: []);
        $pago = $payload['payments'][0] ?? [];
        $aporteMl = (float) ($pago['coupon_amount'] ?? 0);

        $aporteVendedor = round($precioLista - $precioVenta, 2);

        // Sin diferencia de precio ni cupón no hay nada que explicar.
        if (abs($aporteVendedor) < 0.01 && $aporteMl < 0.01) {
            return null;
        }

        return [
            'precio_lista' => $precioLista,
            'aporte_vendedor' => $aporteVendedor,
            'precio_venta' => $precioVenta,
            'aporte_ml' => $aporteMl,
            'pago_comprador' => round($precioVenta - $aporteMl, 2),
            'comision_ml' => $comision,
            'neto_vendedor' => round($precioVenta - $comision, 2),
            'total_pagado_comprador' => isset($pago['total_paid_amount']) ? (float) $pago['total_paid_amount'] : null,
            'cuotas' => $pago['installments'] ?? null,
        ];
    }

    public function pdf(Venta $venta)
    {
        // Spec 117: el armado vive en GeneradorPdf para que WhatsApp mande el mismo documento.
        $pdf = app(\App\Services\Documentos\GeneradorPdf::class)->documentoVenta($venta);

        return $pdf->stream('venta-'.$venta->nro_comprobante.'.pdf', ['Content-Disposition' => 'inline']);
    }

    public function ticket(Venta $venta)
    {
        $venta->load(['items', 'cliente']);

        $pdf = Pdf::loadView('ventas.ticket', compact('venta'))->setPaper([0, 0, 226.77, 800]);

        return $pdf->stream('ticket-'.$venta->nro_comprobante.'.pdf', ['Content-Disposition' => 'inline']);
    }

    /**
     * Datos que necesita el modal de Cobranza para abrirse desde el menú de fila del listado, sin
     * pasar por la ficha. Se calculan en el momento (no se toman de la fila ya renderizada) para
     * que el "A Cobrar" contemple las NC/ND y las cobranzas registradas mientras la tabla estaba
     * abierta. Las cuentas son las mismas de la ficha: `paraCobrar()`, donde entra plata.
     */
    public function cobranzaContexto(Venta $venta): JsonResponse
    {
        return response()->json([
            'id' => $venta->id,
            'comprobante' => $venta->nro_comprobante,
            'total' => (float) $venta->total,
            'aCobrar' => $venta->aCobrar(),
            'cuentas' => CuentaTesoreria::visibles()->paraCobrar()->orderBy('nombre')->get(['id', 'nombre']),
            // Spec 110: sólo PRESELECCIONA la cuenta de vuelto en el modal; el operador puede
            // elegir otra sin que eso toque la configuración global (FR-010).
            'cuentaVueltoDefault' => ConfiguracionVentas::first()?->cuenta_vuelto_id,
        ]);
    }

    /**
     * "Cobrar" / "Agregar Cobranza" (informe §3.2). Spec 040: ya NO dispara la emisión de CAE — el
     * envío a ARCA es una acción manual explícita del usuario (ver enviarArca()), a raíz del
     * incidente del 04/08/2026 (envío real no deseado a ARCA producción por un trigger automático).
     */
    public function cobranzaStore(StoreCobroRequest $request, Venta $venta): JsonResponse
    {
        $datos = $request->validated();
        $cuenta = CuentaTesoreria::findOrFail($datos['cuenta_tesoreria_id']);

        // Spec 110: `monto` es lo RECIBIDO; si hay vuelto, el service imputa el neto a la venta.
        $vuelto = (float) ($datos['vuelto'] ?? 0);
        $cuentaVuelto = $vuelto > 0 && ! empty($datos['cuenta_vuelto_id'])
            ? CuentaTesoreria::findOrFail($datos['cuenta_vuelto_id'])
            : null;

        $cobro = $this->cobranzas->registrarCobro(
            $venta, (float) $datos['monto'], $cuenta, Carbon::parse($datos['fecha']), $datos['nota'] ?? null,
            $vuelto, $cuentaVuelto,
        );

        return response()->json([
            'ok' => true,
            'mensaje' => 'Venta '.$venta->nro_comprobante.' actualizada con éxito.',
            'cobro' => $cobro,
            'recibido' => $cobro->recibido(),
            'vuelto' => $cobro->vuelto !== null ? (float) $cobro->vuelto : null,
            'cuenta_vuelto' => $cuentaVuelto?->nombre,
            'cobrado' => $venta->cobrado(),
            'a_cobrar' => $venta->aCobrar(),
            'estado_cobro' => $venta->estadoCobro(),
        ], 201);
    }

    /**
     * Spec 040: envío manual a ARCA desde el listado de Ventas (reemplaza el trigger automático
     * eliminado de cobranzaStore()). Precondiciones explícitas (FR-003/FR-008/FR-012) antes de
     * intentar el envío real — a diferencia del fallback silencioso que tenía sentido para el
     * trigger automático, acá el usuario decidió a propósito enviar esta Venta y necesita una
     * respuesta visible en cualquier caso (contracts/enviar-arca.md).
     */
    public function enviarArca(Venta $venta): JsonResponse
    {
        if (! $venta->puedeEnviarseAArca()) {
            return response()->json([
                'ok' => false,
                'mensaje' => 'Esta Venta no puede enviarse a ARCA (tipo de comprobante no fiscal, ya tiene CAE aprobado, o la Facturación Electrónica está desactivada).',
            ], 422);
        }

        if (! CertificadoFiscal::activo()) {
            return response()->json([
                'ok' => false,
                'mensaje' => 'No hay un certificado fiscal configurado — cargalo en Configuración & Ajustes → Facturación Electrónica antes de enviar.',
            ], 422);
        }

        // El armado del payload y la emisión viven en EnvioArcaVenta (spec 109) para que este
        // camino y el envío masivo no puedan divergir (FR-028). La forma de la respuesta JSON se
        // mantiene idéntica a spec 040: la consumen el listado y el detalle de la Venta.
        try {
            $resultado = $this->envioArcaVenta->enviar($venta);

            if ($resultado->estado === ResultadoEnvio::RECHAZADO) {
                return response()->json([
                    'ok' => false,
                    'mensaje' => $resultado->mensaje,
                    'puede_enviarse_arca' => true,
                ]);
            }

            return response()->json([
                'ok' => true,
                'mensaje' => 'CAE obtenido correctamente.',
                'comprobante_fiscal' => $venta->comprobanteFiscal()->first(),
                'puede_enviarse_arca' => $venta->refresh()->puedeEnviarseAArca(),
            ]);
        } catch (CertificadoNoConfiguradoException) {
            return response()->json([
                'ok' => false,
                'mensaje' => 'No hay un certificado fiscal configurado — cargalo en Configuración & Ajustes → Facturación Electrónica antes de enviar.',
            ], 422);
        } catch (ArcaRechazoException|ArcaNoDisponibleException $e) {
            // El rechazo ya viene traducido a ResultadoEnvio; se captura igual por robustez, para
            // que un rechazo nunca termine en un 500 si el servicio lo propagara.
            return response()->json([
                'ok' => false,
                'mensaje' => $e->getMessage(),
                'puede_enviarse_arca' => true,
            ]);
        }
    }

    /**
     * Spec 109 (FR-011/FR-012), contracts §1: clasifica la selección en enviables y omitidas.
     * **No contacta a ARCA** — es la pantalla previa que le deja ver al usuario qué se va a emitir
     * antes de confirmar una operación irreversible.
     *
     * Devuelve la lista definitiva de enviables: el front la congela y trabaja siempre sobre esos
     * ids. Si cada tanda volviera a resolver el filtro, un filtro como "sin facturar" se desplazaría
     * a medida que las Ventas obtienen CAE y se saltearían Ventas en silencio (research.md §2).
     */
    public function previsualizarEnvioMasivo(EnvioMasivoArcaRequest $request): JsonResponse
    {
        // Precondición global: sin certificado no se envía nada. Va por toast en el front (FR-015),
        // porque acá ni siquiera se llegó a contactar a ARCA (misma convención que spec 040).
        if (! CertificadoFiscal::activo()) {
            return response()->json([
                'ok' => false,
                'mensaje' => 'No hay un certificado fiscal configurado — cargalo en Configuración & Ajustes → Facturación Electrónica antes de enviar.',
            ], 422);
        }

        // Siempre ids explícitos: la selección se arma en el listado (a mano, página por página, o
        // con "Seleccionar las N ventas", que ya resolvió el filtro a ids en idsDelFiltro()).
        $ids = array_values(array_unique(array_map('intval', $request->input('ids', []))));

        $clasificacion = $this->envioMasivoVentas->clasificar($ids);
        $enviables = $clasificacion['enviables'];

        return response()->json([
            'ok' => true,
            'enviables' => $enviables->map(fn (Venta $venta) => [
                'id' => $venta->id,
                'comprobante' => $venta->nro_comprobante,
                'tipo' => $venta->tipo_comprobante,
                'fecha' => optional($venta->fecha_emision)->format('d/m/Y'),
                'cliente' => $venta->cliente?->nombre ?? 'Sin cliente',
                'total' => (float) $venta->total,
            ])->values(),
            'omitidas' => $clasificacion['omitidas'],
            'total_seleccionadas' => count($ids),
            'total_enviables' => $enviables->count(),
            'total_omitidas' => $clasificacion['omitidas']->count(),
            'importe_total' => round((float) $enviables->sum(fn (Venta $venta) => (float) $venta->total), 2),
            'tamano_tanda' => EnvioMasivoVentas::TAMANO_TANDA,
        ]);
    }

    /**
     * Spec 109 (contracts §2): procesa UNA tanda del lote. **Emite comprobantes reales ante ARCA.**
     *
     * El estado del lote vive en el cliente (research.md §3): este endpoint es stateless y sólo
     * responde por los ids que recibe.
     */
    public function enviarArcaMasivoTanda(EnvioMasivoArcaTandaRequest $request): JsonResponse
    {
        $tanda = $this->envioMasivoVentas->procesarTanda($request->input('ids'));

        return response()->json([
            'ok' => true,
            'arca_no_disponible' => $tanda['arca_no_disponible'],
            'mensaje' => $tanda['mensaje'],
            'resultados' => array_map(
                fn (ResultadoEnvio $resultado) => $resultado->toArray(),
                $tanda['resultados']
            ),
        ]);
    }

    /** US3 (spec 039): Recibo de Cobranza — documento no fiscal, mejor esfuerzo (sin capturas de Contagram). */
    public function reciboCobranza(Venta $venta, Cobro $cobro)
    {
        if ($cobro->venta_id !== $venta->id) {
            abort(404, 'La cobranza no pertenece a esta Venta.');
        }

        $cobro->load('cuentaTesoreria', 'cuentaVuelto');
        $venta->load('cliente');
        $datosEmpresa = DatosEmpresa::instancia();

        $pdf = Pdf::loadView('recibos.pdf', [
            'numero' => $cobro->id,
            'fecha' => $cobro->fecha,
            'tipoContraparte' => 'Cliente',
            'nombreContraparte' => optional($venta->cliente)->nombre,
            'medio' => optional($cobro->cuentaTesoreria)->nombre,
            'nota' => $cobro->nota,
            'monto' => $cobro->monto,
            // Spec 110 (FR-016): con vuelto, el recibo muestra recibido/vuelto/imputado. `monto` es
            // el neto, así que sin esto el papel diría menos de lo que el cliente entregó.
            'vuelto' => $cobro->tieneVuelto() ? (float) $cobro->vuelto : null,
            'recibido' => $cobro->recibido(),
            'medioVuelto' => optional($cobro->cuentaVuelto)->nombre,
            'datosEmpresa' => $datosEmpresa,
        ]);

        return $pdf->stream('recibo-REC-'.$cobro->id.'.pdf', ['Content-Disposition' => 'inline']);
    }

    /** Editar cobranza (spec 053): monto/fecha/cuenta/nota, sin anular+recrear el movimiento. */
    public function cobranzaUpdate(UpdateCobroRequest $request, Venta $venta, Cobro $cobro): JsonResponse
    {
        if ($cobro->venta_id !== $venta->id || $cobro->trashed()) {
            abort(404);
        }

        $datos = $request->validated();
        $cuenta = CuentaTesoreria::findOrFail($datos['cuenta_tesoreria_id']);

        $vuelto = (float) ($datos['vuelto'] ?? 0);
        $cuentaVuelto = $vuelto > 0 && ! empty($datos['cuenta_vuelto_id'])
            ? CuentaTesoreria::findOrFail($datos['cuenta_vuelto_id'])
            : null;

        try {
            $cobro = $this->cobranzas->actualizarCobro(
                $cobro, (float) $datos['monto'], $cuenta, Carbon::parse($datos['fecha']), $datos['nota'] ?? null,
                $vuelto, $cuentaVuelto,
            );
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'errors' => ['monto' => [$e->getMessage()]]], 422);
        }

        $cobro->load('cuentaTesoreria', 'cuentaVuelto');

        return response()->json([
            'ok' => true,
            'mensaje' => 'Cobranza actualizada.',
            'cobro' => $cobro,
            'cobrado' => $venta->cobrado(),
            'a_cobrar' => $venta->aCobrar(),
            'estado_cobro' => $venta->estadoCobro(),
        ]);
    }

    public function cobranzaDestroy(Venta $venta, Cobro $cobro): JsonResponse
    {
        if ($cobro->venta_id !== $venta->id) {
            abort(404);
        }

        $this->cobranzas->anularCobro($cobro);

        return response()->json([
            'ok' => true,
            'mensaje' => 'Cobranza anulada.',
            'cobrado' => $venta->cobrado(),
            'a_cobrar' => $venta->aCobrar(),
            'estado_cobro' => $venta->estadoCobro(),
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    /**
     * Conserva el costo congelado de los ítems que ya existían antes de la edición (spec 075).
     *
     * `update()` borra y recrea todas las líneas, así que sin este paso editar cualquier cosa
     * —hasta sólo la fecha de vencimiento— recongelaría el costo del día y el CMV de esa venta se
     * movería, que es exactamente lo que la feature vino a impedir.
     *
     * La correspondencia se resuelve por `producto_id`, **consumiendo cada costo anterior una
     * sola vez** y en orden de `id`: una venta con el mismo producto en dos líneas tiene que
     * conservar los dos costos, no repetir el primero. Las líneas sin correspondencia (producto
     * nuevo en esta edición, o línea sin producto) se quedan con lo que ya resolvió
     * `CalculoComprobante`: el costo vigente hoy, o 0.
     *
     * Un `null` anterior **también se conserva**, y es la parte que parece un olvido y no lo es:
     * una línea histórica importada de Contagram no tiene costo congelado, y editar esa venta no
     * puede inventarle uno con el costo de hoy —le pondría a una venta de 2021 el costo de 2026 y
     * le cambiaría el CMV en silencio—. Sigue en NULL, y sigue cayendo al promedio de compras.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  Collection<int, VentaItem>  $itemsAnteriores
     * @return array<int, array<string, mixed>>
     */
    private function conservarCostosCongelados(array $items, $itemsAnteriores): array
    {
        $costosPorProducto = [];

        foreach ($itemsAnteriores->sortBy('id') as $anterior) {
            if ($anterior->producto_id === null) {
                continue;
            }

            // El `null` entra a la cola igual que un número: es un valor conservable, no un hueco.
            $costosPorProducto[(int) $anterior->producto_id][] = $anterior->costo_unitario === null
                ? null
                : (float) $anterior->costo_unitario;
        }

        foreach ($items as $indice => $item) {
            $productoId = $item['producto_id'] ?? null;

            if (empty($productoId) || ($costosPorProducto[(int) $productoId] ?? []) === []) {
                continue;
            }

            $items[$indice]['costo_unitario'] = array_shift($costosPorProducto[(int) $productoId]);
        }

        return $items;
    }

    private function guardarItems(Venta $venta, array $items): void
    {
        foreach ($items as $item) {
            $venta->items()->create($item);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $conceptos
     */
    private function guardarConceptos(Venta $venta, array $conceptos): void
    {
        foreach ($conceptos as $concepto) {
            $venta->conceptos()->create($concepto);
        }
    }

    /**
     * @param  array<int, string>  $nombres
     */
    private function sincronizarEtiquetas(Venta $venta, array $nombres): void
    {
        $ids = collect($nombres)
            ->filter()
            ->map(fn (string $nombre) => Etiqueta::firstOrCreate(['nombre' => trim($nombre)])->id)
            ->all();

        $venta->etiquetas()->sync($ids);
    }
}
