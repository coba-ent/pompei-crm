/**
 * Configuración → Bot de Mercado Libre → Respuesta automática fuera de horario (spec 131). Horario de
 * atención en franjas por día, con horas en texto HH:MM de 24 h (mismo editor que la Agenda, nunca
 * `type="time"`). Guarda por AJAX con toast y muestra cómo le llega el texto al comprador.
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    const cfg = window.BotMercadoLibreConfig || {};
    const $dias = $('#fh-dias');
    if (!$ || !$dias.length) { return; }

    const DIAS = { 1: 'Lunes', 2: 'Martes', 3: 'Miércoles', 4: 'Jueves', 5: 'Viernes', 6: 'Sábado', 7: 'Domingo' };

    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) { window.toastr[tipo](mensaje); }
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

    function campoHora(clase, valor, texto) {
        return $('<div>')
            .append($('<input>', { type: 'text', class: 'form-control form-control-sm ' + clase, value: valor || '', placeholder: texto, maxlength: 5, inputmode: 'numeric', style: 'width:90px' }))
            .append($('<div>', { class: 'invalid-feedback js-error' }));
    }

    function filaFranja(desde, hasta) {
        return $('<div>', { class: 'd-flex align-items-start gap-2 mb-2 js-franja' })
            .append(campoHora('js-desde', desde, 'Desde'))
            .append($('<span>', { class: 'pt-1 text-muted' }).text('a'))
            .append(campoHora('js-hasta', hasta, 'Hasta'))
            .append($('<button>', { type: 'button', class: 'btn btn-sm btn-outline-danger js-quitar-franja', title: 'Quitar franja' }).html('<i class="fas fa-times"></i>'));
    }

    function pintar(horario) {
        $dias.empty();
        Object.keys(DIAS).forEach((dia) => {
            const franjas = horario[dia] || [];
            const $lista = $('<div>', { class: 'js-lista' });
            franjas.forEach((f) => $lista.append(filaFranja(f[0], f[1])));
            $('<div>', { class: 'row border-bottom py-2 align-items-start js-dia', 'data-dia': dia })
                .append($('<div>', { class: 'col-md-2 fw-semibold pt-1 small' }).text(DIAS[dia]))
                .append($('<div>', { class: 'col-md-8' }).append($lista)
                    .append($('<div>', { class: 'small text-muted js-sin-franjas' }).text('No se atiende (todo el día es fuera de horario)').toggle(!franjas.length)))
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
        const vacia = !$lista.find('.js-franja').length;
        $lista.append(filaFranja(vacia ? '09:00' : '', vacia ? '19:00' : ''));
        actualizarVacios();
    });
    $dias.on('click', '.js-quitar-franja', function () { $(this).closest('.js-franja').remove(); actualizarVacios(); });
    $dias.on('blur', '.js-desde, .js-hasta', function () { $(this).val(normalizarHora($(this).val())); });

    function limpiarErrores() {
        $('#card-fuera-horario').find('.is-invalid').removeClass('is-invalid');
    }

    function mostrarErrores(errores) {
        Object.keys(errores).forEach((clave) => {
            const mensaje = errores[clave][0];
            const m = clave.match(/^horario\.(\d)\.(\d+)\.(desde|hasta)$/);
            if (m) {
                const $campo = $dias.find('.js-dia[data-dia="' + m[1] + '"] .js-franja').eq(+m[2]).find('.js-' + m[3]);
                $campo.addClass('is-invalid').siblings('.js-error').text(mensaje);
                return;
            }
            const $campo = clave === 'texto' ? $('#fh-texto') : (clave === 'espera_minutos' ? $('#fh-espera') : null);
            if ($campo) {
                $campo.addClass('is-invalid');
                $('#card-fuera-horario').find('[data-error="' + clave + '"]').text(mensaje);
            }
        });
    }

    $('#btn-fh-guardar').on('click', function () {
        limpiarErrores();
        const $boton = $(this).prop('disabled', true);
        const horario = {};
        $dias.find('.js-dia').each(function () {
            horario[$(this).data('dia')] = $(this).find('.js-franja').map(function () {
                return { desde: normalizarHora($(this).find('.js-desde').val()), hasta: normalizarHora($(this).find('.js-hasta').val()) };
            }).get();
        });

        $.ajax({
            url: cfg.rutas.fueraHorario,
            method: 'PUT',
            data: {
                activa: $('#fh-activa').is(':checked') ? 1 : 0,
                espera_minutos: $('#fh-espera').val(),
                texto: $('#fh-texto').val(),
                horario: horario,
            },
        }).done((resp) => {
            $('#fh-vista-previa').text(resp.vista_previa || '');
            toast('success', resp.mensaje || 'Guardado.');
            if (resp.aviso) { toast('warning', resp.aviso); }
        }).fail((xhr) => {
            mostrarErrores((xhr.responseJSON && xhr.responseJSON.errors) || {});
            toast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo guardar.');
        }).always(() => $boton.prop('disabled', false));
    });

    pintar((cfg.fueraHorario && cfg.fueraHorario.horario) || {});
})();
