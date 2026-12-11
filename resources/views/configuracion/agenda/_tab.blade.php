{{-- Configuración → Agenda (spec 123): horario de trabajo semanal en franjas. Fuera de estas franjas
     no se puede agendar una planificación; un día sin franjas no se trabaja. Las filas se arman en
     configuracion-agenda.js. --}}
<div class="card">
    <div class="card-header">
        <h4 class="card-title mb-0">Horario de trabajo</h4>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-3">
            Fuera de este horario no se puede agendar instalaciones ni envíos. Cada día puede tener varias franjas
            (por ejemplo de 08:00 a 12:00 y de 14:00 a 18:00 si se corta al mediodía). Un día sin franjas no se trabaja.
            Para feriados o días puntuales usá <b>Bloquear días</b> en el Calendario.
        </p>
        <div id="agenda-dias"></div>
        <div class="text-end mt-3">
            <button type="button" class="btn btn-primary" id="btn-agenda-guardar"><i class="fas fa-save me-1"></i>Guardar horario</button>
        </div>
    </div>
</div>
