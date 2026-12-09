@extends('layouts.default')

@section('content')
<div class="content-body">
    <div class="container-fluid">

        <div class="row align-items-center mb-4">
            <div class="col-sm-6 mb-2">
                <h4 class="mb-0 text-primary fw-bold">Tiendanube</h4>
                <p class="text-muted mb-0">Órdenes de venta sincronizadas desde tu tienda de Tiendanube.</p>
            </div>
            <div class="col-sm-6 mb-2 text-sm-end">
                @if (Route::has('ingresos.tiendanube.vinculaciones.index'))
                    <a href="{{ route('ingresos.tiendanube.vinculaciones.index') }}" class="btn btn-outline-primary me-1">
                        <i class="fas fa-link me-1"></i> Vinculaciones
                    </a>
                @endif
                {{-- "Sincronizar stock ahora" oculto (15/10/2026): la Sincronización forzada de
                     Vinculaciones ya empuja todo el stock y el precio, y el cron corre solo.
                     El endpoint y el handler JS siguen; volver a mostrarlo = reponer el botón. --}}
                <button type="button" class="btn btn-outline-primary me-1" id="btn-sincronizar-tn"
                    title="Trae ya las órdenes nuevas, sin esperar la corrida automática">
                    <i class="fas fa-download me-1"></i> Traer órdenes ahora
                </button>
                <button type="button" class="btn btn-primary" id="btn-transformar-todas-en-venta-tn">
                    <i class="fas fa-file-invoice-dollar me-1"></i> Transformar todas en Venta
                </button>
            </div>
        </div>

        @unless ($conectada ?? true)
            <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-2">
                <span><i class="fas fa-plug me-1"></i> La cuenta de Tiendanube no está conectada: no se traen órdenes nuevas ni se sincroniza stock.</span>
                @if (auth()->user()?->esAdmin())
                    <a href="{{ route('configuracion.index', ['tab' => 'tiendanube']) }}" class="btn btn-sm btn-outline-warning">Configurar</a>
                @endif
            </div>
        @endunless

        <div class="card">
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
                    <button type="button" class="btn btn-info" data-bs-toggle="collapse" data-bs-target="#panel-filtros-tn">
                        <i class="fas fa-filter me-1"></i> Filtros
                    </button>
                    <span id="dt-buttons-tn-ordenes"></span>
                </div>

                <div class="collapse mb-3" id="panel-filtros-tn">
                    <div class="border rounded p-3">
                        <div class="row g-2">
                            <div class="col-md-4">
                                <label class="form-label">Estado de conversión</label>
                                <select id="filtro-estado-conversion" class="form-select">
                                    <option value="">Todos</option>
                                    <option value="pendiente_pago">Pendiente de pago</option>
                                    <option value="lista">Lista para convertir</option>
                                    <option value="requiere_atencion">Requiere atención</option>
                                    <option value="convertida">Convertida</option>
                                    <option value="cancelada">Cancelada</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Desde</label>
                                <input type="text" id="filtro-desde" class="form-control" data-fecha-ar>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Hasta</label>
                                <input type="text" id="filtro-hasta" class="form-control" data-fecha-ar>
                            </div>
                            <div class="col-12 text-end">
                                <button type="button" class="btn btn-light" id="btn-limpiar-filtros-tn">Limpiar</button>
                                <button type="button" class="btn btn-primary" id="btn-aplicar-filtros-tn">
                                    <i class="fas fa-search me-1"></i> Buscar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table id="tabla-tn-ordenes" class="table table-hover display nowrap" style="width:100%">
                        <thead>
                            <tr>
                                <th>Acciones</th>
                                <th>Orden</th>
                                <th>Fecha</th>
                                <th>Comprador</th>
                                <th>Productos</th>
                                <th>Total</th>
                                <th>Envío</th>
                                <th>Estado de conversión</th>
                                <th>Motivo</th>
                                <th>Venta</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

<div class="modal fade" id="modal-detalle-orden-tn" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detalle de la orden</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="modal-detalle-orden-tn-body">
                Cargando…
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-resultado-transformar-venta-tn" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Resultado de la transformación en Venta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="resultado-transformar-venta-tn-body"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('local-js')
<script>
    window.TiendanubeVentasConfig = {
        rutas: {
            datatable: @json(route('ingresos.tiendanube.datatable')),
            sincronizar: @json(route('ingresos.tiendanube.sincronizar')),
            sincronizarStock: @json(route('ingresos.tiendanube.sincronizarStock')),
            transformarTodasEnVenta: @json(route('ingresos.tiendanube.transformarTodasEnVenta')),
            show: @json(url('ingresos/tiendanube')),
            ventaShow: @json(url('ventas')),
            vinculaciones: @json(Route::has('ingresos.tiendanube.vinculaciones.index') ? route('ingresos.tiendanube.vinculaciones.index') : null),
        },
    };
</script>
@vite(['resources/js/tiendanube-ventas.js'])
@endsection
