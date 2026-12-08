{{-- Spec 117 — modal compartido "Enviar por WhatsApp" (Ventas y Presupuestos). Lo maneja
     resources/js/whatsapp-envio.js; los botones sólo declaran data-tipo / data-id. --}}
<div class="modal fade" id="modal-whatsapp-enviar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fab fa-whatsapp text-success me-1"></i> Enviar por WhatsApp — <span id="wa-envio-documento"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="text-center py-4" id="wa-envio-cargando"><span class="spinner-border spinner-border-sm me-1"></span> Cargando…</div>

                <div class="alert alert-warning d-none" id="wa-envio-no-listo">
                    <div id="wa-envio-motivo"></div>
                    <a href="#" class="alert-link d-none" id="wa-envio-link-config">Ir a Configuración → WhatsApp</a>
                </div>

                <div class="d-none" id="wa-envio-form">
                    <label class="form-label fw-semibold mb-1">Teléfono</label>
                    <div class="list-group list-group-flush mb-2" id="wa-envio-telefonos"></div>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text">+54 9</span>
                        <input type="text" class="form-control" id="wa-envio-telefono" placeholder="249 401-5745" autocomplete="off" inputmode="tel">
                    </div>
                    <div class="form-text">Código de área sin 0 y número sin 15.</div>
                    <div class="small text-warning d-none" id="wa-envio-revisar"><i class="fas fa-exclamation-triangle me-1"></i>No se pudo saber con certeza el código de área: revisá el número antes de enviar.</div>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" id="wa-envio-guardar">
                        <label class="form-check-label small" for="wa-envio-guardar">Guardar como celular del cliente</label>
                    </div>

                    <div class="mt-3 d-none" id="wa-envio-nombre-cont">
                        <label class="form-label fw-semibold mb-1" for="wa-envio-nombre">Nombre para el saludo</label>
                        <input type="text" class="form-control form-control-sm" id="wa-envio-nombre" maxlength="60" autocomplete="off">
                        <div class="form-text">Cómo empieza el mensaje: "Hola <em>nombre</em>". Vacío, saluda con "Hola <span id="wa-envio-nombre-reemplazo">cliente</span>".</div>
                    </div>

                    <label class="form-label fw-semibold mt-3 mb-1">Así lo va a recibir el cliente</label>
                    <div class="border rounded p-3" style="background:#e7f8e1">
                        <div class="d-flex align-items-center bg-white border rounded p-2 mb-2">
                            <i class="far fa-file-pdf text-danger fa-lg me-2"></i><span id="wa-envio-archivo"></span>
                        </div>
                        <div id="wa-envio-cuerpo" style="white-space: pre-wrap"></div>
                    </div>
                </div>

                <div class="mt-3 d-none" id="wa-envio-anteriores-cont">
                    <label class="form-label fw-semibold mb-1">Envíos anteriores de este documento</label>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="table-light"><tr><th>Fecha</th><th>Teléfono</th><th>Usuario</th><th>Estado</th></tr></thead>
                            <tbody id="wa-envio-anteriores"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success btn-sm d-none" id="wa-envio-btn"><i class="fab fa-whatsapp me-1"></i>Enviar</button>
            </div>
        </div>
    </div>
</div>
