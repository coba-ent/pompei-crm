{{-- Spec 118 — US5: regla de presupuestos, ventana horaria y tope diario. Los usos de plantilla se
     asignan en Configuración → WhatsApp (spec 117). --}}
<form id="seg-config-form" autocomplete="off">
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-auto">
                <div class="card-header"><h5 class="card-title mb-0">Regla de presupuestos</h5></div>
                <div class="card-body">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="cfg-regla-activa" name="regla_activa" value="1">
                        <label class="form-check-label" for="cfg-regla-activa">Mandar seguimiento a los presupuestos que no pasaron a venta</label>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small mb-1" for="cfg-regla-dias">A los … días de la emisión</label>
                            <input type="number" class="form-control form-control-sm" id="cfg-regla-dias" name="regla_dias" min="1" max="90">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1" for="cfg-regla-minimo">Sólo si el total es de al menos ($)</label>
                            <input type="number" class="form-control form-control-sm" id="cfg-regla-minimo" name="regla_importe_minimo" min="0" step="0.01" placeholder="Todos">
                        </div>
                    </div>
                    <div class="form-text">Aplica sólo a los presupuestos que se carguen <strong>después</strong> de activarla (no le escribe al histórico), uno por presupuesto, y no duplica el que se programó con el botón. Sale a las 10:00 del día que corresponde. Desactivarla cancela los que todavía no salieron. <span id="cfg-regla-desde"></span></div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-auto">
                <div class="card-header"><h5 class="card-title mb-0">Horario y tope de envío</h5></div>
                <div class="card-body">
                    <div class="row g-2 mb-2">
                        <div class="col-4">
                            <label class="form-label small mb-1" for="cfg-desde">Desde</label>
                            <input type="time" class="form-control form-control-sm" id="cfg-desde" name="ventana_desde">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1" for="cfg-hasta">Hasta</label>
                            <input type="time" class="form-control form-control-sm" id="cfg-hasta" name="ventana_hasta">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1" for="cfg-tope">Tope por día</label>
                            <input type="number" class="form-control form-control-sm" id="cfg-tope" name="tope_diario" min="1" max="2000">
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 small" id="cfg-dias">
                        @foreach ([1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'] as $n => $dia)
                            <div class="form-check form-check-inline me-0">
                                <input class="form-check-input" type="checkbox" id="cfg-dia-{{ $n }}" value="{{ $n }}">
                                <label class="form-check-label" for="cfg-dia-{{ $n }}">{{ $dia }}</label>
                            </div>
                        @endforeach
                    </div>
                    <div class="form-text">Hora de Argentina. Lo que vence fuera del horario sale al comienzo del siguiente. Lo que excede el tope sale al día siguiente. "Enviar ahora" no respeta ni el horario ni el tope.</div>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="card h-auto">
                <div class="card-header"><h5 class="card-title mb-0">Plantillas de WhatsApp</h5></div>
                <div class="card-body" id="cfg-usos"><span class="text-muted small">Cargando…</span></div>
            </div>
        </div>
    </div>
    <div class="text-end">
        <button type="submit" class="btn btn-primary btn-sm" id="cfg-guardar">Guardar</button>
    </div>
</form>
