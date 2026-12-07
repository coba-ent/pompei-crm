{{-- Spec 117 — Configuración & Ajustes → WhatsApp. Todo se carga y se guarda por AJAX
     (resources/js/whatsapp-configuracion.js). Ningún secreto llega a esta vista. --}}
<div class="row align-items-center mb-4">
    <div class="col-12">
        <h4 class="mb-0 text-primary fw-bold"><i class="fab fa-whatsapp me-1"></i> WhatsApp</h4>
        <p class="text-muted mb-0">
            Conectá el número de WhatsApp del negocio (API oficial de Meta) para enviar ventas y presupuestos
            en PDF. Es la misma conexión que van a usar los Seguimientos.
        </p>
    </div>
</div>

<div class="row g-3">
    {{-- Estado de la conexión --}}
    <div class="col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">Conexión</h6>
                <span class="badge bg-secondary" id="wa-estado-badge">—</span>
            </div>
            <div class="card-body">
                <div class="alert alert-danger d-none" id="wa-ultimo-error"></div>
                <dl class="row mb-0 small">
                    <dt class="col-5">Número</dt><dd class="col-7" id="wa-numero">—</dd>
                    <dt class="col-5">Nombre visible</dt><dd class="col-7" id="wa-nombre">—</dd>
                    <dt class="col-5">Estado del número</dt><dd class="col-7" id="wa-estado-numero">—</dd>
                    <dt class="col-5">Calidad</dt><dd class="col-7" id="wa-calidad">—</dd>
                    <dt class="col-5">Límite diario</dt><dd class="col-7" id="wa-limite">—</dd>
                    <dt class="col-5">Última verificación</dt><dd class="col-7" id="wa-verificada">—</dd>
                    <dt class="col-5">Último aviso de Meta</dt><dd class="col-7" id="wa-ultimo-webhook">—</dd>
                </dl>
            </div>
            <div class="card-footer d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-primary" id="wa-btn-credenciales"><i class="fas fa-key me-1"></i>Credenciales</button>
                <button type="button" class="btn btn-sm btn-outline-success" id="wa-btn-probar"><i class="fas fa-plug me-1"></i>Probar conexión</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="wa-btn-registrar"><i class="fas fa-mobile-alt me-1"></i>Registrar número</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="wa-btn-prueba"><i class="fas fa-paper-plane me-1"></i>Mensaje de prueba</button>
            </div>
        </div>
    </div>

    {{-- Webhook --}}
    <div class="col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h6 class="mb-0 fw-bold">Webhook (avisos de Meta)</h6></div>
            <div class="card-body">
                <p class="text-muted small">
                    Copiá estos dos valores en Meta: <strong>panel de la app → WhatsApp → Configuración → Webhook</strong>,
                    y suscribí los campos <code>messages</code>, <code>message_template_status_update</code> y
                    <code>template_category_update</code>. Sin esto los envíos quedan "Enviado" para siempre y no se
                    guardan las respuestas de los clientes.
                </p>
                <label class="form-label small mb-1">URL de devolución (Callback URL)</label>
                <div class="input-group input-group-sm mb-2">
                    <input type="text" class="form-control" id="wa-webhook-url" readonly>
                    <button class="btn btn-outline-secondary js-wa-copiar" type="button" data-copiar="#wa-webhook-url" title="Copiar"><i class="fas fa-copy"></i></button>
                </div>
                <label class="form-label small mb-1">Token de verificación (Verify token)</label>
                <div class="input-group input-group-sm">
                    <input type="text" class="form-control" id="wa-verify-token" readonly>
                    <button class="btn btn-outline-secondary js-wa-copiar" type="button" data-copiar="#wa-verify-token" title="Copiar"><i class="fas fa-copy"></i></button>
                    <button class="btn btn-outline-warning" type="button" id="wa-btn-regenerar" title="Generar uno nuevo"><i class="fas fa-sync-alt"></i></button>
                </div>
            </div>
        </div>
    </div>

    {{-- Guía de Meta --}}
    <div class="col-12">
        @include('configuracion.whatsapp._guia')
    </div>

    {{-- Plantillas --}}
    <div class="col-12">
        <div class="card mb-0">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="mb-0 fw-bold">Plantillas de Meta</h6>
                    <small class="text-muted">Última sincronización: <span id="wa-plantillas-sincronizadas">nunca</span></small>
                </div>
                <div class="d-flex flex-wrap gap-2" id="wa-sugeridas"></div>
                <button type="button" class="btn btn-sm btn-outline-primary" id="wa-btn-sincronizar"><i class="fas fa-sync-alt me-1"></i>Sincronizar</button>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Nombre</th><th>Idioma</th><th>Categoría</th><th>Encabezado</th><th>Variables</th><th>Estado</th></tr>
                        </thead>
                        <tbody id="wa-plantillas"><tr><td colspan="6" class="text-muted">Sin plantillas. Sincronizá para traerlas de Meta.</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Usos --}}
    <div class="col-12">
        <div class="card mb-0">
            <div class="card-header">
                <h6 class="mb-0 fw-bold">Qué plantilla se usa para cada envío</h6>
                <small class="text-muted">Sólo se pueden asignar plantillas aprobadas por Meta con un PDF como encabezado.</small>
            </div>
            <div class="card-body">
                <div class="row g-3" id="wa-usos"></div>
            </div>
        </div>
    </div>

    {{-- Historial --}}
    <div class="col-12">
        <div class="card mb-0">
            <div class="card-header"><h6 class="mb-0 fw-bold">Historial de envíos</h6></div>
            <div class="card-body">
                <div class="row g-2 mb-3">
                    <div class="col-sm-4 col-md-3">
                        <select class="form-select form-select-sm" id="wa-filtro-estado">
                            <option value="">Todos los estados</option>
                            @foreach (\App\Enums\Whatsapp\EstadoMensaje::cases() as $estado)
                                @continue($estado === \App\Enums\Whatsapp\EstadoMensaje::Recibido)
                                <option value="{{ $estado->value }}">{{ $estado->etiqueta() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-4 col-md-2">
                        <input type="text" class="form-control form-control-sm" id="wa-filtro-desde" data-fecha-ar placeholder="Desde">
                    </div>
                    <div class="col-sm-4 col-md-2">
                        <input type="text" class="form-control form-control-sm" id="wa-filtro-hasta" data-fecha-ar placeholder="Hasta">
                    </div>
                    <div class="col d-flex justify-content-end" id="wa-dt-buttons"></div>
                </div>
                <table class="table table-sm display responsive nowrap w-100" id="wa-tabla-historial">
                    <thead>
                        <tr>
                            <th>Fecha</th><th>Documento</th><th>Cliente</th><th>Teléfono</th>
                            <th>Plantilla</th><th>Usuario</th><th>Estado</th><th>Error</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

@include('configuracion.whatsapp._modales')
