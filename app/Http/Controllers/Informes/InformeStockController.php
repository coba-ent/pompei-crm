<?php

namespace App\Http\Controllers\Informes;

use App\Exports\Informes\InformeStockExport;
use App\Http\Controllers\Controller;
use App\Models\Compra;
use App\Models\Deposito;
use App\Models\NotaCreditoDebito;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\TipoProducto;
use App\Models\User;
use App\Models\Venta;
use App\Services\Stock\MovimientosDeEdicion;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\Facades\DataTables;

/**
 * Informe de Stock: pantalla propia de sólo lectura sobre `movimientos_stock`
 * (research.md §2) — no crea tabla propia, sólo proyecta y calcula el saldo
 * corrido ("Stock Saldo") vía función de ventana SQL sobre el histórico
 * completo, aplicando los filtros de pantalla como capa externa.
 */
class InformeStockController extends Controller
{
    /** Tipos de operación que el filtro "Operación" expone (FR-013, spec 012 quickstart §Escenario 7). */
    private const OPERACIONES_DISPONIBLES = ['entrada', 'salida', 'ajuste', 'transferencia'];

    /** Máximo de movimientos por Excel (ver exportar()). */
    public const MAXIMO_FILAS_EXPORT = 25000;

    /** Página del informe (shell con filtros, KPIs y tabla). */
    public function index(Request $request)
    {
        $CurrentPage = 'informe-stock';

        $usuarios = User::orderBy('name')->get(['id', 'name']);
        $proveedores = Proveedor::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']);
        $tiposProducto = TipoProducto::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']);
        // Todos, no sólo los activos: el histórico tiene movimientos de depósitos que hoy pueden estar dados de baja.
        $depositos = Deposito::orderBy('nombre')->get(['id', 'nombre']);
        $productoId = $request->input('producto_id');
        $productoPreseleccionado = $productoId ? Producto::find($productoId, ['id', 'nombre', 'codigo']) : null;

        $stats = $this->estadisticas($request);

        return view('informes.stock.index', compact(
            'CurrentPage', 'usuarios', 'proveedores', 'tiposProducto', 'depositos', 'productoId', 'productoPreseleccionado', 'stats'
        ));
    }

    /** KPIs (recalculados según los filtros de producto vigentes). */
    public function stats(Request $request): JsonResponse
    {
        return response()->json($this->estadisticas($request));
    }

    /**
     * Query base: `movimientos_stock` + saldo corrido calculado sobre el
     * histórico COMPLETO (sin filtros), en una subconsulta con función de
     * ventana. Los filtros de pantalla se aplican después, como capa externa.
     */
    private function baseQuery(): Builder
    {
        // El saldo se calcula HACIA ATRÁS desde el stock real de hoy, no hacia adelante desde cero:
        //
        //     saldo(fila) = stock_actual - (todo lo que se movió DESPUÉS de esa fila)
        //
        // Acumular hacia adelante daba un número que no es el stock. El histórico arranca en 2024
        // (faltan los export de 2021-2023), así que todo producto que ya venía con unidades encima
        // acumulaba desde cero: la TECLA UNIVERSAL mostraba -8 teniendo 21 en depósito. Y aunque
        // esos años estuvieran, seguirían sin cerrar 152 productos donde lo que el CRM registró no
        // coincide con lo que Contagram traía.
        //
        // Restando desde el stock actual, la última fila de cada producto muestra SIEMPRE su stock
        // verdadero y cada fila anterior dice en cuánto quedó realmente. No depende de que la
        // historia esté completa: el punto de partida es un dato cierto, no una suma.
        //
        // El SUM va sobre la ventana que EMPIEZA en la fila siguiente (1 FOLLOWING), y COALESCE
        // cubre la última fila de cada producto, donde no hay nada posterior que restar.
        $ventana = DB::table('movimientos_stock')
            // La variante entra en el join aunque hoy no haya ninguna cargada: `stocks` la tiene
            // como columna, y sin ella un producto con dos variantes en el mismo depósito
            // duplicaría cada fila del informe.
            ->leftJoin('stocks', function ($join) {
                $join->on('stocks.producto_id', '=', 'movimientos_stock.producto_id')
                    ->on('stocks.deposito_id', '=', 'movimientos_stock.deposito_id')
                    ->whereRaw('(stocks.variante_id = movimientos_stock.variante_id '
                        .'OR (stocks.variante_id IS NULL AND movimientos_stock.variante_id IS NULL))');
            })
            ->selectRaw(
                'movimientos_stock.*, COALESCE(stocks.cantidad, 0) - COALESCE(SUM(movimientos_stock.cantidad) OVER '.
                '(PARTITION BY movimientos_stock.producto_id, movimientos_stock.variante_id, movimientos_stock.deposito_id '.
                'ORDER BY movimientos_stock.fecha, movimientos_stock.id '.
                'ROWS BETWEEN 1 FOLLOWING AND UNBOUNDED FOLLOWING), 0) as stock_saldo'
            );

        // Los pares reverso/reaplicación que deja editar una Venta o Compra (MovimientosDeEdicion)
        // se sacan ANTES de la ventana, no después. Cada par suma cero, así que sin ellos el saldo
        // hacia atrás desde el stock actual sigue cerrando; con ellos, NO: el reverso lleva la
        // fecha de la edición y la reaplicación la del documento, y el par queda partido en el
        // tiempo. Todas las filas visibles entre las dos fechas salían infladas en la cantidad
        // editada — caso real (05/11/2026): mixer 36317 con saldo 26 en un ajuste que lo dejó
        // en 1, por dos compras de octubre editadas ese día.
        $ocultos = app(MovimientosDeEdicion::class)->idsOcultos();
        if ($ocultos) {
            $ventana->whereIntegerNotInRaw('movimientos_stock.id', $ocultos);
        }

        return DB::query()
            ->fromSub($ventana, 'mov')
            ->leftJoin('productos', 'productos.id', '=', 'mov.producto_id')
            ->leftJoin('depositos', 'depositos.id', '=', 'mov.deposito_id')
            ->leftJoin('users', 'users.id', '=', 'mov.usuario_id')
            ->leftJoin('ventas', function ($join) {
                $join->on('ventas.id', '=', 'mov.origen_id')
                    ->where('mov.origen_type', '=', Venta::class);
            })
            ->leftJoin('clientes', 'clientes.id', '=', 'ventas.cliente_id')
            // Compras y Notas de Crédito/Débito también mueven stock: sin estos joins la columna
            // "Documento" sólo sabría enlazar las Ventas.
            ->leftJoin('compras', function ($join) {
                $join->on('compras.id', '=', 'mov.origen_id')
                    ->where('mov.origen_type', '=', Compra::class);
            })
            // Cuelga de `compras`, que ya viene filtrada por tipo en su propio join: si el
            // movimiento no es de compra, `compras.proveedor_id` es NULL y este join no aporta
            // fila, sin descartar la del movimiento.
            ->leftJoin('proveedores', 'proveedores.id', '=', 'compras.proveedor_id')
            ->leftJoin('notas_credito_debito as notas', function ($join) {
                $join->on('notas.id', '=', 'mov.origen_id')
                    ->where('mov.origen_type', '=', NotaCreditoDebito::class);
            })
            // Sólo para el Excel (columnas "Tipo de Producto" y "Proveedor" del export de
            // Contagram). El proveedor es el DEL PRODUCTO —el mismo que usa el filtro—, no el de
            // la compra: alias propio porque `proveedores` ya está tomado por el de la compra.
            ->leftJoin('tipos_producto', 'tipos_producto.id', '=', 'productos.tipo_producto_id')
            ->leftJoin('proveedores as prov_producto', 'prov_producto.id', '=', 'productos.proveedor_id')
            ->select([
                'mov.id as id',
                'mov.fecha as fecha',
                'mov.tipo as tipo',
                'mov.descripcion as descripcion',
                'mov.cantidad as cantidad',
                'mov.stock_saldo as stock_saldo',
                'mov.usuario_id as usuario_id',
                // Qué documento originó el movimiento, para que el informe pueda enlazarlo. Una
                // NC/ND no tiene pantalla propia: cuelga de su Venta o Compra, así que se enlaza
                // el documento padre.
                'mov.origen_type as origen_type',
                'mov.origen_id as origen_id',
                'notas.venta_id as nota_venta_id',
                'notas.compra_id as nota_compra_id',
                'productos.id as producto_id',
                'productos.nombre as producto',
                'productos.codigo as producto_codigo',
                'productos.proveedor_id as proveedor_id',
                'productos.tipo_producto_id as tipo_producto_id',
                'productos.activo as producto_activo',
                'depositos.nombre as deposito',
                'users.name as usuario',
                'tipos_producto.nombre as tipo_producto',
                'prov_producto.nombre as proveedor_producto',
                DB::raw('COALESCE(ventas.tipo_comprobante, compras.tipo_comprobante, notas.tipo_comprobante) as tipo_factura'),
                DB::raw('COALESCE(ventas.nro_comprobante, compras.nro_comprobante, notas.nro_comprobante) as nro_factura'),
                DB::raw($this->sqlDetalle().' as detalle'),
            ]);
    }

    /**
     * Columna calculada `detalle` (CASE SQL), en este orden:
     *
     * 1. Venta   → comprobante + cliente (FR-004/FR-005/FR-006).
     * 2. Compra  → comprobante + proveedor, mismo criterio que la venta.
     * 3. Resto   → `mov.descripcion`, y si tampoco hay, un texto neutro.
     *
     * La rama de Compra existe porque los movimientos que genera el CRM guardan `descripcion` en
     * NULL: ni `StockDeVenta` ni el alta de Compra le pasan un texto a `StockService`. Para las
     * ventas eso nunca se notó porque el CASE ya las reconstruía; para las compras la columna
     * quedaba vacía (172 movimientos al 01/09/2026). Se resuelve reconstruyendo, no rellenando
     * datos: así quedan cubiertos los que ya están y todos los futuros, sin tocar la base.
     *
     * El fallback final evita la celda en blanco. Son 29 ajustes sin origen cuyo detalle no existe
     * en ninguna parte — inventarles un texto sería peor que decir que no hay.
     *
     * OJO con las compras sin número de comprobante (hay 2 en producción, del tipo "S"): concatenar
     * a secas deja un `"S "` que parece vacío. Por eso el número se antepone sólo si existe, y el
     * proveedor alcanza para identificar el movimiento cuando no hay comprobante.
     *
     * El CASE entero va envuelto en COALESCE/NULLIF: una rama puede matchear y aun así devolver
     * vacío — pasa con un `origen_id` que ya no resuelve a ninguna fila, donde la concatenación da
     * NULL y el ELSE nunca llega a ejecutarse. Sin esta envoltura, esos casos siguen mostrando la
     * celda en blanco, que es justo lo que se quiere evitar.
     *
     * Sintaxis de concatenación portable entre MySQL (producción) y SQLite (tests).
     */
    private function sqlDetalle(): string
    {
        $base = "COALESCE(NULLIF(TRIM({$this->sqlDetalleCrudo()}), ''), 'Ajuste sin detalle')";

        return $this->sqlConSentidoDelMovimiento($base);
    }

    /**
     * Antepone "Aumento" o "Disminución" a TODOS los movimientos, según el signo de la cantidad.
     *
     * Pedido del 02/09/2026. Primero se aplicó sólo a los ajustes, con el razonamiento de que en
     * una venta o una compra el sentido ya se deduce del documento. Ese razonamiento era falso:
     *
     *   - 304 movimientos de Venta SUMAN stock (devoluciones, anulaciones).
     *   - 106 movimientos de Compra RESTAN (devoluciones al proveedor).
     *
     * Son justamente los casos donde el documento engaña —se lee "Venta" y se asume que restó— y
     * donde más falta hace que la columna lo diga. Se aplica a todo, sin excepción por tipo.
     *
     * No se antepone si el texto ya empieza diciéndolo: los 3.728 ajustes históricos vienen del
     * export de Contagram con el sentido adelante, y quedaría "Aumento — Aumento por Importación".
     */
    private function sqlConSentidoDelMovimiento(string $detalle): string
    {
        $sentido = "CASE WHEN mov.cantidad > 0 THEN 'Aumento' ELSE 'Disminución' END";

        $conSentido = DB::getDriverName() === 'sqlite'
            ? "({$sentido}) || ' — ' || {$detalle}"
            : "CONCAT(({$sentido}), ' — ', {$detalle})";

        // LOWER() para que el chequeo no dependa de mayúsculas ni del collation.
        $yaLoDice = "LOWER({$detalle}) LIKE 'aumento%' OR LOWER({$detalle}) LIKE 'disminuci%'";

        return "CASE WHEN NOT ({$yaLoDice}) THEN {$conSentido} ELSE {$detalle} END";
    }

    /**
     * El CASE propiamente dicho; puede devolver NULL o vacío, y sqlDetalle() lo cubre.
     *
     * El separador " - " entre comprobante y contraparte se antepone sólo cuando hay comprobante,
     * en vez de recortarlo después: `TRIM(LEADING ... FROM ...)` es sintaxis de MySQL y en SQLite
     * es un error de sintaxis que rompe la consulta entera y devuelve el listado vacío.
     */
    private function sqlDetalleCrudo(): string
    {
        $sqlite = DB::getDriverName() === 'sqlite';

        // Comprobante de compra, o cadena vacía cuando no tiene número (hay 2 así en producción,
        // del tipo "S": concatenar a secas dejaba un "S " que en pantalla parece vacío).
        $comprobanteCompra = $sqlite
            ? "CASE WHEN compras.nro_comprobante IS NOT NULL AND compras.nro_comprobante <> '' "
                ."THEN COALESCE(compras.tipo_comprobante || ' ', '') || compras.nro_comprobante ELSE '' END"
            : "IF(compras.nro_comprobante IS NOT NULL AND compras.nro_comprobante <> '', "
                ."CONCAT(IFNULL(CONCAT(compras.tipo_comprobante, ' '), ''), compras.nro_comprobante), '')";

        // El proveedor lleva " - " adelante sólo si ya hay comprobante que separar.
        $proveedorCompra = $sqlite
            ? "CASE WHEN proveedores.nombre IS NULL THEN '' "
                ."WHEN {$comprobanteCompra} = '' THEN proveedores.nombre "
                ."ELSE ' - ' || proveedores.nombre END"
            : "IF(proveedores.nombre IS NULL, '', "
                ."IF({$comprobanteCompra} = '', proveedores.nombre, CONCAT(' - ', proveedores.nombre)))";

        if ($sqlite) {
            return 'CASE '
                ."WHEN ventas.id IS NOT NULL THEN ventas.tipo_comprobante || ' ' || ventas.nro_comprobante || "
                ."CASE WHEN clientes.nombre IS NOT NULL THEN ' - ' || clientes.nombre ELSE '' END "
                ."WHEN compras.id IS NOT NULL THEN {$comprobanteCompra} || {$proveedorCompra} "
                ."WHEN mov.descripcion IS NOT NULL AND mov.descripcion <> '' THEN mov.descripcion "
                ."ELSE '' END";
        }

        return 'CASE '
            .'WHEN ventas.id IS NOT NULL THEN '
            ."CONCAT(ventas.tipo_comprobante, ' ', ventas.nro_comprobante, "
            ."IF(clientes.nombre IS NOT NULL, CONCAT(' - ', clientes.nombre), '')) "
            ."WHEN compras.id IS NOT NULL THEN CONCAT({$comprobanteCompra}, {$proveedorCompra}) "
            ."WHEN mov.descripcion IS NOT NULL AND mov.descripcion <> '' THEN mov.descripcion "
            ."ELSE '' END";
    }

    /** Aplica los filtros externos de pantalla (nunca dentro de la ventana). */
    private function aplicarFiltros(Builder $query, Request $request): void
    {
        // Los pares de edición de Venta/Compra ya vienen excluidos desde baseQuery(), antes de la
        // ventana del saldo — ver el comentario ahí.

        if ($request->filled('usuario_id')) {
            $query->where('mov.usuario_id', $request->input('usuario_id'));
        }

        if ($request->filled('operacion') && in_array($request->input('operacion'), self::OPERACIONES_DISPONIBLES, true)) {
            $query->where('mov.tipo', $request->input('operacion'));
        }

        if ($request->filled('proveedor_id')) {
            $query->where('productos.proveedor_id', $request->input('proveedor_id'));
        }

        if ($request->filled('tipo_producto_id')) {
            $query->where('productos.tipo_producto_id', $request->input('tipo_producto_id'));
        }

        if ($request->filled('producto_id')) {
            $query->where('mov.producto_id', $request->input('producto_id'));
        }

        // Afuera de la ventana, como el resto: el "Stock Saldo" ya se calcula por depósito, así
        // que filtrar acá no lo altera — cada fila sigue mostrando el saldo de su depósito.
        if ($request->filled('deposito_id')) {
            $query->where('mov.deposito_id', $request->input('deposito_id'));
        }

        $estado = $request->input('estado', 'todos');
        if ($estado === 'activos') {
            $query->where('productos.activo', true);
        } elseif ($estado === 'inactivos') {
            $query->where('productos.activo', false);
        }

        if ($request->filled('fecha_desde')) {
            $query->whereDate('mov.fecha', '>=', $request->input('fecha_desde'));
        }

        if ($request->filled('fecha_hasta')) {
            $query->whereDate('mov.fecha', '<=', $request->input('fecha_hasta'));
        }
    }

    /** Datos server-side para la DataTable (con la columna calculada `stock_saldo`). */
    public function data(Request $request): JsonResponse
    {
        $query = $this->baseQuery();
        $this->aplicarFiltros($query, $request);

        return DataTables::of($query)
            ->editColumn('cantidad', fn ($row) => (float) $row->cantidad)
            ->editColumn('stock_saldo', fn ($row) => (float) $row->stock_saldo)
            // El link se resuelve acá y no en el JS: las rutas viven en el servidor, y así el
            // front sólo pinta lo que le llega en vez de repetir el mapeo origen -> ruta.
            ->addColumn('documento', fn ($row) => $this->documentoOrigen($row))
            // El orden lo decide la pantalla, pero SIEMPRE termina desempatando por fecha+id: dos
            // movimientos del mismo instante tienen que salir en el orden en que ocurrieron, o el
            // "Stock Saldo" (saldo corrido) parece contradecirse entre filas contiguas.
            //
            // Por defecto es DESCENDENTE: es un histórico de movimientos y lo primero que se
            // quiere ver es lo último que pasó, no el movimiento más viejo de la base (28/08/2026).
            ->order(function ($query) use ($request) {
                $direccion = $this->direccionPedida($request);

                $query->orderBy('mov.fecha', $direccion)->orderBy('mov.id', $direccion);
            })
            ->toJson();
    }

    /**
     * Excel del Informe de Stock, con los mismos filtros que la pantalla.
     *
     * Contagram tiene este botón y el CRM no lo tenía (pedido del 16/11/2026: exportar los
     * movimientos de los últimos 90 días). Las columnas calcan el export de Contagram —que trae
     * más datos que la pantalla: tipo y número de factura, código, tipo de producto y
     * proveedor— más el Depósito, que en el CRM es parte del saldo.
     *
     * Mismo orden que la pantalla por defecto (más reciente primero), así cada "Saldo Stock" se
     * lee igual que en la tabla.
     */
    public function exportar(Request $request)
    {
        $query = $this->baseQuery();
        $this->aplicarFiltros($query, $request);

        // Tope: el Excel se arma en memoria. Medido en el VPS, 10.000 filas son ~3,5 s y ~115 MB;
        // el histórico entero (40.000 al 16/11/2026) se acercaba al límite de 512 MB de php-fpm.
        // La pantalla consulta antes con `contar=1` para avisar sin navegar a una página de error.
        $filas = (clone $query)->count();
        if ($request->boolean('contar') || $filas > self::MAXIMO_FILAS_EXPORT) {
            return response()->json([
                'filas' => $filas,
                'maximo' => self::MAXIMO_FILAS_EXPORT,
                'mensaje' => $filas > self::MAXIMO_FILAS_EXPORT
                    ? 'Son '.number_format($filas, 0, ',', '.').' movimientos y el máximo para exportar es '
                        .number_format(self::MAXIMO_FILAS_EXPORT, 0, ',', '.').'. Acotá el rango de fechas u otro filtro.'
                    : null,
            ], $filas > self::MAXIMO_FILAS_EXPORT ? 422 : 200);
        }

        $query->orderBy('mov.fecha', 'desc')->orderBy('mov.id', 'desc');

        return Excel::download(
            new InformeStockExport($query),
            'Informe de Stock '.now()->format('d-m-Y Hi').' Hs.xlsx'
        );
    }

    /**
     * Dirección de ordenamiento pedida por la DataTable, acotada a la columna Fecha.
     *
     * La tabla ordena por fecha y no por columna arbitraria: el resto de las columnas o son
     * calculadas (documento) o no aportan como criterio, y ordenar por ellas rompería la lectura
     * del saldo corrido.
     */
    private function direccionPedida(Request $request): string
    {
        $direccion = strtolower((string) $request->input('order.0.dir', 'desc'));

        return $direccion === 'asc' ? 'asc' : 'desc';
    }

    /**
     * Documento que originó el movimiento, con su enlace, para la columna "ID" del informe.
     *
     * Un movimiento puede no tener origen (ajuste manual, sincronización con Mercado Libre o
     * Tiendanube): en ese caso la celda queda vacía, igual que en Contagram.
     *
     * Las Notas de Crédito/Débito no tienen pantalla propia —cuelgan de su Venta o Compra—, así
     * que se enlaza el documento padre. Cuando la nota quedó sin padre (las migradas: `venta_id`
     * es nullable desde la migración del 18/08/2026) se muestra el id sin enlace, porque no hay
     * adónde ir.
     *
     * @return array{id:int, url:?string, tipo:string}|null
     */
    private function documentoOrigen(object $fila): ?array
    {
        return match ($fila->origen_type) {
            Venta::class => [
                'id' => (int) $fila->origen_id,
                'url' => route('ventas.show', $fila->origen_id),
                'tipo' => 'Venta',
            ],
            Compra::class => [
                'id' => (int) $fila->origen_id,
                'url' => route('compras.show', $fila->origen_id),
                'tipo' => 'Compra',
            ],
            NotaCreditoDebito::class => [
                'id' => (int) $fila->origen_id,
                'url' => match (true) {
                    (bool) $fila->nota_venta_id => route('ventas.show', $fila->nota_venta_id),
                    (bool) $fila->nota_compra_id => route('compras.show', $fila->nota_compra_id),
                    default => null,
                },
                // El Id abre la nota misma (con lo que devolvió) en el modal de PDF, no la venta.
                'pdf_url' => match (true) {
                    (bool) $fila->nota_venta_id => route('ventas.notas.pdf', $fila->origen_id),
                    (bool) $fila->nota_compra_id => route('compras.notas.pdf', $fila->origen_id),
                    default => null,
                },
                'tipo' => 'Nota de Crédito/Débito',
            ],
            default => null,
        };
    }

    /**
     * KPIs de valorización (misma fórmula que ProductoController::estadisticas()),
     * acotados a los productos que matchean los filtros de producto vigentes
     * (proveedor, tipo de producto, producto puntual, estado) y al depósito — no a los
     * filtros propios del histórico de movimientos (usuario/operación/fechas).
     *
     * @return array{unidades_en_stock:float, costo_total:float, valor_venta_total:float}
     */
    private function estadisticas(Request $request): array
    {
        $productos = Producto::query();

        if ($request->filled('proveedor_id')) {
            $productos->where('proveedor_id', $request->input('proveedor_id'));
        }
        if ($request->filled('tipo_producto_id')) {
            $productos->where('tipo_producto_id', $request->input('tipo_producto_id'));
        }
        if ($request->filled('producto_id')) {
            $productos->where('id', $request->input('producto_id'));
        }
        $estado = $request->input('estado', 'todos');
        if ($estado === 'activos') {
            $productos->where('activo', true);
        } elseif ($estado === 'inactivos') {
            $productos->where('activo', false);
        }

        $ids = $productos->pluck('id');

        $valorizacion = DB::table('stocks')
            ->join('productos', 'productos.id', '=', 'stocks.producto_id')
            ->whereIn('stocks.producto_id', $ids)
            ->when($request->filled('deposito_id'), fn ($q) => $q->where('stocks.deposito_id', $request->input('deposito_id')))
            ->selectRaw('COALESCE(SUM(stocks.cantidad), 0) as unidades_en_stock')
            ->selectRaw('COALESCE(SUM(stocks.cantidad * productos.costo), 0) as costo_total')
            ->selectRaw('COALESCE(SUM(stocks.cantidad * productos.precio_venta), 0) as valor_venta_total')
            ->first();

        return [
            'unidades_en_stock' => (float) $valorizacion->unidades_en_stock,
            'costo_total' => (float) $valorizacion->costo_total,
            'valor_venta_total' => (float) $valorizacion->valor_venta_total,
        ];
    }
}
