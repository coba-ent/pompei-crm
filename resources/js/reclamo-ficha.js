/**
 * Spec 134 — ficha de un reclamo de Mercado Libre. Se abre con lo guardado y, si la lectura tiene más de 2 minutos,
 * se relee en segundo plano (FR-005). Desde acá se contesta al comprador o al mediador con adjuntos; lo único que
 * llega a Mercado Libre es el mensaje y sus archivos (nada que mueva plata).
 *
 *   window.ReclamoFicha.abrir(id)                 → modal con la ficha completa
 *   window.ReclamoFicha.resumen(id, $contenedor)  → recuadro corto (bandeja) con el botón que abre el modal
 *
 * Después de contestar dispara `reclamos:cambio` en document (barra superior y tabla se refrescan).
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    const config = window.ReclamoFichaConfig;
    if (!$ || !config) { return; }

    const CSRF = $('meta[name="csrf-token"]').attr('content');
    const MAX_ARCHIVOS = 5;
    const MAX_BYTES = 5 * 1024 * 1024;
    const EXTENSIONES = ['jpg', 'jpeg', 'png', 'pdf'];
    const MAX_TEXTO = 2000;

    let actual = null;      // ficha en pantalla
    let archivos = [];      // File elegidos para la respuesta
    let enviando = false;

    const escapar = (t) => $('<div>').text(t == null ? '' : String(t)).html();
    const url = (id, resto) => config.base + '/' + Number(id) + (resto || '');

    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) { window.toastr[tipo](mensaje); }
    }

    function modal() {
        const el = document.getElementById('modal-reclamo-ficha');
        return el && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(el) : null;
    }

    function verArchivo(href, titulo) {
        if (window.AppPdf) { window.AppPdf.abrir(href, titulo); } else { window.open(href, '_blank'); }
    }

    /** "Vence en 5 h" / "Venció". */
    function cuentaRegresiva(iso) {
        if (!iso) { return ''; }
        const min = Math.round((new Date(iso).getTime() - Date.now()) / 60000);
        if (min <= 0) { return 'venció'; }
        if (min < 60) { return 'faltan ' + min + ' min'; }
        if (min < 48 * 60) { return 'faltan ' + Math.floor(min / 60) + ' h'; }
        return 'faltan ' + Math.floor(min / 1440) + ' días';
    }

    function dato(titulo, valor, clase) {
        if (valor == null || valor === '') { return ''; }
        return '<div><dt>' + escapar(titulo) + '</dt><dd class="' + (clase || '') + '">' + valor + '</dd></div>';
    }

    function venceHtml(f) {
        if (!f.abierto || !f.vence_texto) { return ''; }
        const urgente = (new Date(f.vence_en).getTime() - Date.now()) < 24 * 3600000;
        return '<span class="' + (urgente ? 'text-danger fw-semibold' : '') + '">' + escapar(f.vence_texto) + ' (' + escapar(cuentaRegresiva(f.vence_en)) + ')</span>' +
            (f.obligatoria ? '<br><small class="text-danger">Acción obligatoria</small>' : '');
    }

    function insignias(f) {
        return '<span class="badge ' + (f.abierto ? 'bg-danger' : 'bg-secondary') + ' me-1">' + (f.abierto ? 'Abierto' : 'Cerrado') + '</span>' +
            '<span class="badge bg-light text-dark me-1">' + escapar(f.tipo_texto) + '</span>' +
            (f.etapa_texto && f.etapa_texto !== '—' ? '<span class="badge bg-light text-dark me-1">' + escapar(f.etapa_texto) + '</span>' : '') +
            (f.espera_a_pompei ? '<span class="badge bg-warning text-dark">Le toca a Pompei</span>' : '');
    }

    function enlaces(f, enModal) {
        const l = [];
        if (f.venta) { l.push('<a href="' + escapar(f.venta.url) + '" class="btn btn-sm btn-outline-primary"><i class="fas fa-receipt me-1"></i>Ver venta</a>'); }
        if (f.conversacion_id && enModal) {
            l.push('<a href="' + escapar(config.bandeja) + '?conversacion=' + Number(f.conversacion_id) + '" class="btn btn-sm btn-outline-primary"><i class="fas fa-comments me-1"></i>Ir a la conversación</a>');
        }
        if (f.url_ml) { l.push('<a href="' + escapar(f.url_ml) + '" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="fas fa-up-right-from-square me-1"></i>Abrir en Mercado Libre</a>'); }
        return l.length ? '<div class="d-flex flex-wrap gap-2 mb-3">' + l.join('') + '</div>' : '';
    }

    function mensajeHtml(m) {
        const clase = m.remitente_rol === 'mediator' ? 'reclamo-msj-ml' : (['respondent', 'seller'].includes(m.remitente_rol) ? 'reclamo-msj-pompei' : '');
        const adjuntos = (m.adjuntos || []).map((a) => {
            const visible = /^(image\/|application\/pdf)/i.test(a.tipo || '') || /\.(jpe?g|png|gif|webp|pdf)$/i.test(a.nombre || '');
            return visible
                ? '<button type="button" class="btn btn-sm btn-light js-reclamo-adjunto" data-url="' + escapar(a.url) + '" data-nombre="' + escapar(a.nombre) + '"><i class="fas fa-paperclip me-1"></i>' + escapar(a.nombre) + '</button>'
                : '<a class="btn btn-sm btn-light" href="' + escapar(a.url) + '"><i class="fas fa-download me-1"></i>' + escapar(a.nombre) + '</a>';
        }).join('');

        return '<div class="reclamo-msj ' + clase + '">' +
            '<div class="reclamo-msj-meta">' + escapar(m.remitente) + (m.destinatario ? ' → ' + escapar(m.destinatario) : '') + ' · ' + escapar(m.enviado_texto) +
                (m.enviado_por ? ' · ' + escapar(m.enviado_por) : '') + (m.moderado ? ' · <span class="text-danger">Mercado Libre lo moderó</span>' : '') + '</div>' +
            escapar(m.texto || '') +
            (adjuntos ? '<div class="reclamo-msj-adjuntos">' + adjuntos + '</div>' : '') +
        '</div>';
    }

    function responderHtml(f) {
        if (f.solo_lectura) {
            return '<div class="reclamo-ficha-aviso"><i class="fas fa-lock me-1"></i> No tenés permiso para responder reclamos.</div>';
        }
        if (!f.puede_responder) {
            return '<div class="reclamo-ficha-aviso"><i class="fas fa-lock me-1"></i> ' + escapar(f.motivo_no_responde || 'Mercado Libre no habilita responder este reclamo ahora.') + '</div>';
        }

        const facturas = (f.facturas || []).map((a) =>
            '<button type="button" class="btn btn-sm btn-light js-reclamo-factura" data-url="' + escapar(a.url) + '" data-nombre="' + escapar(a.etiqueta) + '"><i class="fas fa-file-pdf me-1"></i>' + escapar(a.etiqueta) + '</button>').join(' ');

        return '<form class="reclamo-ficha-responder" id="form-reclamo-responder" novalidate>' +
            '<label class="form-label mb-1" for="reclamo-texto"><strong>Responder a: ' + escapar(f.destinatario_texto) + '</strong></label>' +
            '<textarea class="form-control form-control-sm" id="reclamo-texto" rows="4" maxlength="' + MAX_TEXTO + '" placeholder="Escribí la respuesta…"></textarea>' +
            '<div class="d-flex justify-content-between align-items-center mt-1 small text-muted"><span>Hasta 5 archivos JPG, PNG o PDF, de 5 MB cada uno.</span><span id="reclamo-contador">0 / ' + MAX_TEXTO + '</span></div>' +
            '<div class="d-flex flex-wrap align-items-center gap-2 mt-2">' +
                '<label class="btn btn-sm btn-outline-secondary mb-0"><i class="fas fa-paperclip me-1"></i>Adjuntar archivos' +
                    '<input type="file" id="reclamo-archivos" class="d-none" multiple accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"></label>' +
                (facturas ? '<div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="reclamo-con-factura"><label class="form-check-label small" for="reclamo-con-factura">Adjuntar la factura</label></div>' + facturas : '') +
            '</div>' +
            (f.factura_aviso ? '<div class="small text-warning mt-1"><i class="fas fa-exclamation-triangle me-1"></i>' + escapar(f.factura_aviso) + '</div>' : '') +
            '<div class="reclamo-ficha-archivos d-flex flex-wrap gap-1 mt-2" id="reclamo-lista-archivos"></div>' +
            '<div class="text-end mt-2"><button type="submit" class="btn btn-primary btn-sm" id="reclamo-enviar"><i class="fas fa-paper-plane me-1"></i>Enviar a Mercado Libre</button></div>' +
        '</form>';
    }

    function pintar(f, conservarTexto) {
        const texto = conservarTexto ? ($('#reclamo-texto').val() || '') : '';
        actual = f;
        $('#modal-reclamo-ficha-titulo').text('Reclamo ' + f.ml_claim_id + ' · ' + f.comprador);

        const ml = (f.titulo || f.descripcion || f.problema)
            ? '<div class="reclamo-ficha-ml">' + (f.titulo ? '<strong>' + escapar(f.titulo) + '</strong>' : '') +
                (f.descripcion ? escapar(f.descripcion) : '') + (f.problema ? '<div class="mt-1 text-muted">' + escapar(f.problema) + '</div>' : '') + '</div>'
            : '';

        $('#modal-reclamo-ficha-cuerpo').html(
            '<div class="mb-2">' + insignias(f) + '</div>' +
            '<div id="reclamo-actualizando" class="small text-muted mb-2 ' + (f.releer ? '' : 'd-none') + '"><i class="fas fa-sync fa-spin me-1"></i>Actualizando con Mercado Libre…</div>' +
            '<dl class="reclamo-ficha-datos">' +
                dato('Motivo', escapar(f.motivo)) +
                dato('Producto', escapar(f.producto)) +
                dato('Abierto el', escapar(f.abierto_texto)) +
                dato('Le toca a', f.abierto ? escapar(f.responsable) : '') +
                dato('Vence', venceHtml(f)) +
                dato('Reputación', escapar(f.reputacion), f.afecta_reputacion ? 'text-danger fw-semibold' : '') +
                dato('Devolución', escapar(f.devolucion)) +
                dato('Resolución', escapar(f.resolucion)) +
                dato('Orden de Mercado Libre', escapar(f.orden_ml)) +
            '</dl>' +
            (f.con_incentivo && f.abierto ? '<div class="small text-danger mb-2"><i class="fas fa-bolt me-1"></i>Si se resuelve rápido no afecta la reputación.</div>' : '') +
            ml + enlaces(f, true) +
            '<h6 class="mb-1">Mensajes del reclamo</h6>' +
            '<div class="reclamo-ficha-mensajes">' + ((f.mensajes || []).length ? f.mensajes.map(mensajeHtml).join('') : '<p class="text-muted small mb-0">Todavía no hay mensajes.</p>') + '</div>' +
            responderHtml(f)
        );

        archivos = [];
        if (texto) { $('#reclamo-texto').val(texto); }
        $('#reclamo-texto').trigger('input');
        pintarArchivos();
    }

    function pintarArchivos() {
        $('#reclamo-lista-archivos').html(archivos.map((a, i) =>
            '<span class="badge bg-light text-dark border"><i class="fas fa-file me-1"></i>' + escapar(a.name) +
            ' <button type="button" class="btn btn-link btn-sm p-0 ms-1 js-reclamo-quitar" data-i="' + i + '" aria-label="Quitar ' + escapar(a.name) + '"><i class="fas fa-times"></i></button></span>').join(''));
    }

    function cargar(id) {
        return $.getJSON(url(id)).then((r) => r.ficha);
    }

    function releerSiHaceFalta(f) {
        if (!f.releer) { return; }
        $.ajax({ url: url(f.id, '/releer'), method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF } })
            .done((r) => {
                if (!actual || actual.id !== f.id) { return; }
                pintar(r.ficha, true);
                if (r.aviso) { $('#reclamo-actualizando').removeClass('d-none').html('<i class="fas fa-exclamation-triangle me-1"></i>' + escapar(r.aviso)); }
                $(document).trigger('reclamos:ficha', [r.ficha]);
            })
            .fail(() => $('#reclamo-actualizando').html('<i class="fas fa-exclamation-triangle me-1"></i>No se pudo consultar Mercado Libre: se muestra lo último que se sabía.'));
    }

    function abrir(id) {
        actual = null;
        $('#modal-reclamo-ficha-titulo').text('Reclamo de Mercado Libre');
        $('#modal-reclamo-ficha-cuerpo').html('<p class="text-muted text-center py-4 mb-0"><i class="fas fa-spinner fa-spin me-1"></i> Cargando el reclamo…</p>');
        const m = modal();
        if (m) { m.show(); }
        cargar(id).done((f) => { pintar(f); releerSiHaceFalta(f); $(document).trigger('reclamos:cambio'); })
            .fail(() => $('#modal-reclamo-ficha-cuerpo').html('<p class="text-danger text-center py-4 mb-0">No se pudo abrir el reclamo.</p>'));
    }

    /** Recuadro corto para la conversación bloqueada por el reclamo. */
    function resumen(id, $contenedor) {
        return cargar(id).done((f) => {
            $contenedor.html(
                '<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">' +
                    '<div><div class="reclamo-resumen-titulo"><i class="fas fa-triangle-exclamation me-1"></i>' + escapar(f.tipo_texto) + ' abierto · ' + escapar(f.motivo) + '</div>' +
                    '<div>' + (f.responsable ? 'Le toca a <strong>' + escapar(f.responsable) + '</strong>' : '') +
                        (f.vence_texto ? ' · vence ' + venceHtml(f).replace('<br>', ' ') : '') +
                        (f.reputacion ? ' · <span class="' + (f.afecta_reputacion ? 'text-danger fw-semibold' : '') + '">' + escapar(f.reputacion) + '</span>' : '') + '</div>' +
                    '<div class="small text-muted">Mercado Libre cerró los mensajes de la venta: se contesta desde el reclamo.</div></div>' +
                    '<button type="button" class="btn btn-sm btn-danger text-nowrap js-reclamo-abrir" data-id="' + Number(f.id) + '"><i class="fas fa-eye me-1"></i>Ver reclamo' + (f.puede_responder ? ' y responder' : '') + '</button>' +
                '</div>'
            ).removeClass('d-none');
        });
    }

    function enviar(e) {
        e.preventDefault();
        if (enviando || !actual) { return; }
        const texto = ($('#reclamo-texto').val() || '').trim();
        if (!texto) { toast('warning', 'Escribí la respuesta.'); $('#reclamo-texto').focus(); return; }
        if (texto.length > MAX_TEXTO) { toast('warning', 'La respuesta no puede pasar los 2000 caracteres.'); return; }

        const datos = new FormData();
        datos.append('texto', texto);
        archivos.forEach((a) => datos.append('archivos[]', a));
        datos.append('adjuntar_factura', $('#reclamo-con-factura').is(':checked') ? '1' : '0');

        const id = actual.id;
        enviando = true;
        $('#reclamo-enviar').prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Enviando…');
        $('#reclamo-texto').prop('disabled', true);

        $.ajax({ url: url(id, '/responder'), method: 'POST', data: datos, processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': CSRF } })
            .done((r) => {
                toast('success', r.message || 'Respuesta enviada a Mercado Libre.');
                if (actual && actual.id === id) { pintar(r.ficha); }
                $(document).trigger('reclamos:cambio').trigger('reclamos:ficha', [r.ficha]);
            })
            .fail((x) => {
                toast('error', (x.responseJSON && x.responseJSON.message) || 'No se pudo enviar la respuesta.');
                $('#reclamo-enviar').prop('disabled', false).html('<i class="fas fa-paper-plane me-1"></i>Enviar a Mercado Libre');
                $('#reclamo-texto').prop('disabled', false);
            })
            .always(() => { enviando = false; });
    }

    $(document)
        .on('click', '.js-reclamo-abrir', function (e) { e.preventDefault(); abrir($(this).data('id')); })
        .on('click', '.js-reclamo-adjunto, .js-reclamo-factura', function () { verArchivo($(this).data('url'), $(this).data('nombre')); })
        .on('input', '#reclamo-texto', function () { $('#reclamo-contador').text(($(this).val() || '').length + ' / ' + MAX_TEXTO); })
        .on('change', '#reclamo-archivos', function () {
            const elegidos = Array.from(this.files || []);
            this.value = '';
            for (const a of elegidos) {
                const ext = (a.name.split('.').pop() || '').toLowerCase();
                if (!EXTENSIONES.includes(ext)) { toast('warning', '«' + a.name + '»: sólo se pueden adjuntar fotos JPG o PNG y archivos PDF.'); continue; }
                if (a.size > MAX_BYTES) { toast('warning', '«' + a.name + '» pesa más de 5 MB.'); continue; }
                if (archivos.length >= MAX_ARCHIVOS) { toast('warning', 'Se pueden adjuntar hasta 5 archivos.'); break; }
                archivos.push(a);
            }
            pintarArchivos();
        })
        .on('click', '.js-reclamo-quitar', function () { archivos.splice(Number($(this).data('i')), 1); pintarArchivos(); })
        .on('submit', '#form-reclamo-responder', enviar);

    // Con el visor de archivos encima, Bootstrap le saca `modal-open` al body al cerrarlo y la ficha pierde el scroll.
    $(document).on('hidden.bs.modal', '#modal-pdf', function () {
        if ($('#modal-reclamo-ficha').hasClass('show')) { $('body').addClass('modal-open'); }
    });
    $(document).on('hidden.bs.modal', '#modal-reclamo-ficha', function () { actual = null; archivos = []; });

    window.ReclamoFicha = { abrir, resumen };
})();
