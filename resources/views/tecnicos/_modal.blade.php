<div class="modal fade" id="modal-tecnico" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-tecnico-titulo">Nuevo Técnico</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <form id="form-tecnico">
                    <input type="hidden" id="tec-id">
                    <div class="mb-3">
                        <label class="form-label">Nombre</label>
                        <input type="text" class="form-control" id="tec-nombre" maxlength="150" required>
                        <div class="invalid-feedback" data-field="nombre"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Teléfono</label>
                        <input type="text" class="form-control" id="tec-telefono" maxlength="50">
                        <div class="invalid-feedback" data-field="telefono"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Especialidad</label>
                        <input type="text" class="form-control" id="tec-especialidad" maxlength="100" placeholder="Ej. Gasista matriculado">
                        <div class="invalid-feedback" data-field="especialidad"></div>
                    </div>
                    <div class="form-check form-switch mb-1 d-none" id="tec-activo-wrap">
                        <input class="form-check-input" type="checkbox" id="tec-activo" checked>
                        <label class="form-check-label" for="tec-activo">Activo</label>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" id="btn-guardar-tecnico">Guardar</button>
            </div>
        </div>
    </div>
</div>
