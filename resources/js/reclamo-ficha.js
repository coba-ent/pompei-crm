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
    let $panel = null;      // spec 136: la ficha también se pinta en el panel de la bandeja
    let fotosRevision = []; // File para "Llegó con un problema"

    const $cuerpo = () => ($panel || $('#modal-reclamo-ficha-cuerpo'));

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
                (m.del_bot ? ' · <span class="badge reclamo-badge-bot"><i class="fas fa-robot me-1"></i>Lo mandó el bot</span>' : (m.enviado_por ? ' · ' + escapar(m.enviado_por) : '')) + (m.moderado ? ' · <span class="text-danger">Mercado Libre lo moderó</span>' : '') + '</div>' +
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

    /** Spec 136: qué hizo el bot con el primer mensaje del reclamo. */
    function primerContactoHtml(f) {
        const p = f.primer_contacto;
        if (!p) { return ''; }
        if (p.estado === 'enviado') {
            return '<div class="reclamo-ficha-bot"><i class="fas fa-robot me-1"></i>El bot le escribió al comprador el ' + escapar(p.en) + '.</div>';
        }
        return '<div class="reclamo-ficha-bot reclamo-ficha-bot-no"><i class="fas fa-robot me-1"></i>El bot no le escribió' +
            (p.motivo ? ': ' + escapar(p.motivo) : '.') + '</div>';
    }

    /** Spec 136: lo que mueve plata lo propone el bot y lo aprueba una persona con un clic. */
    function propuestaHtml(f) {
        const p = f.propuesta;
        if (!f.puede_resolver || !p || !(p.acciones || []).length) { return ''; }
        return '<div class="reclamo-propuesta">' +
            '<div class="reclamo-propuesta-texto"><i class="fas fa-robot me-1"></i>' + escapar(p.texto) + '</div>' +
            '<div class="d-flex flex-wrap gap-2 mt-2">' + p.acciones.map((a, i) =>
                '<button type="button" class="btn btn-sm ' + (i === 0 ? 'btn-primary' : 'btn-outline-primary') + ' js-reclamo-accion" data-accion="' + escapar(a.accion) + '">' +
                    escapar(a.etiqueta) + '</button>').join('') + '</div>' +
            '<div class="small mt-1 reclamo-propuesta-nota">Nada sale sin que lo confirmes.</div>' +
        '</div>';
    }

    function accionesHechasHtml(f) {
        const l = f.acciones_hechas || [];
        if (!l.length) { return ''; }
        return '<div class="reclamo-acciones-hechas small mb-3">' + l.map((a) =>
            '<div>' + (a.resultado === 'ok' ? '<i class="fas fa-check text-success me-1"></i>' : '<i class="fas fa-times text-danger me-1"></i>') +
            escapar(a.etiqueta) + (a.detalle && a.detalle.porcentaje ? ' (' + escapar(a.detalle.porcentaje) + ' %)' : '') +
            ' · ' + escapar(a.por || '') + ' · ' + escapar(a.en || '') +
            (a.error ? ' · <span class="text-danger">' + escapar(a.error) + '</span>' : '') + '</div>').join('') + '</div>';
    }

    function pintar(f, conservarTexto) {
        const texto = conservarTexto ? ($('#reclamo-texto').val() || '') : '';
        actual = f;
        $('#modal-reclamo-ficha-titulo').text('Reclamo ' + f.ml_claim_id + ' · ' + f.comprador);
        const titulo = $panel ? '<h6 class="reclamo-panel-titulo">Reclamo ' + escapar(f.ml_claim_id) + ' · ' + escapar(f.comprador) + '</h6>' : '';

        const ml = (f.titulo || f.descripcion || f.problema)
            ? '<div class="reclamo-ficha-ml">' + (f.titulo ? '<strong>' + escapar(f.titulo) + '</strong>' : '') +
                (f.descripcion ? escapar(f.descripcion) : '') + (f.problema ? '<div class="mt-1 text-muted">' + escapar(f.problema) + '</div>' : '') + '</div>'
            : '';

        $cuerpo().html(titulo +
            '<div class="mb-2">' + insignias(f) + '</div>' +
            '<div id="reclamo-actualizando" class="small text-muted mb-2 ' + (f.releer ? '' : 'd-none') + '"><i class="fas fa-sync fa-spin me-1"></i>Actualizando con Mercado Libre…</div>' +
            '<dl class="reclamo-ficha-datos">' +
                dato('Motivo', escapar(f.motivo) + (f.grupo_texto ? '<br><small class="text-muted">El bot lo entiende como: ' + escapar(f.grupo_texto) + '</small>' : '')) +
                dato('Envío', f.zona && f.zona.texto ? escapar(f.zona.texto) : '') +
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
            ml + primerContactoHtml(f) + propuestaHtml(f) + accionesHechasHtml(f) + enlaces(f, !$panel) +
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
        if ($panel) { $panel.html('<p class="text-muted text-center py-4 mb-0">La ficha está abierta en la ventana.</p>'); $panel = null; }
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

    /** Spec 136: la ficha completa en el panel derecho de la bandeja (pestaña Reclamos). */
    function enPanel(id, $contenedor) {
        $panel = $contenedor;
        actual = null;
        archivos = [];
        $panel.html('<p class="text-muted text-center py-4 mb-0"><i class="fas fa-spinner fa-spin me-1"></i> Cargando el reclamo…</p>');
        return cargar(id).done((f) => {
            if ($panel !== $contenedor) { return; }
            pintar(f); releerSiHaceFalta(f); $(document).trigger('reclamos:cambio');
        }).fail(() => { if ($panel === $contenedor) { $panel.html('<p class="text-danger text-center py-4 mb-0">No se pudo abrir el reclamo.</p>'); } });
    }

    function soltarPanel() { $panel = null; actual = null; }

    // ---- Spec 136: acciones con plata (confirmación en un modal) ----

    function modalAccion() {
        const el = document.getElementById('modal-reclamo-accion');
        return el && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(el) : null;
    }

    function preguntarAccion(accion) {
        if (!actual) { return; }
        const f = actual;
        const $c = $('#modal-reclamo-accion-cuerpo');
        const $ok = $('#btn-reclamo-accion-confirmar').data('accion', accion).prop('disabled', false);
        fotosRevision = [];
        const titulos = {
            aceptar_devolucion: 'Aceptar la devolución', reembolso_parcial: 'Ofrecer un reembolso parcial',
            devolver_dinero: 'Devolver el dinero', revision_ok: 'La devolución llegó bien', revision_falla: 'La devolución llegó con un problema',
        };
        $('#modal-reclamo-accion-titulo').text(titulos[accion] || 'Confirmar');
        $ok.text({ revision_ok: 'Confirmar que llegó bien', revision_falla: 'Mandar a Mercado Libre' }[accion] || titulos[accion]);

        const quien = escapar(f.comprador);
        if (accion === 'aceptar_devolucion') {
            $c.html('<p class="mb-2">Mercado Libre le va a habilitar a <strong>' + quien + '</strong> la devolución del producto.</p>' +
                '<p class="mb-0">Cuando el producto vuelva, Mercado Libre le devuelve el dinero. Esto no se puede deshacer.</p>');
        } else if (accion === 'devolver_dinero') {
            $c.html('<p class="mb-2">Mercado Libre le devuelve <strong>todo el dinero</strong> a ' + quien + ' y el reclamo se cierra. El comprador se queda con el producto.</p>' +
                '<div class="form-check"><input class="form-check-input" type="checkbox" id="reclamo-confirmo"><label class="form-check-label" for="reclamo-confirmo">Sí, quiero devolverle el dinero</label></div>');
        } else if (accion === 'revision_ok') {
            $c.html('<p class="mb-0">Le confirmás a Mercado Libre que el producto volvió bien. Con eso se libera el dinero de la devolución.</p>');
        } else if (accion === 'revision_falla') {
            const motivos = (f.motivos_revision || []).map((m) => '<option value="' + escapar(m.id) + '" data-foto="' + (m.requiere_foto ? 1 : 0) + '">' + escapar(m.texto) + '</option>').join('');
            $c.html('<label class="form-label mb-1" for="reclamo-revision-motivo">Qué pasó</label>' +
                '<select class="form-select form-select-sm mb-2" id="reclamo-revision-motivo"><option value="">Elegí un motivo…</option>' + motivos + '</select>' +
                '<label class="form-label mb-1" for="reclamo-revision-mensaje">Contale a Mercado Libre</label>' +
                '<textarea class="form-control form-control-sm mb-2" id="reclamo-revision-mensaje" rows="3" maxlength="2000"></textarea>' +
                '<label class="btn btn-sm btn-outline-secondary mb-1"><i class="fas fa-camera me-1"></i>Agregar fotos' +
                    '<input type="file" id="reclamo-revision-fotos" class="d-none" multiple accept=".jpg,.jpeg,.png,image/jpeg,image/png"></label>' +
                '<div class="small text-muted" id="reclamo-revision-aviso-foto">Hasta 5 fotos JPG o PNG.</div>' +
                '<div class="d-flex flex-wrap gap-1 mt-1" id="reclamo-revision-lista"></div>');
        } else if (accion === 'reembolso_parcial') {
            $ok.prop('disabled', true);
            $c.html('<p class="text-muted mb-0"><i class="fas fa-spinner fa-spin me-1"></i>Consultando lo que ofrece Mercado Libre…</p>');
            $.getJSON(url(f.id, '/ofertas-reembolso')).done((r) => {
                if (!r.ok || !(r.ofertas || []).length) {
                    $c.html('<p class="text-danger mb-0">' + escapar(r.message || 'Mercado Libre no ofrece reembolsos parciales en este reclamo.') + '</p>');
                    return;
                }
                $c.html('<p class="mb-2">El comprador se queda con el producto y recibe una parte del dinero. Si lo acepta, el reclamo se cierra.</p>' +
                    '<label class="form-label mb-1" for="reclamo-porcentaje">Porcentaje a devolver</label>' +
                    '<select class="form-select form-select-sm" id="reclamo-porcentaje">' + r.ofertas.map((o) =>
                        '<option value="' + escapar(o.porcentaje) + '"' + (r.recomendado && Number(r.recomendado) === Number(o.porcentaje) ? ' selected' : '') + '>' +
                        escapar(o.porcentaje) + ' %' + (o.importe != null ? ' · $ ' + Number(o.importe).toLocaleString('es-AR', { minimumFractionDigits: 2 }) : '') +
                        (r.recomendado && Number(r.recomendado) === Number(o.porcentaje) ? ' (lo que recomienda Mercado Libre)' : '') + '</option>').join('') + '</select>');
                $ok.prop('disabled', false);
            }).fail((x) => $c.html('<p class="text-danger mb-0">' + escapar((x.responseJSON && x.responseJSON.message) || 'No se pudieron consultar las ofertas de Mercado Libre.') + '</p>'));
        }
        const m = modalAccion();
        if (m) { m.show(); }
    }

    function pintarFotosRevision() {
        $('#reclamo-revision-lista').html(fotosRevision.map((a, i) =>
            '<span class="badge bg-light text-dark border"><i class="fas fa-image me-1"></i>' + escapar(a.name) +
            ' <button type="button" class="btn btn-link btn-sm p-0 ms-1 js-revision-quitar" data-i="' + i + '" aria-label="Quitar ' + escapar(a.name) + '"><i class="fas fa-times"></i></button></span>').join(''));
    }

    function confirmarAccion() {
        if (!actual) { return; }
        const accion = $('#btn-reclamo-accion-confirmar').data('accion');
        const datos = new FormData();
        if (accion === 'reembolso_parcial') { datos.append('porcentaje', $('#reclamo-porcentaje').val() || ''); }
        if (accion === 'devolver_dinero') {
            if (!$('#reclamo-confirmo').is(':checked')) { toast('warning', 'Confirmá que querés devolverle el dinero al comprador.'); return; }
            datos.append('confirmo', '1');
        }
        if (accion === 'revision_falla') {
            const $motivo = $('#reclamo-revision-motivo');
            if (!$motivo.val()) { toast('warning', 'Elegí qué pasó con la devolución.'); return; }
            if (!($('#reclamo-revision-mensaje').val() || '').trim()) { toast('warning', 'Contale a Mercado Libre qué pasó.'); return; }
            if ($motivo.find(':selected').data('foto') && !fotosRevision.length) { toast('warning', 'Para este motivo Mercado Libre pide al menos una foto.'); return; }
            datos.append('motivo', $motivo.val());
            datos.append('mensaje', $('#reclamo-revision-mensaje').val().trim());
            fotosRevision.forEach((a) => datos.append('fotos[]', a));
        }
        const id = actual.id;
        const $ok = $('#btn-reclamo-accion-confirmar').prop('disabled', true);
        $.ajax({ url: url(id, '/acciones/' + accion), method: 'POST', data: datos, processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': CSRF } })
            .done((r) => {
                const m = modalAccion();
                if (m) { m.hide(); }
                toast('success', r.message || 'Listo.');
                if (actual && actual.id === id) { pintar(r.ficha); }
                $(document).trigger('reclamos:cambio').trigger('reclamos:ficha', [r.ficha]);
            })
            .fail((x) => toast('error', (x.responseJSON && x.responseJSON.message) || 'No se pudo hacer en Mercado Libre.'))
            .always(() => $ok.prop('disabled', false));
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
        .on('submit', '#form-reclamo-responder', enviar)
        .on('click', '.js-reclamo-accion', function () { preguntarAccion(String($(this).data('accion'))); })
        .on('click', '#btn-reclamo-accion-confirmar', confirmarAccion)
        .on('change', '#reclamo-revision-fotos', function () {
            const elegidas = Array.from(this.files || []);
            this.value = '';
            for (const a of elegidas) {
                const ext = (a.name.split('.').pop() || '').toLowerCase();
                if (!['jpg', 'jpeg', 'png'].includes(ext)) { toast('warning', '«' + a.name + '»: sólo fotos JPG o PNG.'); continue; }
                if (a.size > MAX_BYTES) { toast('warning', '«' + a.name + '» pesa más de 5 MB.'); continue; }
                if (fotosRevision.length >= MAX_ARCHIVOS) { toast('warning', 'Se pueden adjuntar hasta 5 fotos.'); break; }
                fotosRevision.push(a);
            }
            pintarFotosRevision();
        })
        .on('click', '.js-revision-quitar', function () { fotosRevision.splice(Number($(this).data('i')), 1); pintarFotosRevision(); });

    // Con el visor de archivos encima, Bootstrap le saca `modal-open` al body al cerrarlo y la ficha pierde el scroll.
    $(document).on('hidden.bs.modal', '#modal-pdf', function () {
        if ($('#modal-reclamo-ficha').hasClass('show')) { $('body').addClass('modal-open'); }
    });
    $(document).on('hidden.bs.modal', '#modal-reclamo-ficha', function () { if (!$panel) { actual = null; archivos = []; } });
    // El modal de la acción se abre encima de la ficha: al cerrarlo la ficha no puede perder el scroll.
    $(document).on('hidden.bs.modal', '#modal-reclamo-accion', function () {
        if ($('#modal-reclamo-ficha').hasClass('show')) { $('body').addClass('modal-open'); }
    });

    window.ReclamoFicha = { abrir, resumen, enPanel, soltarPanel };
})();
