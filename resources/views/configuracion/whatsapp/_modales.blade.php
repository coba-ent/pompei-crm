{{-- Spec 117 — modales de Configuración → WhatsApp. --}}

{{-- Credenciales --}}
<div class="modal fade" id="wa-modal-credenciales" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="wa-form-credenciales" autocomplete="off">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-key me-1"></i> Credenciales de WhatsApp</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label">Phone Number ID <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" name="phone_number_id" inputmode="numeric">
                    <div class="form-text">Identificador del número en Meta (no es el número de teléfono).</div>
                </div>
                <div class="mb-2">
                    <label class="form-label">WhatsApp Business Account ID <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" name="waba_id" inputmode="numeric">
                </div>
                <div class="mb-2">
                    <label class="form-label">App ID</label>
                    <input type="text" class="form-control form-control-sm" name="app_id" inputmode="numeric">
                    <div class="form-text">Necesario para crear plantillas desde el CRM.</div>
                </div>
                <div class="mb-2">
                    <label class="form-label">App Secret (clave secreta de la app)</label>
                    <input type="password" class="form-control form-control-sm" name="app_secret" autocomplete="new-password">
                    <div class="form-text" id="wa-app-secret-ayuda">Dejalo vacío para conservar el guardado.</div>
                </div>
                <div class="mb-2">
                    <label class="form-label">Token permanente</label>
                    <textarea class="form-control form-control-sm" name="access_token" rows="2" autocomplete="off"></textarea>
                    <div class="form-text" id="wa-token-ayuda">Dejalo vacío para conservar el guardado.</div>
                </div>
                <div class="mb-0">
                    <label class="form-label">Versión de la API de Meta <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" name="version_api" placeholder="v23.0">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm">Guardar</button>
            </div>
        </form>
    </div>
</div>

{{-- Registrar número --}}
<div class="modal fade" id="wa-modal-registrar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form class="modal-content" id="wa-form-registrar" autocomplete="off">
            <div class="modal-header">
                <h5 class="modal-title">Registrar número</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">PIN de verificación en dos pasos (6 dígitos). Si el número ya tenía uno, usá ese. El CRM no lo guarda.</p>
                <input type="password" class="form-control form-control-sm" name="pin" maxlength="6" inputmode="numeric" autocomplete="new-password">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm">Registrar</button>
            </div>
        </form>
    </div>
</div>

{{-- Mensaje de prueba --}}
<div class="modal fade" id="wa-modal-prueba" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="wa-form-prueba" autocomplete="off">
            <div class="modal-header">
                <h5 class="modal-title">Mensaje de prueba</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label">Teléfono</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text">+54 9</span>
                        <input type="text" class="form-control" name="telefono" placeholder="249 401-5745" inputmode="tel">
                    </div>
                    <div class="form-text">Código de área sin 0 y número sin 15.</div>
                    <div class="form-text">Con el número de prueba de Meta, sólo llega a los números autorizados en el panel de la app.</div>
                </div>
                <div class="mb-0">
                    <label class="form-label">Plantilla aprobada</label>
                    <select class="form-select form-select-sm" name="plantilla_id" id="wa-prueba-plantilla" style="width:100%"></select>
                    <div class="form-text">Las variables se completan con "Prueba"; si lleva PDF, se manda uno de ejemplo.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-paper-plane me-1"></i>Enviar</button>
            </div>
        </form>
    </div>
</div>

{{-- Asignar plantilla a un uso --}}
<div class="modal fade" id="wa-modal-uso" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" id="wa-form-uso" autocomplete="off">
            <div class="modal-header">
                <h5 class="modal-title">Plantilla para <span id="wa-uso-titulo"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="uso">
                <div class="mb-3">
                    <label class="form-label">Plantilla</label>
                    <select class="form-select form-select-sm" name="plantilla_id" id="wa-uso-plantilla" style="width:100%"></select>
                    <div class="form-text">Sólo aparecen las aprobadas con encabezado de documento (PDF).</div>
                </div>
                <div id="wa-uso-cuerpo" class="border rounded p-2 bg-light small mb-3 d-none"></div>
                <div id="wa-uso-variables"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm">Asignar</button>
            </div>
        </form>
    </div>
</div>
