{{-- Spec 118 — modales de la pantalla Seguimientos. --}}
<div class="modal fade" id="modal-seg-fecha" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-seg-fecha-titulo">Cambiar fecha</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2" id="modal-seg-fecha-ayuda"></div>
                <div class="mb-2 d-none" id="modal-seg-tel-cont">
                    <label class="form-label small mb-1">Teléfono (vacío = el del cliente)</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text">+54 9</span>
                        <input type="text" class="form-control" id="modal-seg-tel" placeholder="249 401-5745" inputmode="tel" autocomplete="off">
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small mb-1">Fecha</label>
                        <input type="text" class="form-control form-control-sm" id="modal-seg-dia" data-fecha-ar autocomplete="off">
                    </div>
                    <div class="col-6">
                        <label class="form-label small mb-1">Hora</label>
                        <input type="time" class="form-control form-control-sm" id="modal-seg-hora" value="10:00">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm" id="modal-seg-fecha-ok">Guardar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-rec-producto" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-rec-producto-titulo">Marcar producto con recambio</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="rec-p-id">
                <div class="mb-2" id="rec-p-producto-cont">
                    <label class="form-label small mb-1">Producto</label>
                    <select class="form-select form-select-sm" id="rec-p-producto" style="width:100%"></select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-5">
                        <label class="form-label small mb-1">Recambio cada (meses)</label>
                        <input type="number" class="form-control form-control-sm" id="rec-p-intervalo" min="1" max="36" value="12">
                    </div>
                    <div class="col-7">
                        <label class="form-label small mb-1">Cómo se nombra en el mensaje</label>
                        <input type="text" class="form-control form-control-sm" id="rec-p-nombre" maxlength="80" placeholder="el cartucho del purificador">
                    </div>
                </div>
                <div class="form-text mb-2">Los nombres de producto de la base arrastran códigos y marcas: conviene escribir cómo lo nombra el cliente.</div>
                <div class="form-check" id="rec-p-anteriores-cont">
                    <input class="form-check-input" type="checkbox" id="rec-p-anteriores">
                    <label class="form-check-label small" for="rec-p-anteriores">Incluir compras anteriores (los recambios futuros se programan; los vencidos quedan para revisar, no salen solos)</label>
                </div>
                <div class="form-check d-none" id="rec-p-activo-cont">
                    <input class="form-check-input" type="checkbox" id="rec-p-activo" checked>
                    <label class="form-check-label small" for="rec-p-activo">Con recambio (destildar cancela los recordatorios programados)</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm" id="rec-p-guardar">Guardar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-rec-cliente" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-rec-cliente-titulo">Agregar cliente</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2" id="rec-c-cliente-cont">
                    <label class="form-label small mb-1">Cliente</label>
                    <select class="form-select form-select-sm" id="rec-c-cliente" style="width:100%"></select>
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small mb-1">Fecha del recordatorio</label>
                        <input type="text" class="form-control form-control-sm" id="rec-c-fecha" data-fecha-ar autocomplete="off">
                    </div>
                    <div class="col-6" id="rec-c-tel-cont">
                        <label class="form-label small mb-1">Teléfono (opcional)</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">+54 9</span>
                            <input type="text" class="form-control" id="rec-c-tel" placeholder="249 401-5745" inputmode="tel">
                        </div>
                    </div>
                </div>
                <div class="form-text">Sale a las 10:00 de ese día.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm" id="rec-c-guardar">Guardar</button>
            </div>
        </div>
    </div>
</div>
