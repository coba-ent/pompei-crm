{{-- Spec 118 — modal compartido "Programar seguimiento" de un presupuesto. Lo maneja
     resources/js/seguimiento-programar.js; los botones sólo declaran `.js-seguimiento-programar` + data-id. --}}
<div class="modal fade" id="modal-seguimiento-programar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="far fa-clock text-primary me-1"></i> Programar seguimiento — <span id="seg-prog-documento"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="text-center py-4" id="seg-prog-cargando"><span class="spinner-border spinner-border-sm me-1"></span> Cargando…</div>

                <div class="alert alert-warning d-none" id="seg-prog-aviso"></div>

                {{-- Ya hay uno programado: se ofrece cambiar la fecha o cancelarlo, no duplicarlo (FR-011). --}}
                <div class="alert alert-info d-none" id="seg-prog-existente">
                    <div class="mb-2"><i class="far fa-clock me-1"></i> Ya tiene un seguimiento programado para el <strong id="seg-prog-existente-fecha"></strong> al <strong id="seg-prog-existente-tel"></strong> <span class="text-muted small" id="seg-prog-existente-quien"></span>.</div>
                    <div class="row g-2 align-items-end">
                        <div class="col-auto">
                            <label class="form-label small mb-1">Nueva fecha</label>
                            <input type="text" class="form-control form-control-sm" id="seg-prog-existente-dia" data-fecha-ar autocomplete="off" style="width:120px">
                        </div>
                        <div class="col-auto">
                            <label class="form-label small mb-1">Hora</label>
                            <input type="time" class="form-control form-control-sm" id="seg-prog-existente-hora" value="10:00">
                        </div>
                        <div class="col-auto">
                            <button type="button" class="btn btn-sm btn-primary" id="seg-prog-reprogramar">Cambiar fecha</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" id="seg-prog-cancelar">Cancelar seguimiento</button>
                        </div>
                    </div>
                </div>

                <div class="d-none" id="seg-prog-form">
                    <label class="form-label fw-semibold mb-1 d-block">¿Cuándo?</label>
                    <div class="btn-group btn-group-sm flex-wrap mb-2" role="group" id="seg-prog-cuando">
                        <input type="radio" class="btn-check" name="seg-prog-cuando" id="seg-prog-48h" value="48h">
                        <label class="btn btn-outline-primary" for="seg-prog-48h">En 48 h</label>
                        <input type="radio" class="btn-check" name="seg-prog-cuando" id="seg-prog-72h" value="72h">
                        <label class="btn btn-outline-primary" for="seg-prog-72h">En 72 h</label>
                        <input type="radio" class="btn-check" name="seg-prog-cuando" id="seg-prog-7d" value="7d" checked>
                        <label class="btn btn-outline-primary" for="seg-prog-7d">En 7 días</label>
                        <input type="radio" class="btn-check" name="seg-prog-cuando" id="seg-prog-fecha" value="fecha">
                        <label class="btn btn-outline-primary" for="seg-prog-fecha">Elegir fecha</label>
                    </div>
                    <div class="row g-2 mb-1 d-none" id="seg-prog-fecha-cont">
                        <div class="col-auto">
                            <input type="text" class="form-control form-control-sm" id="seg-prog-dia" data-fecha-ar autocomplete="off" style="width:120px" placeholder="dd/mm/aaaa">
                        </div>
                        <div class="col-auto">
                            <input type="time" class="form-control form-control-sm" id="seg-prog-hora" value="10:00">
                        </div>
                    </div>
                    <div class="form-text mb-3">Sale solo a esa hora, sin que nadie lo apruebe. Si cae fuera del horario de envío, sale al comienzo del siguiente. Si antes el presupuesto pasa a venta, se rechaza, se acepta o se elimina, se cancela solo.</div>

                    <label class="form-label fw-semibold mb-1">Teléfono</label>
                    <div class="list-group list-group-flush mb-2" id="seg-prog-telefonos"></div>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text">+54 9</span>
                        <input type="text" class="form-control" id="seg-prog-telefono" placeholder="249 401-5745" autocomplete="off" inputmode="tel">
                    </div>
                    <div class="form-text">Código de área sin 0 y número sin 15.</div>

                    <div class="mt-3 d-none" id="seg-prog-nombre-cont">
                        <label class="form-label fw-semibold mb-1" for="seg-prog-nombre">Nombre para el saludo</label>
                        <input type="text" class="form-control form-control-sm" id="seg-prog-nombre" maxlength="60" autocomplete="off" placeholder="Ej.: Marta">
                    </div>

                    <label class="form-label fw-semibold mt-3 mb-1">Así lo va a recibir el cliente</label>
                    <div class="border rounded p-3" style="background:#e7f8e1">
                        <div class="d-flex align-items-center bg-white border rounded p-2 mb-2" id="seg-prog-archivo-cont">
                            <i class="far fa-file-pdf text-danger fa-lg me-2"></i><span id="seg-prog-archivo"></span>
                        </div>
                        <div id="seg-prog-cuerpo" style="white-space: pre-wrap"></div>
                        <div class="small text-muted mt-2">"Hace N días" se calcula el día del envío.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary btn-sm d-none" id="seg-prog-btn"><i class="far fa-clock me-1"></i>Programar</button>
            </div>
        </div>
    </div>
</div>
