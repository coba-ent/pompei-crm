/**
 * Configuración → Agenda (spec 123): editor del horario de trabajo semanal en franjas. Horas en texto
 * HH:MM de 24 h (nunca `type="time"`, mismo criterio que la regla 6 de fechas). Se guarda la semana
 * entera por AJAX (PUT configuracion/agenda) con toast; los errores van a la franja que corresponde.
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    const cfg = window.AgendaConfig || {};
    const $dias = $('#agenda-dias');
    if (!$ || !$dias.length) { return; }

    const DIAS = { 1: 'Lunes', 2: 'Martes', 3: 'Miércoles', 4: 'Jueves', 5: 'Viernes', 6: 'Sábado', 7: 'Domingo' };
    const CSRF = $('meta[name="csrf-token"]').attr('content');

    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) { window.toastr[tipo](mensaje); } else { console.log('[agenda]', mensaje); }
    }

    function normalizarHora(valor) {
        const v = String(valor || '').trim();
        if (!v) { return ''; }
        let h; let m;
        const c = v.match(/^(\d{1,2})[:.](\d{1,2})$/);
        if (c) { h = +c[1]; m = +c[2]; }
        else if (/^\d{1,4}$/.test(v)) { if (v.length <= 2) { h = +v; m = 0; } else { h = +v.slice(0, v.length - 2); m = +v.slice(-2); } }
        else { return v; }
        if (h > 23 || m > 59) { return v; }
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
    }

    function filaFranja(desde, hasta) {
        return $('<div>', { class: 'd-flex align-items-start gap-2 mb-2 js-franja' })
            .append($('<div>').append($('<input>', { type: 'text', class: 'form-control form-control-sm js-desde', value: desde || '', placeholder: 'Desde', maxlength: 5, inputmode: 'numeric', style: 'width:90px' })).append($('<div>', { class: 'invalid-feedback js-error-desde' })))
            .append($('<span>', { class: 'pt-1 text-muted' }).text('a'))
            .append($('<div>').append($('<input>', { type: 'text', class: 'form-control form-control-sm js-hasta', value: hasta || '', placeholder: 'Hasta', maxlength: 5, inputmode: 'numeric', style: 'width:90px' })).append($('<div>', { class: 'invalid-feedback js-error-hasta' })))
            .append($('<button>', { type: 'button', class: 'btn btn-sm btn-outline-danger js-quitar-franja', title: 'Quitar franja' }).html('<i class="fas fa-times"></i>'));
    }

    function pintar(franjas) {
        $dias.empty();
        Object.keys(DIAS).forEach((dia) => {
            const $lista = $('<div>', { class: 'js-lista' });
            (franjas[dia] || []).forEach((f) => $lista.append(filaFranja(f.desde, f.hasta)));
            $('<div>', { class: 'row border-bottom py-2 align-items-start js-dia', 'data-dia': dia })
                .append($('<div>', { class: 'col-md-2 fw-semibold pt-1' }).text(DIAS[dia]))
                .append($('<div>', { class: 'col-md-8' }).append($lista)
                    .append($('<div>', { class: 'small text-muted js-sin-franjas' }).text('No se trabaja').toggle(!(franjas[dia] || []).length)))
                .append($('<div>', { class: 'col-md-2 text-md-end' }).append($('<button>', { type: 'button', class: 'btn btn-sm btn-outline-primary js-agregar-franja' }).html('<i class="fas fa-plus me-1"></i>Franja')))
                .appendTo($dias);
        });
    }

    function actualizarVacios() {
        $dias.find('.js-dia').each(function () {
            $(this).find('.js-sin-franjas').toggle(!$(this).find('.js-franja').length);
        });
    }

    $dias.on('click', '.js-agregar-franja', function () {
        const $lista = $(this).closest('.js-dia').find('.js-lista');
        const ultima = $lista.find('.js-franja').last();
        $lista.append(filaFranja(ultima.length ? '' : '08:00', ultima.length ? '' : '13:30'));
        actualizarVacios();
    });
    $dias.on('click', '.js-quitar-franja', function () { $(this).closest('.js-franja').remove(); actualizarVacios(); });
    $dias.on('blur', '.js-desde, .js-hasta', function () { $(this).val(normalizarHora($(this).val())); });

    $('#btn-agenda-guardar').on('click', function () {
        $dias.find('.is-invalid').removeClass('is-invalid');
        const franjas = {};
        $dias.find('.js-dia').each(function () {
            const dia = $(this).data('dia');
            franjas[dia] = $(this).find('.js-franja').map(function () {
                return { desde: normalizarHora($(this).find('.js-desde').val()), hasta: normalizarHora($(this).find('.js-hasta').val()) };
            }).get();
        });
        $.ajax({ url: cfg.rutas.guardar, method: 'PUT', data: { franjas: franjas }, headers: { 'X-CSRF-TOKEN': CSRF } })
            .done((resp) => {
                pintar(resp.franjas || {});
                toast('success', resp.mensaje || 'Horario guardado.');
                if (resp.fuera_de_horario) {
                    toast('warning', (resp.fuera_de_horario === 1 ? 'Quedó 1 planificación pendiente' : 'Quedaron ' + resp.fuera_de_horario + ' planificaciones pendientes')
                        + ' fuera del nuevo horario. No se modificaron: revisalas en el Calendario.');
                }
            })
            .fail((xhr) => {
                const errores = (xhr.responseJSON && xhr.responseJSON.errors) || {};
                Object.keys(errores).forEach((clave) => {
                    const m = clave.match(/^franjas\.(\d)\.(\d+)\.(desde|hasta)$/);
                    if (!m) { return; }
                    const $f = $dias.find('.js-dia[data-dia="' + m[1] + '"] .js-franja').eq(+m[2]);
                    $f.find('.js-' + m[3]).addClass('is-invalid');
                    $f.find('.js-error-' + m[3]).text(errores[clave][0]);
                });
                if (window.AppErrores) { window.AppErrores.toast(xhr, 'No se pudo guardar el horario.'); } else { toast('error', 'No se pudo guardar el horario.'); }
            });
    });

    $.getJSON(cfg.rutas.mostrar).done((resp) => pintar(resp.franjas || {}));
})();
