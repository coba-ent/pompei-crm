<div class="row g-2 mb-3" id="seg-kpis">
    @foreach ([['programado', 'Programados', 'secondary'], ['enviado', 'Enviados', 'info'], ['respondido', 'Respondidos', 'success'], ['fallido', 'Fallidos', 'danger'], ['omitido', 'Omitidos', 'warning'], ['cancelado', 'Cancelados', 'light']] as [$clave, $titulo, $color])
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card h-auto mb-0 js-seg-kpi" role="button" data-estado="{{ $clave }}" title="Filtrar por {{ mb_strtolower($titulo) }}">
                <div class="card-body py-2 px-3">
                    <div class="small text-muted">{{ $titulo }}</div>
                    <div class="fs-4 fw-semibold text-{{ $color === 'light' ? 'muted' : $color }}" data-kpi="{{ $clave }}">—</div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card h-auto">
    <div class="card-body">
        <div class="row g-2 align-items-end mb-3">
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Estado</label>
                <select class="form-select form-select-sm" id="seg-f-estado">
                    <option value="">Todos</option>
                    <option value="programado">Programado</option>
                    <option value="enviado">Enviado</option>
                    <option value="respondido">Respondido</option>
                    <option value="fallido">Fallido</option>
                    <option value="omitido">Omitido</option>
                    <option value="cancelado">Cancelado</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Tipo</label>
                <select class="form-select form-select-sm" id="seg-f-tipo">
                    <option value="">Todos</option>
                    @foreach ($tipos as $t)
                        <option value="{{ $t->value }}">{{ $t->etiqueta() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Origen</label>
                <select class="form-select form-select-sm" id="seg-f-origen">
                    <option value="">Todos</option>
                    @foreach ($origenes as $o)
                        <option value="{{ $o->value }}">{{ $o->etiqueta() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small mb-1">Cliente</label>
                <select class="form-select form-select-sm" id="seg-f-cliente" style="width:100%"></select>
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label small mb-1">Desde</label>
                <input type="text" class="form-control form-control-sm" id="seg-f-desde" data-fecha-ar autocomplete="off">
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label small mb-1">Hasta</label>
                <input type="text" class="form-control form-control-sm" id="seg-f-hasta" data-fecha-ar autocomplete="off">
            </div>
            <div class="col-12 col-md-1 d-flex gap-1">
                <button type="button" class="btn btn-sm btn-light w-100" id="seg-f-limpiar" title="Limpiar filtros"><i class="fas fa-eraser"></i></button>
                <div id="dt-buttons-seguimientos"></div>
            </div>
        </div>

        <div class="table-responsive">
            <table id="tabla-seguimientos" class="table table-hover display nowrap" style="width:100%">
                <thead>
                    <tr>
                        <th class="no-colvis"></th>
                        <th>Id</th>
                        <th>Tipo</th>
                        <th>Cliente</th>
                        <th>Documento / producto</th>
                        <th>Teléfono</th>
                        <th>Programado para</th>
                        <th>Origen</th>
                        <th>Estado</th>
                        <th>Detalle</th>
                        <th>Programó</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
