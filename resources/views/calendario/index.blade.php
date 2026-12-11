{{-- Calendario de Planificaciones (spec 108): grilla FullCalendar sobre las Planificaciones de la
     spec 107. Reutiliza el modal de alta/edición de la 107 vía `window.AppPlanificaciones`
     (CLAUDE.md reglas 2, 3, 5, 6). No hay tabla: la regla de DataTables no aplica a este tipo de
     pantalla (ver plan.md, nota sobre la regla 1). --}}
@extends('layouts.default')

@section('content')
<div class="content-body">
    <div class="container-fluid">
        <div class="row align-items-center mb-3">
            {{-- 11/12/2026: el título ocupa poco; con col-sm-6/6 los 4 botones no entraban en pantallas
                 chicas y "Nueva Planificación" se montaba sobre los de arriba. Título angosto, botones con
                 el resto del ancho y, si igual no entran, bajan de renglón con separación (gap). --}}
            <div class="col-md-3 col-lg-2">
                <h4 class="mb-0">Calendario</h4>
            </div>
            <div class="col-md-9 col-lg-10 d-flex flex-wrap justify-content-md-end gap-2 mt-2 mt-md-0">
                {{-- Filtros plegables (05/12/2026, pedido del usuario): ocultos por defecto para no
                     robarle alto a la grilla. El contador avisa que hay filtros aplicados aunque el
                     panel esté cerrado. --}}
                <button type="button" class="btn btn-outline-primary" id="btn-calendario-filtros"
                        data-bs-toggle="collapse" data-bs-target="#calendario-filtros" aria-expanded="false" aria-controls="calendario-filtros">
                    <i class="fas fa-filter me-1"></i> Filtros
                    <span class="badge bg-danger ms-1 d-none" id="calendario-filtros-cuenta">0</span>
                </button>
                @can('planificaciones.crear')
                    {{-- Spec 123: bloqueos de agenda (feriados, días sin trabajo). --}}
                    <button type="button" class="btn btn-outline-danger" id="btn-calendario-bloquear">
                        <i class="fas fa-ban me-1"></i> Bloquear días
                    </button>
                    <button type="button" class="btn btn-outline-danger" id="btn-calendario-feriados">
                        <i class="fas fa-flag me-1"></i> Cargar feriados
                    </button>
                    <button type="button" class="btn btn-primary" id="btn-calendario-nueva-planificacion">
                        <i class="fas fa-plus me-1"></i> Nueva Planificación
                    </button>
                @endcan
            </div>
        </div>

        {{-- Panel de filtros (US3, FR-016 a FR-018): tipo/estado/técnico/transportista, todos con
             Select2 (CLAUDE.md regla 5). Se mantienen al navegar de período y al cambiar de vista
             porque viven en JS, no se recargan con la grilla. --}}
        <div class="card mb-3 collapse" id="calendario-filtros">
            <div class="card-body">
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Tipo</label>
                        <select id="cal-f-tipo" class="form-select" multiple>
                            <option value="instalacion">Instalación</option>
                            <option value="envio">Envío</option>
                            <option value="otro">Otro</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Estado</label>
                        <select id="cal-f-estado" class="form-select" multiple>
                            <option value="pendiente">Pendiente</option>
                            <option value="realizada">Realizada</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Técnico</label>
                        <select id="cal-f-tecnico" class="form-select" multiple></select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Transportista</label>
                        <select id="cal-f-transportista" class="form-select" multiple></select>
                    </div>
                    <div class="col-md-1">
                        <button type="button" class="btn btn-light w-100" id="cal-f-limpiar" title="Quitar todos los filtros">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                {{-- Referencia de colores (05/12/2026): con usuarios mayores, el color solo no
                     alcanza; la leyenda deja explícito qué es cada uno. --}}
                <div class="d-flex flex-wrap gap-3 mb-3 small fw-semibold" id="calendario-leyenda">
                    <span><span class="d-inline-block rounded me-1 align-middle" style="width:14px;height:14px;background:#0f766e;"></span>Instalación</span>
                    <span><span class="d-inline-block rounded me-1 align-middle" style="width:14px;height:14px;background:#a16207;"></span>Envío</span>
                    <span><span class="d-inline-block rounded me-1 align-middle" style="width:14px;height:14px;background:#6d28d9;"></span>Otro</span>
                    <span><span class="d-inline-block rounded me-1 align-middle" style="width:14px;height:14px;background:#dc2626;"></span>Todo el día (cualquier tipo)</span>
                    <span class="text-body">✓ = Enviado / Instalado / Realizado</span>
                    {{-- Spec 123 --}}
                    <span><span class="d-inline-block rounded me-1 align-middle" style="width:14px;height:14px;background:#fecaca;border:1px solid #dc2626;"></span>Bloqueado (feriado, sin trabajo)</span>
                    <span><span class="d-inline-block rounded me-1 align-middle" style="width:14px;height:14px;background:#e5e7eb;border:1px solid #9ca3af;"></span>Fuera del horario de trabajo (vista Semana/Día)</span>
                </div>
                <div class="position-relative">
                    <div id="calendario-grilla"></div>
                    <div id="calendario-cargando" class="d-none position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center"
                         style="background:rgba(255,255,255,.75);z-index:5;border-radius:.375rem;">
                        <div class="d-flex align-items-center gap-2 bg-white border rounded-3 shadow px-4 py-3 fs-5 fw-semibold text-dark">
                            <span class="spinner-border text-primary" role="status" aria-hidden="true"></span>
                            Cargando planificaciones…
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal reutilizado de la spec 107 (FR-026): mismo formulario, mismas reglas, mismo endpoint. --}}
@include('planificaciones._modal')

{{-- Spec 123: alta/edición de un bloqueo de agenda. --}}
<div class="modal fade" id="modal-bloqueo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-bloqueo-titulo">Bloquear días</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <form id="form-bloqueo">
                    <input type="hidden" id="bq-id">
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Fecha desde</label>
                            <input type="text" class="form-control" id="bq-fecha-desde" data-fecha-ar data-fecha="">
                            <div class="invalid-feedback" data-field="fecha_desde"></div>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Fecha hasta <span class="text-muted small">(opcional)</span></label>
                            <input type="text" class="form-control" id="bq-fecha-hasta" data-fecha-ar data-fecha="">
                            <div class="invalid-feedback" data-field="fecha_hasta"></div>
                        </div>
                    </div>
                    <div class="row g-2 mb-2 align-items-end">
                        <div class="col-4">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" id="bq-todo-el-dia" checked>
                                <label class="form-check-label" for="bq-todo-el-dia">Todo el día</label>
                            </div>
                        </div>
                        <div class="col-4 bq-horas">
                            <label class="form-label">Hora desde</label>
                            <input type="text" class="form-control" id="bq-hora-desde" inputmode="numeric" maxlength="5" placeholder="HH:MM" autocomplete="off">
                            <div class="invalid-feedback" data-field="hora_desde"></div>
                        </div>
                        <div class="col-4 bq-horas">
                            <label class="form-label">Hora hasta</label>
                            <input type="text" class="form-control" id="bq-hora-hasta" inputmode="numeric" maxlength="5" placeholder="HH:MM" autocomplete="off">
                            <div class="invalid-feedback" data-field="hora_hasta"></div>
                        </div>
                    </div>
                    <div class="mb-1">
                        <label class="form-label">Motivo</label>
                        <input type="text" class="form-control" id="bq-motivo" maxlength="255" placeholder="Ej. Navidad, Víspera, Vacaciones">
                        <div class="invalid-feedback" data-field="motivo"></div>
                    </div>
                    <p class="text-muted small mb-0 mt-2">Mientras esté bloqueado, no se puede agendar ahí. Las planificaciones que ya estaban no se tocan.</p>
                </form>
            </div>
            <div class="modal-footer">
                @can('planificaciones.eliminar')
                    <button type="button" class="btn btn-outline-danger me-auto d-none" id="btn-bloqueo-eliminar"><i class="fas fa-trash-alt me-1"></i>Eliminar bloqueo</button>
                @endcan
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                @can('planificaciones.crear')
                    <button type="button" class="btn btn-primary" id="btn-bloqueo-guardar">Guardar</button>
                @endcan
            </div>
        </div>
    </div>
</div>

{{-- Spec 123: elegir entre varios bloqueos del mismo día. --}}
<div class="modal fade" id="modal-bloqueos-dia" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Día bloqueado</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body"><div class="list-group" id="bloqueos-dia-lista"></div></div>
        </div>
    </div>
</div>

{{-- Spec 123: feriados nacionales del año (API pública ArgentinaDatos, vía el servidor). --}}
<div class="modal fade" id="modal-feriados" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Cargar feriados nacionales</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-end gap-2 mb-3">
                    <div>
                        <label class="form-label">Año</label>
                        <input type="text" class="form-control" id="feriados-anio" inputmode="numeric" maxlength="4" style="width:110px;">
                    </div>
                    <button type="button" class="btn btn-outline-primary" id="btn-feriados-buscar"><i class="fas fa-search me-1"></i>Ver feriados</button>
                </div>
                <p class="text-muted small">Los "puente turístico" vienen desmarcados (cada negocio decide si trabaja). Los días que ya están bloqueados no se vuelven a cargar.</p>
                <div id="feriados-cargando" class="text-muted d-none">Buscando…</div>
                <table class="table table-sm align-middle d-none" id="feriados-tabla">
                    <thead><tr><th style="width:36px;"><input type="checkbox" class="form-check-input" id="feriados-todos"></th><th>Fecha</th><th>Feriado</th><th>Tipo</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-danger" id="btn-feriados-cargar" disabled>Cargar seleccionados</button>
            </div>
        </div>
    </div>
</div>

@section('local-js')
<script>
    window.PlanificacionesConfig = {
        rutas: {
            data: "{{ route('planificaciones.data') }}",
            store: "{{ route('planificaciones.store') }}",
            base: "{{ url('planificaciones') }}",
            opcionesVentas: "{{ route('planificaciones.opcionesVentas') }}",
            tecnicosOpciones: "{{ route('tecnicos.opciones') }}",
            tecnicosStore: "{{ route('tecnicos.store') }}",
            tecnicosUpdateBase: "{{ url('tecnicos') }}",
            tecnicosDestroyBase: "{{ url('tecnicos') }}",
            transportistasOpciones: "{{ route('transportistas.opciones') }}",
            transportistasStore: "{{ route('transportistas.store') }}",
            transportistasUpdateBase: "{{ url('transportistas') }}",
            transportistasDestroyBase: "{{ url('transportistas') }}",
            responsablesOpciones: "{{ route('responsables.opciones') }}",
            responsablesStore: "{{ route('responsables.store') }}",
            responsablesBase: "{{ url('responsables') }}",
            // Spec 120: catálogo de Trabajos a realizar.
            trabajosOpciones: "{{ route('planificaciones.trabajos.opciones') }}",
            trabajosStore: "{{ route('planificaciones.trabajos.store') }}",
            trabajosBase: "{{ url('planificaciones/trabajos') }}",
            // Spec 122: trabajos sugeridos desde la venta y buscador de productos de "Editar lista".
            trabajosSugeridos: "{{ route('planificaciones.trabajos.sugeridos') }}",
            productosOpciones: "{{ route('productos.opciones') }}",
        },
        permisos: {
            trabajosGestionar: @json(auth()->user()->tienePermiso('planificaciones.crear')),
            tecnicosCrear: @json(auth()->user()->tienePermiso('tecnicos.crear')),
            tecnicosEditar: @json(auth()->user()->tienePermiso('tecnicos.editar')),
            tecnicosEliminar: @json(auth()->user()->tienePermiso('tecnicos.eliminar')),
        },
        ventaId: null,
        clienteDomicilio: null,
    };
    window.CalendarioConfig = {
        rutas: {
            eventos: "{{ route('calendario.eventos') }}",
            // Spec 123
            bloqueos: "{{ route('calendario.bloqueos.eventos') }}",
            bloqueosStore: "{{ route('calendario.bloqueos.store') }}",
            bloqueosBase: "{{ url('calendario/bloqueos') }}",
            feriados: "{{ route('calendario.feriados') }}",
            feriadosCargar: "{{ route('calendario.bloqueos.feriados') }}",
        },
        // Spec 123: horario de trabajo (sombrea lo que queda afuera en Semana/Día).
        businessHours: @json($businessHours ?? []),
        permisos: {
            crear: @json(auth()->user()->tienePermiso('planificaciones.crear')),
            eliminar: @json(auth()->user()->tienePermiso('planificaciones.eliminar')),
        },
    };
</script>
@vite(['resources/js/planificaciones.js', 'resources/js/calendario.js'])
@endsection
@endsection
