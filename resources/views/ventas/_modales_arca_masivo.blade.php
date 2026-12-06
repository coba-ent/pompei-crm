{{-- Modales del envío MASIVO a ARCA (spec 109) — sólo listado de Ventas.
     Separados de _modales_arca.blade.php (envío individual, spec 040) a propósito: comparten el
     dominio pero no el flujo (acá hay clasificación previa, progreso por tandas y reintento). --}}

{{-- 1) Confirmación: TODAS las ventas que se van a enviar, una por una, y las que se omiten con el
     motivo (FR-012/FR-013). El usuario tiene que poder ver esto ANTES de una operación irreversible
     ante el fisco. --}}
<div class="modal fade" id="modal-confirmar-arca-masivo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-file-invoice-dollar me-2 text-warning"></i>Enviar Ventas a ARCA</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div id="masivo-arca-resumen" class="mb-3"></div>

                <div id="masivo-arca-enviables-cont" class="d-none mb-3">
                    <p class="mb-1 fw-semibold text-success" id="masivo-arca-enviables-titulo"></p>
                    <div class="table-responsive border rounded" style="max-height: 280px; overflow-y: auto;">
                        <table class="table table-sm table-striped mb-0">
                            <thead class="table-light" style="position: sticky; top: 0;">
                                <tr><th>Id</th><th>N° Venta</th><th>Emisión</th><th>Cliente</th><th class="text-end">Total</th><th>Comprobante</th></tr>
                            </thead>
                            <tbody id="masivo-arca-enviables"></tbody>
                        </table>
                    </div>
                </div>

                <div id="masivo-arca-omitidas-cont" class="d-none mb-3">
                    <p class="mb-1 fw-semibold text-secondary" id="masivo-arca-omitidas-titulo"></p>
                    <div class="table-responsive border rounded" style="max-height: 200px; overflow-y: auto;">
                        <table class="table table-sm mb-0">
                            <thead class="table-light" style="position: sticky; top: 0;">
                                <tr><th>Id</th><th>N° Venta</th><th>Emisión</th><th>Cliente</th><th class="text-end">Total</th><th>Motivo</th></tr>
                            </thead>
                            <tbody id="masivo-arca-omitidas"></tbody>
                        </table>
                    </div>
                </div>

                <div class="alert alert-warning mb-0" id="masivo-arca-advertencia">
                    <i class="fas fa-triangle-exclamation me-1"></i>
                    <strong>La emisión es irreversible.</strong> Cada comprobante que obtenga CAE queda
                    declarado ante ARCA y sólo puede corregirse con una Nota de Crédito. Se envían de a
                    una, en el orden de la lista (por fecha de emisión), y vas a ver el resultado de cada venta.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-warning" id="btn-confirmar-arca-masivo">
                    <i class="fas fa-paper-plane me-1"></i>Enviar a ARCA
                </button>
            </div>
        </div>
    </div>
</div>

{{-- 2) Progreso + resultado por Venta (FR-017..FR-022). Todas las ventas del lote aparecen desde
     el arranque "En cola" y cada fila cambia a su desenlace en el lugar. Persistente: no se cierra
     solo, y mientras corre no se puede cerrar con Escape ni clic afuera (`data-bs-backdrop="static"`). --}}
<div class="modal fade" id="modal-progreso-arca-masivo" tabindex="-1" aria-hidden="true"
     data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-file-invoice-dollar me-2 text-warning"></i>Envío a ARCA</h5>
                <button type="button" class="btn-close d-none" id="btn-cerrar-progreso-arca"
                        data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-center mb-1 flex-wrap gap-2">
                    <span class="fw-semibold" id="masivo-arca-progreso-texto">Preparando el envío…</span>
                    <span class="text-muted small" id="masivo-arca-progreso-contador"></span>
                </div>
                <div class="progress mb-3" style="height: 18px;">
                    <div class="progress-bar progress-bar-striped progress-bar-animated bg-warning text-dark fw-semibold"
                         id="masivo-arca-progreso-barra" role="progressbar" style="width: 0%"></div>
                </div>

                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge bg-success fs-6"><i class="fas fa-check me-1"></i>Emitidas: <span id="masivo-arca-cont-aprobadas">0</span></span>
                    <span class="badge bg-danger fs-6"><i class="fas fa-xmark me-1"></i>Rechazadas: <span id="masivo-arca-cont-rechazadas">0</span></span>
                    <span class="badge bg-warning text-dark fs-6"><i class="fas fa-pause me-1"></i>Sin enviar: <span id="masivo-arca-cont-no-enviadas">0</span></span>
                    <span class="badge bg-light text-dark border fs-6"><i class="fas fa-hourglass-half me-1"></i>En cola: <span id="masivo-arca-cont-cola">0</span></span>
                </div>

                <div id="masivo-arca-corte" class="alert alert-danger d-none"></div>

                <div class="btn-group btn-group-sm mb-2 d-none" id="masivo-arca-filtros" role="group" aria-label="Filtrar resultados">
                    <button type="button" class="btn btn-outline-secondary active" data-filtro="todas">Todas</button>
                    <button type="button" class="btn btn-outline-success" data-filtro="aprobado">Emitidas</button>
                    <button type="button" class="btn btn-outline-danger" data-filtro="rechazado">Rechazadas</button>
                    <button type="button" class="btn btn-outline-warning" data-filtro="no_enviada">Sin enviar</button>
                </div>

                <div class="table-responsive border rounded" style="max-height: 360px; overflow-y: auto;">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
                            <tr><th>Id</th><th>N° Venta</th><th>Emisión</th><th>Cliente</th><th class="text-end">Total</th><th style="min-width: 260px;">Resultado</th></tr>
                        </thead>
                        <tbody id="masivo-arca-resultados"></tbody>
                    </table>
                </div>

                <div id="masivo-arca-resumen-final" class="alert mt-3 mb-0 d-none"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-warning d-none" id="btn-reintentar-arca-masivo">
                    <i class="fas fa-rotate-right me-1"></i>Reintentar las no emitidas
                </button>
                <button type="button" class="btn btn-light d-none" id="btn-cerrar-arca-masivo" data-bs-dismiss="modal">
                    Cerrar
                </button>
            </div>
        </div>
    </div>
</div>
