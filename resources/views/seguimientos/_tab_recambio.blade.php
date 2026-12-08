{{-- Spec 118 — US3: productos con recambio (ej. cartucho del purificador) y su lista de clientes. --}}
<div class="card h-auto">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0">Productos con recambio</h5>
        <button type="button" class="btn btn-sm btn-primary" id="rec-nuevo"><i class="fas fa-plus me-1"></i> Marcar producto</button>
    </div>
    <div class="card-body">
        <div class="small text-muted mb-2">Cada venta de un producto con recambio le programa al cliente un recordatorio por WhatsApp a los N meses. Las ventas a clientes genéricos ("CONSUMIDOR FINAL") no generan recordatorio: agregalos a mano.</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Producto</th><th>En el mensaje</th><th>Cada</th><th>Clientes</th><th>Programados</th><th>Vencidos</th><th>Estado</th><th></th></tr></thead>
                <tbody id="rec-productos"><tr><td colspan="8" class="text-muted small">Cargando…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<div class="card h-auto d-none" id="rec-clientes-card">
    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <h5 class="card-title mb-0">Clientes — <span id="rec-clientes-producto"></span></h5>
        <div class="d-flex gap-2 align-items-center">
            <select class="form-select form-select-sm" id="rec-filtro" style="width:auto">
                <option value="activos">En la lista</option>
                <option value="vencidos">Vencidos para revisar</option>
                <option value="excluidos">Quitados</option>
            </select>
            <button type="button" class="btn btn-sm btn-outline-primary" id="rec-agregar"><i class="fas fa-user-plus me-1"></i> Agregar cliente</button>
            <button type="button" class="btn btn-sm btn-outline-warning d-none" id="rec-aceptar-vencidos">Programar vencidos</button>
            <div id="dt-buttons-recambio"></div>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table id="tabla-recambio" class="table table-hover display nowrap" style="width:100%">
                <thead>
                    <tr>
                        <th class="no-colvis"></th>
                        <th>Cliente</th>
                        <th>Origen</th>
                        <th>Última compra</th>
                        <th>Próximo recordatorio</th>
                        <th>Teléfono</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
