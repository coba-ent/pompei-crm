{{-- Modal compartido de alta/edición de Planificaciones (spec 107). Fecha con data-fecha-ar
     (CLAUDE.md regla 6), técnico/transportista/responsable/ventas con Select2 dropdownParent al
     modal (CLAUDE.md regla 5). --}}
<div class="modal fade" id="modal-planificacion" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-planificacion-titulo">Nueva Planificación</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <form id="form-planificacion">
                    <input type="hidden" id="pl-id">
                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label">Tipo</label>
                            <select id="pl-tipo" class="form-select" required>
                                <option value="instalacion">Instalación</option>
                                <option value="envio">Envío</option>
                                <option value="otro">Otro</option>
                            </select>
                            <div class="invalid-feedback" data-field="tipo"></div>
                        </div>
                        {{-- Spec 120: rango de fechas. Fecha hasta opcional (vacía = un día). --}}
                        <div class="col-md-4">
                            <label class="form-label">Fecha desde</label>
                            <input type="text" class="form-control" id="pl-fecha" data-fecha-ar data-fecha="">
                            <div class="invalid-feedback" data-field="fecha"></div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Fecha hasta <span class="text-muted small">(opcional)</span></label>
                            <input type="text" class="form-control" id="pl-fecha-hasta" data-fecha-ar data-fecha="">
                            <div class="invalid-feedback" data-field="fecha_hasta"></div>
                        </div>
                    </div>

                    {{-- Spec 120: horario desde/hasta o "Todo el día" (marcada oculta las horas).
                         Horas en texto HH:MM 24 h y NO `type="time"`: el nativo se dibuja con el
                         locale del navegador y mostraba a.m./p.m. (mismo problema de fondo que la
                         regla 6 de fechas). `normalizarHora()` acepta "9", "930" o "9:30". --}}
                    <div class="row g-2 mb-2 align-items-end">
                        <div class="col-md-4">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" id="pl-todo-el-dia" checked>
                                <label class="form-check-label" for="pl-todo-el-dia">Todo el día</label>
                            </div>
                        </div>
                        <div class="col-md-4 pl-horas">
                            <label class="form-label">Hora desde</label>
                            <input type="text" class="form-control" id="pl-hora" inputmode="numeric"
                                   maxlength="5" placeholder="HH:MM (ej. 09:00)" autocomplete="off">
                            <div class="invalid-feedback" data-field="hora"></div>
                        </div>
                        <div class="col-md-4 pl-horas">
                            <label class="form-label">Hora hasta <span class="text-muted small">(opcional)</span></label>
                            <input type="text" class="form-control" id="pl-hora-hasta" inputmode="numeric"
                                   maxlength="5" placeholder="HH:MM (ej. 13:00)" autocomplete="off">
                            <div class="invalid-feedback" data-field="hora_hasta"></div>
                        </div>
                    </div>

                    <div class="row g-2 mb-2" id="pl-estado-wrap" style="display:none;">
                        <div class="col-md-4">
                            <label class="form-label">Estado</label>
                            <select id="pl-estado" class="form-select">
                                <option value="pendiente">Pendiente</option>
                                <option value="realizada">Realizada</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-6" id="pl-tecnico-wrap">
                            <label class="form-label d-flex align-items-center gap-1">
                                <span class="flex-grow-1">Técnico</span>
                                @can('tecnicos.editar')
                                    <a href="#" id="btn-renombrar-tecnico" class="text-primary d-none" title="Renombrar"><i class="fas fa-pencil-alt"></i></a>
                                @endcan
                                @can('tecnicos.eliminar')
                                    <a href="#" id="btn-eliminar-tecnico" class="text-danger d-none" title="Eliminar"><i class="fas fa-trash-alt"></i></a>
                                @endcan
                            </label>
                            <select id="pl-tecnico" class="form-select"></select>
                            <div class="invalid-feedback" data-field="tecnico_id"></div>
                        </div>
                        <div class="col-md-6" id="pl-transportista-wrap">
                            <label class="form-label d-flex align-items-center gap-1">
                                <span class="flex-grow-1">Transportista</span>
                                <a href="#" id="btn-renombrar-transportista" class="text-primary d-none" title="Renombrar"><i class="fas fa-pencil-alt"></i></a>
                                <a href="#" id="btn-eliminar-transportista" class="text-danger d-none" title="Eliminar"><i class="fas fa-trash-alt"></i></a>
                            </label>
                            <select id="pl-transportista" class="form-select"></select>
                            <div class="invalid-feedback" data-field="transportista_id"></div>
                        </div>
                    </div>

                    {{-- Spec 120: trabajos a realizar (sólo Instalación y Otro). Selección múltiple:
                         "＋ Crear…" en el buscador y "Editar lista" para renombrar/eliminar (con
                         varios elegidos, un lápiz junto a la etiqueta no sabría sobre cuál actuar). --}}
                    <div class="mb-2" id="pl-trabajos-wrap">
                        <label class="form-label d-flex align-items-center gap-1">
                            <span class="flex-grow-1">Trabajos a realizar</span>
                            <a href="#" id="btn-editar-lista-trabajos" class="small d-none"><i class="fas fa-list me-1"></i>Editar lista</a>
                        </label>
                        <select id="pl-trabajos" class="form-select" multiple></select>
                        <div class="invalid-feedback" data-field="trabajo_ids"></div>
                        {{-- Spec 122: aviso cuando se tildaron solos los trabajos de la venta. --}}
                        <div class="form-text text-success d-none" id="pl-trabajos-sugeridos"><i class="fas fa-magic me-1"></i>Tildados según la venta</div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label d-flex align-items-center gap-1">
                            <span class="flex-grow-1">Responsable</span>
                            <a href="#" id="btn-renombrar-responsable" class="text-primary d-none" title="Renombrar"><i class="fas fa-pencil-alt"></i></a>
                            <a href="#" id="btn-eliminar-responsable" class="text-danger d-none" title="Eliminar"><i class="fas fa-trash-alt"></i></a>
                        </label>
                        <select id="pl-responsable" class="form-select"></select>
                        <div class="invalid-feedback" data-field="responsable_id"></div>
                    </div>

                    <div class="mb-2" id="pl-ventas-wrap">
                        <label class="form-label">Ventas asociadas</label>
                        <select id="pl-ventas" class="form-select" multiple></select>
                        <div class="invalid-feedback" data-field="venta_ids"></div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Dirección</label>
                        <textarea class="form-control" id="pl-direccion" rows="2" maxlength="255"></textarea>
                        <div class="invalid-feedback" data-field="direccion"></div>
                    </div>

                    <div class="mb-1">
                        <label class="form-label">Notas</label>
                        <textarea class="form-control" id="pl-notas" rows="2"></textarea>
                        <div class="invalid-feedback" data-field="notas"></div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" id="btn-guardar-planificacion">Guardar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-eliminar-planificacion" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-eliminar-planificacion-titulo">Eliminar planificación</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="modal-eliminar-planificacion-texto">
                ¿Confirmás que querés eliminar esta planificación? Esta acción no se puede deshacer
                y no afecta las ventas asociadas.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Volver</button>
                <button type="button" class="btn btn-danger" id="btn-confirmar-eliminar-planificacion">Eliminar</button>
            </div>
        </div>
    </div>
</div>

{{-- Select gestionable de Técnico/Transportista (mismo patrón que Vendedor en Venta/Presupuesto,
     spec 020): un solo modal de crear/renombrar reutilizado por ambos catálogos, distinguidos por
     `data-catalogo` ("tecnico"/"transportista"), más un modal de confirmación de borrado compartido. --}}
<div class="modal fade" id="modal-nuevo-catalogo-planificacion" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-nuevo-catalogo-planificacion-titulo">Crear</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <label class="form-label">Nombre</label>
                <input type="text" class="form-control" id="nuevo-catalogo-planificacion-nombre">
                <div class="invalid-feedback d-block" id="nuevo-catalogo-planificacion-error"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btn-guardar-catalogo-planificacion">Crear</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-eliminar-catalogo-planificacion" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-eliminar-catalogo-planificacion-titulo">Eliminar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                ¿Confirmás que querés eliminar <strong id="eliminar-catalogo-planificacion-nombre"></strong>?
                Esta acción no se puede deshacer.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="btn-confirmar-eliminar-catalogo-planificacion">Eliminar</button>
            </div>
        </div>
    </div>
</div>

{{-- "Editar lista" de Trabajos a realizar (spec 120): modal apilado sobre el de planificación,
     con renombrar/eliminar por fila. La tabla se arma en planificaciones.js. --}}
<div class="modal fade" id="modal-trabajos-lista" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Trabajos a realizar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-2">Renombrar un trabajo lo cambia en todas las planificaciones que lo usan.
                    Un trabajo en uso no se puede eliminar. Con el <b>producto</b> vinculado, el trabajo se tilda solo
                    al agendar desde una venta que tiene ese producto, y se precarga su <b>técnico</b>.</p>
                <ul class="list-group" id="trabajos-lista"></ul>
                <div class="text-muted small fst-italic" id="trabajos-lista-vacia" style="display:none;">No hay trabajos cargados.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

{{-- Menú flotante "Editar / Ver" (spec 108): dropdown de Bootstrap sin botón fijo en el DOM,
     posicionado en el punto del click sobre el evento del Calendario (ver calendario.js). --}}
<ul class="dropdown-menu" id="menu-evento-planificacion" style="display:none;">
    <li><a class="dropdown-item" href="#" id="menu-evento-editar"><i class="fas fa-pencil-alt me-2"></i>Editar</a></li>
    <li><a class="dropdown-item" href="#" id="menu-evento-ver"><i class="fas fa-eye me-2"></i>Ver</a></li>
</ul>

{{-- Modal "Ver" (spec 108): sólo lectura, con toda la info de la Planificación y de las Ventas
     asociadas. Diseño en tarjetas con iconografía, distinto del formulario de edición a propósito
     — es para leer de un vistazo, no para completar campos. --}}
<div class="modal fade" id="modal-ver-planificacion" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <div>
                    <span class="badge rounded-pill px-3 py-2 mb-1" id="vp-tipo-badge">Tipo</span>
                    <h5 class="modal-title mt-2" id="vp-titulo">Planificación</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body pt-2">
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 h-100" style="background:var(--bs-tertiary-bg,#f4f6f9);">
                            <div class="text-muted small">Fecha</div>
                            <div class="fw-semibold fs-6" id="vp-fecha">-</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 h-100" style="background:var(--bs-tertiary-bg,#f4f6f9);">
                            <div class="text-muted small">Estado</div>
                            <div class="fw-semibold fs-6" id="vp-estado">-</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 h-100" style="background:var(--bs-tertiary-bg,#f4f6f9);">
                            <div class="text-muted small">Responsable</div>
                            <div class="fw-semibold fs-6" id="vp-responsable">Sin responsable</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3" id="vp-asignado-wrap">
                    <div class="col-12">
                        <div class="d-flex align-items-start gap-2 p-3 rounded-3 border">
                            <i class="fas fa-user-hard-hat fs-4 text-primary" id="vp-asignado-icono"></i>
                            <div class="flex-grow-1">
                                <div class="text-muted small" id="vp-asignado-tipo">Técnico</div>
                                <div class="fw-semibold" id="vp-asignado-nombre">Sin asignar</div>
                                <div class="text-muted small" id="vp-asignado-extra"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-3" id="vp-trabajos-wrap">
                    <div class="text-muted small mb-1"><i class="fas fa-tasks me-1"></i>Trabajos a realizar</div>
                    <div id="vp-trabajos"></div>
                </div>

                <div class="mb-3" id="vp-direccion-wrap">
                    <div class="text-muted small"><i class="fas fa-map-marker-alt me-1"></i>Dirección</div>
                    <div id="vp-direccion">-</div>
                </div>

                <div class="mb-3" id="vp-notas-wrap">
                    <div class="text-muted small"><i class="fas fa-sticky-note me-1"></i>Notas</div>
                    <div id="vp-notas" style="white-space:pre-wrap;">-</div>
                </div>

                <div class="mb-2">
                    <div class="text-muted small mb-2"><i class="fas fa-file-invoice-dollar me-1"></i>Ventas asociadas</div>
                    <div id="vp-ventas-lista" class="list-group"></div>
                    <div class="text-muted small fst-italic" id="vp-sin-ventas" style="display:none;">
                        No tiene ventas asociadas — es un evento suelto.
                    </div>
                </div>

                <div class="text-muted small border-top pt-2 mt-3" id="vp-metadata">
                    Creada el - por -
                </div>
            </div>
            <div class="modal-footer">
                {{-- Acciones rápidas de estado (Marcar como enviado/instalado, Cancelar, Volver a
                     pendiente) según tipo y estado, armadas en planificaciones.js verDetalle(). --}}
                <div class="me-auto d-flex flex-wrap gap-2" id="vp-acciones-estado"></div>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" id="btn-ver-a-editar">
                    <i class="fas fa-pencil-alt me-1"></i>Editar
                </button>
            </div>
        </div>
    </div>
</div>
