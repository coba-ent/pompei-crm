/**
 * Configuración & Ajustes → pestaña Bot de Mercado Libre: encendido del bot (spec 119), interruptor de
 * preguntas automáticas (spec 133) y post-venta automática, general y por caso (spec 135). La respuesta fuera de horario está en configuracion-bot-fuera-horario.js.
 * Rutas en window.BotMercadoLibreConfig (configuracion/index.blade.php).
 */
(function () {
    'use strict';
    const $ = window.jQuery;
    if (!$ || !$('#form-bot-mercadolibre').length) { return; }

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) { window.toastr[tipo](mensaje); }
    }

    $('#form-bot-mercadolibre').on('submit', function (e) {
        e.preventDefault();
        const $boton = $(this).find('button[type="submit"]');
        $boton.prop('disabled', true);

        $.ajax({
            url: window.BotMercadoLibreConfig.rutas.guardar,
            method: 'PUT',
            // `activo` como 1/0: Laravel no acepta "true"/"false" como boolean en form-urlencoded.
            data: { activo: $('#bot-activo').is(':checked') ? 1 : 0 },
        }).done(function (resp) {
            toast('success', resp.mensaje || 'Configuración guardada.');
        }).fail(function (xhr) {
            const mensaje = (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo guardar la configuración.';
            toast('error', mensaje);
        }).always(function () {
            $boton.prop('disabled', false);
        });
    });

    // Spec 133: el interruptor se guarda al tocarlo; prenderlo pide confirmación en el modal.
    const $auto = $('#preguntas-automaticas');
    const modalAuto = document.getElementById('modal-preguntas-automaticas');
    let autoActiva = $auto.is(':checked');

    function guardarAuto(activa) {
        $auto.prop('disabled', true);
        $.ajax({
            url: window.BotMercadoLibreConfig.rutas.preguntasAutomaticas,
            method: 'PUT',
            data: { activa: activa ? 1 : 0 },
        }).done(function (resp) {
            autoActiva = !!resp.activa;
            $('#preguntas-automaticas-cambiado').text(resp.cambiado || '');
            $('#preguntas-automaticas-aviso').toggleClass('d-none', !resp.aviso);
            toast('success', resp.mensaje || 'Guardado.');
            if (resp.aviso) { toast('warning', resp.aviso); }
        }).fail(function (xhr) {
            toast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo guardar.');
        }).always(function () {
            $auto.prop('checked', autoActiva).prop('disabled', false);
        });
    }

    $auto.on('change', function () {
        const quiere = $auto.is(':checked');
        if (quiere === autoActiva) { return; }
        if (quiere) {
            $auto.prop('checked', false); // se prende recién al confirmar
            window.bootstrap.Modal.getOrCreateInstance(modalAuto).show();
            return;
        }
        guardarAuto(false);
    });

    $('#btn-confirmar-preguntas-automaticas').on('click', function () {
        window.bootstrap.Modal.getOrCreateInstance(modalAuto).hide();
        guardarAuto(true);
    });

    // Spec 135: post-venta automática. El general pide confirmación al prenderlo; los casos se guardan al tocarlos.
    const $postventa = $('#postventa-automatica');
    const modalPostventa = document.getElementById('modal-postventa-automatica');
    let postventaActiva = $postventa.is(':checked');

    function guardarPostventa(activa) {
        $postventa.prop('disabled', true);
        $.ajax({
            url: window.BotMercadoLibreConfig.rutas.postventaAutomatica,
            method: 'PUT',
            data: { activa: activa ? 1 : 0 },
        }).done(function (resp) {
            postventaActiva = !!resp.activa;
            $('#postventa-automatica-cambiado').text(resp.cambiado || '');
            $('#postventa-automatica-aviso').toggleClass('d-none', !resp.aviso);
            toast('success', resp.mensaje || 'Guardado.');
            if (resp.aviso) { toast('warning', resp.aviso); }
        }).fail(function (xhr) {
            toast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo guardar.');
        }).always(function () {
            $postventa.prop('checked', postventaActiva).prop('disabled', false);
        });
    }

    $postventa.on('change', function () {
        const quiere = $postventa.is(':checked');
        if (quiere === postventaActiva) { return; }
        if (quiere) {
            $postventa.prop('checked', false); // se prende recién al confirmar
            window.bootstrap.Modal.getOrCreateInstance(modalPostventa).show();
            return;
        }
        guardarPostventa(false);
    });

    $('#btn-confirmar-postventa-automatica').on('click', function () {
        window.bootstrap.Modal.getOrCreateInstance(modalPostventa).hide();
        guardarPostventa(true);
    });

    $('.postventa-caso').on('change', function () {
        const $caso = $(this);
        const caso = String($caso.data('caso'));
        const activa = $caso.is(':checked');
        $caso.prop('disabled', true);
        $.ajax({
            url: window.BotMercadoLibreConfig.rutas.postventaCaso.replace('__caso__', encodeURIComponent(caso)),
            method: 'PUT',
            data: { activa: activa ? 1 : 0 },
        }).done(function (resp) {
            $caso.prop('checked', !!resp.activa);
            $('#postventa-caso-' + caso + '-cambiado').text(resp.cambiado || '');
            toast('success', resp.mensaje || 'Guardado.');
            if (resp.aviso) { toast('warning', resp.aviso); }
        }).fail(function (xhr) {
            $caso.prop('checked', !activa);
            toast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo guardar.');
        }).always(function () {
            $caso.prop('disabled', false);
        });
    });
})();
