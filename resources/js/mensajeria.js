/**
 * Mensajería de Mercado Libre (spec 032): bandeja server-side (DataTables,
 * estilizada como lista de conversaciones), detalle por AJAX, polling de
 * actualizaciones y envío de respuesta. Todo por AJAX, sin recarga de página.
 *
 * Spec 124: tiempo real (consulta de novedades cada 5 s, sin recargar: lista, chat abierto,
 * campanita, fila resaltada y pendientes en el título de la pestaña) y panel lateral con la
 * venta asociada (post-venta) o el producto (pregunta).
 *
 * Spec 126: sugerencias del bot (una persona las envía) y gestiones pendientes; las dos vienen
 * con la conversación y se refrescan con la misma consulta de novedades.
 *
 * Spec 127: la sugerencia puede traer la factura adjunta (se ve, se puede quitar y viaja con el
 * mensaje), y los archivos de los mensajes se ven en el chat.
 *
 * Spec 129: filtros por estado, tipo y gestión, y buscador en todos los datos de la conversación.
 * Los resuelve el servidor; no se recuerdan al volver a entrar, para no esconder mensajes nuevos.
 *
 * En el celular funciona como WhatsApp: la lista sola y, al tocar una conversación, ésta a pantalla
 * completa; se vuelve con la flecha o con "atrás" del teléfono.
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    if (!$) {
        console.error('[mensajeria] jQuery no está disponible.');
        return;
    }

    const cfg = window.MensajeriaConfig || {};
    const rutas = cfg.rutas || {};

    if (window.toastr) {
        window.toastr.options = {
            closeButton: true, progressBar: true, positionClass: 'toast-top-right',
            preventDuplicates: true, newestOnTop: true, timeOut: 4000, extendedTimeOut: 1500,
        };
    }
    function toast(tipo, mensaje, titulo) {
        if (window.toastr && window.toastr[tipo]) {
            window.toastr[tipo](mensaje, titulo || '');
        } else {
            console.log('[mensajeria][' + tipo + ']', mensaje);
        }
    }

    const CSRF = $('meta[name="csrf-token"]').attr('content');
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': CSRF } });

    const POLL_MS = 5000;
    // Cada cuánto se le pregunta a Mercado Libre por lo que se contestó desde allá (no lo avisa).
    const RELEER_MS = 10000;
    // Lo que acepta Mercado Libre: 350 en post-venta, 2000 en preguntas (spec 126).
    const maxCaracteres = () => (conversacionActualTipo === 'post_venta' ? 350 : 2000);
    let tabla = null;
    let pestanaActual = null;   // spec 136: preguntas | post_venta | reclamos (null = la elige el servidor)
    let reclamoPanelId = null;  // reclamo abierto en el panel derecho
    let conversacionActualId = null;
    let conversacionActualTipo = null;
    let conversacionActualEstado = null;
    // Spec 134: reclamo abierto de la conversación; su ficha reemplaza el aviso de bloqueo.
    let reclamoActualId = null;
    let reclamoPintado = null;
    let ultimaActualizacion = null;
    // Spec 124: ids de mensajes ya vistos (el cursor se solapa 2 s y puede repetir alguno) y
    // conversaciones con novedades todavía no abiertas (se resaltan en la lista).
    const mensajesVistos = new Set();
    const conversacionesNuevas = new Set();
    const tituloBase = document.title;

    // Spec 126: sugerencias vigentes de la conversación abierta (vienen con ella), cuál se usó y
    // qué texto quedó a medio escribir en cada conversación: si se cambia de chat, el borrador no
    // se puede mandar a otro comprador.
    let sugerenciasActuales = [];
    let sugerenciaSeleccionadaId = null;
    // Spec 127: la respuesta que se está por enviar lleva las facturas de la sugerencia elegida.
    let conFactura = false;
    // La factura de la venta, para adjuntarla a mano aunque no la traiga una sugerencia.
    let facturaDisponible = null;
    let facturaAMano = false;
    let conversacionRespondida = false;
    let conversacionPendiente = false;
    let gestionesAbiertas = [];
    const enviando = new Set(); // ids de conversaciones con un envío en curso
    let conversacionPintadaId = null;
    const borradores = {};
    let ultimoMensajeId = null; // el último a la vista: es el que se da por resuelto (spec 130)

    function escapeHtml(texto) {
        return $('<div>').text(texto == null ? '' : String(texto)).html();
    }

    function iniciales(nombre) {
        const limpio = (nombre || '').trim();
        if (!limpio) { return '?'; }
        const partes = limpio.split(/\s+/);
        return (partes[0][0] + (partes[1] ? partes[1][0] : '')).toUpperCase();
    }

    /** Color del avatar: siempre el mismo para el mismo comprador. */
    function tonoAvatar(nombre) {
        let suma = 0;
        for (const letra of String(nombre || '')) { suma += letra.charCodeAt(0); }
        return 'tono-' + (suma % 6);
    }

    $(function () {
        inicializarListado();
        inicializarBuscador();
        inicializarFormularioRespuesta();
        inicializarSugerencia();
        inicializarResolver();
        inicializarPantallaCompleta();
        inicializarCampanita();
        iniciarPolling();
    });

    function inicializarListado() {
        const $tabla = $('#tabla-mensajeria');
        if (!$tabla.length) { return; }

        tabla = $tabla.DataTable({
            // processing: false — la tabla se recarga sola cada vez que entra algo (spec 124) y el
            // cartel "Cargando..." parpadearía sobre la lista.
            processing: false, serverSide: true, responsive: false, dom: 'rtip',
            // Spec 136: el orden lo fija el servidor (para responder primero, después lo más reciente).
            ordering: false,
            language: {
                info: 'Mostrando _START_ a _END_ de _TOTAL_', infoEmpty: 'Sin resultados',
                infoFiltered: '(de _MAX_ en total)',
                zeroRecords: '<div class="mensajeria-sin-resultados"><p>Nada coincide con la búsqueda.</p>' +
                    '<button type="button" class="btn btn-sm mensajeria-btn-secundario js-quitar-filtros">Borrar la búsqueda</button></div>',
                emptyTable: 'No hay nada en esta pestaña',
                paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' },
                processing: 'Cargando...',
            },
            ajax: {
                url: rutas.datatable,
                data: function (d) { $.extend(d, filtrosPuestos()); },
            },
            columns: [
                { data: null, name: 'comprador', orderable: false, searchable: true,
                    render: (data, type, row) => (row.reclamo !== undefined ? renderFilaReclamo(row) : renderFilaConversacion(row)) },
                { data: 'estado', name: 'estado', orderable: false, searchable: false, visible: false, defaultContent: '' },
                { data: 'ultimo_mensaje_en', name: 'ultimo_mensaje_en', orderable: false, searchable: false, visible: false, defaultContent: '' },
            ],
            // Al recargar sola, la lista conserva la conversación abierta y resalta las nuevas.
            createdRow: function (fila, datos) {
                if (datos.reclamo !== undefined) {
                    if (datos.id === reclamoPanelId) { $(fila).addClass('mensajeria-fila-activa'); }
                    return;
                }
                if (datos.id === conversacionActualId) { $(fila).addClass('mensajeria-fila-activa'); }
                if (conversacionesNuevas.has(datos.id)) { $(fila).addClass('mensajeria-fila-nueva'); }
            },
        });

        $('#tabla-mensajeria tbody').on('click', 'tr', function () {
            const fila = tabla.row(this).data();
            if (!fila) { return; }

            if (fila.reclamo !== undefined) {
                $('#tabla-mensajeria tbody tr').removeClass('mensajeria-fila-activa');
                $(this).addClass('mensajeria-fila-activa');
                abrirReclamoEnPanel(fila.id);
                return;
            }

            $('#tabla-mensajeria tbody tr').removeClass('mensajeria-fila-activa');
            $(this).addClass('mensajeria-fila-activa').removeClass('mensajeria-fila-nueva');
            conversacionesNuevas.delete(fila.id);

            // El panel lateral mostraba la conversación anterior: se cierra al cambiar.
            const panel = document.getElementById('mensajeria-contexto');
            if (panel && window.bootstrap) { window.bootstrap.Offcanvas.getOrCreateInstance(panel).hide(); }

            entrarAlChat(fila.id, fila.comprador);
            abrirConversacion(fila.id);
        });
    }

    // ---- Celular: la conversación a pantalla completa ----

    const esCelular = () => window.matchMedia('(max-width: 991.98px)').matches;
    const chatAbierto = () => document.body.classList.contains('mensajeria-chat-abierto');
    const chatDelHistorial = () => Number((window.history.state || {}).mensajeriaChat) || null;

    /** Muestra el chat ya, con el nombre, mientras se cargan los mensajes. El estilo sólo actúa en el celular. */
    function entrarAlChat(id, nombre) {
        const estabaAbierto = chatAbierto();
        document.body.classList.add('mensajeria-chat-abierto');
        if (!esCelular()) { return; }

        // Una entrada en el historial, para que "atrás" vuelva a la lista y no salga de la pantalla.
        if (chatDelHistorial() !== id) {
            window.history[estabaAbierto && chatDelHistorial() ? 'replaceState' : 'pushState']({ mensajeriaChat: id }, '');
        }
        ajustarAlto();
        $('#mensajeria-sin-seleccion').addClass('d-none');
        $('#mensajeria-conversacion').removeClass('d-none').addClass('d-flex mensajeria-cargando');
        $('#mensajeria-conversacion-avatar').attr('class', 'mensajeria-avatar ' + tonoAvatar(nombre)).text(nombre ? iniciales(nombre) : '');
        $('#mensajeria-conversacion-titulo').text(nombre || 'Cargando…');
        $('#mensajeria-conversacion-subtitulo').text('');
        $('#mensajeria-mensajes').html('<div class="m-auto" role="status"><i class="fas fa-spinner fa-spin me-1"></i> Cargando…</div>');
    }

    /** De vuelta en la lista no hay conversación abierta: lo que entre se marca como nuevo. Lo escrito queda. */
    function salirDelChat() {
        document.body.classList.remove('mensajeria-chat-abierto', 'mensajeria-teclado');
        conversacionActualId = null;
        $('#tabla-mensajeria tbody tr').removeClass('mensajeria-fila-activa');
        $('#mensajeria-conversacion').removeClass('d-flex mensajeria-cargando').addClass('d-none');
        $('#mensajeria-sin-seleccion').removeClass('d-none');
    }

    function volverALaLista() {
        if (chatDelHistorial()) { window.history.back(); } else { salirDelChat(); }
    }

    /** Alto que queda a la vista: el teclado del teléfono tapa la página sin achicarla. */
    function ajustarAlto() {
        const vista = window.visualViewport;
        if (!vista || !chatAbierto() || !esCelular() || vista.scale > 1.01) { return; }
        const $chat = $('#mensajeria-mensajes');
        const alFinal = $chat[0].scrollHeight - $chat[0].scrollTop - $chat[0].clientHeight < 40;

        document.body.style.setProperty('--msj-arriba', vista.offsetTop + 'px');
        document.body.style.setProperty('--msj-alto', vista.height + 'px');
        document.body.classList.toggle('mensajeria-teclado',
            document.activeElement === $('#mensajeria-texto-respuesta')[0] && vista.height < document.documentElement.clientHeight - 150);
        if (alFinal) { $chat.scrollTop($chat[0].scrollHeight); }
    }

    function inicializarPantallaCompleta() {
        $('#btn-mensajeria-volver').on('click', volverALaLista);
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', ajustarAlto);
            window.visualViewport.addEventListener('scroll', ajustarAlto);
        }

        window.addEventListener('popstate', function () {
            const id = chatDelHistorial();
            if (id) {
                if (id !== conversacionActualId) { entrarAlChat(id); abrirConversacion(id); }
                return;
            }
            if (!chatAbierto() || !esCelular()) { return; }

            // Con algo abierto encima del chat, "atrás" cierra eso primero.
            const encima = document.querySelector('.modal.show, #mensajeria-contexto.show');
            if (encima && window.bootstrap && conversacionActualId) {
                const tipo = encima.classList.contains('modal') ? window.bootstrap.Modal : window.bootstrap.Offcanvas;
                tipo.getOrCreateInstance(encima).hide();
                window.history.pushState({ mensajeriaChat: conversacionActualId }, '');
                return;
            }
            salirDelChat();
        });

        // Al recargar con un chat abierto, se vuelve a ese chat.
        const id = chatDelHistorial();
        if (id && esCelular()) { entrarAlChat(id); abrirConversacion(id); }
    }

    function filtrosPuestos() {
        return { pestana: pestanaActual || '' };
    }

    /** Spec 136: marca la pestaña y, si cambia entre conversaciones y reclamos, cambia la fuente de la tabla. */
    function elegirPestana(pestana, recargar) {
        const antes = pestanaActual;
        pestanaActual = pestana;
        $('.js-pestana').each(function () {
            const activa = $(this).data('pestana') === pestana;
            $(this).toggleClass('activo', activa).attr('aria-selected', String(activa));
        });
        $('#mensajeria-buscador').attr('placeholder', pestana === 'reclamos'
            ? 'Comprador, N° de reclamo, N° de venta o producto' : 'Comprador, N° de venta, producto o texto');
        if (!tabla) { return; }
        const url = pestana === 'reclamos' ? rutas.reclamosBandeja : rutas.datatable;
        if (tabla.ajax.url() !== url) {
            tabla.ajax.url(url).load();
        } else if (recargar || antes !== pestana) {
            tabla.draw();
        }
    }

    function pintarCantidad($el, cantidad) {
        $el.text(cantidad || '').toggleClass('d-none', !cantidad);
    }

    function pintarContadores(contadores) {
        if (!contadores) { return; }
        ['preguntas', 'post_venta', 'reclamos'].forEach((p) => pintarCantidad($('[data-cantidad="' + p + '"]'), contadores[p]));
    }

    function inicializarBuscador() {
        let temporizador = null;

        $('.js-pestana').on('click', function () {
            elegirPestana(String($(this).data('pestana')), true);
        });
        $('#mensajeria-buscador').on('input', function () {
            const valor = $(this).val();
            clearTimeout(temporizador);
            temporizador = setTimeout(function () {
                if (tabla) { tabla.search(valor).draw(); }
            }, 300);
        });
        $('#tabla-mensajeria').on('click', '.js-quitar-filtros', function () {
            clearTimeout(temporizador);
            $('#mensajeria-buscador').val('');
            if (tabla) { tabla.search('').draw(); }
        }).on('xhr.dt', function (e, settings, json) {
            if (!json) { return; }
            pintarContadores(json.contadores);
            // Sin pestaña elegida, el servidor elige la primera con algo para responder.
            if (!pestanaActual && json.pestana_elegida) {
                setTimeout(() => elegirPestana(json.pestana_elegida, false), 0);
            }
        });
    }

    /** Spec 136: la pestaña Reclamos muestra la ficha en el panel derecho (en el celular, en la ventana). */
    function abrirReclamoEnPanel(id) {
        if (!window.ReclamoFicha) { return; }
        if (esCelular() || !window.ReclamoFicha.enPanel) { window.ReclamoFicha.abrir(id); return; }
        reclamoPanelId = id;
        conversacionActualId = null;
        const panel = document.getElementById('mensajeria-contexto');
        if (panel && window.bootstrap) { window.bootstrap.Offcanvas.getOrCreateInstance(panel).hide(); }
        $('#mensajeria-sin-seleccion').addClass('d-none');
        $('#mensajeria-conversacion').removeClass('d-flex mensajeria-cargando').addClass('d-none');
        window.ReclamoFicha.enPanel(id, $('#mensajeria-reclamo-panel').removeClass('d-none'));
    }

    function cerrarReclamoEnPanel() {
        if (!reclamoPanelId) { return; }
        reclamoPanelId = null;
        if (window.ReclamoFicha && window.ReclamoFicha.soltarPanel) { window.ReclamoFicha.soltarPanel(); }
        $('#mensajeria-reclamo-panel').addClass('d-none').empty();
    }

    function renderFilaReclamo(row) {
        const nombre = row.comprador || 'Comprador';
        const est = row.estado_bandeja || {};
        return '' +
            '<div class="mensajeria-fila">' +
                '<div class="mensajeria-avatar ' + tonoAvatar(nombre) + '">' + escapeHtml(iniciales(nombre)) + '</div>' +
                '<div class="mensajeria-fila-texto">' +
                    '<div class="mensajeria-fila-nombre">' + escapeHtml(nombre) + '</div>' +
                    '<div class="mensajeria-fila-preview"><i class="fas fa-triangle-exclamation me-1" title="Reclamo"></i>' + escapeHtml(row.motivo || '') +
                        (row.producto ? ' · ' + escapeHtml(row.producto) : '') + '</div>' +
                    (est.motivo ? '<span class="mensajeria-motivo">' + escapeHtml(est.motivo) + '</span>' : '') +
                    (row.primer_contacto === 'enviado' ? '<span class="mensajeria-motivo"><i class="fas fa-robot me-1"></i>El bot ya le escribió</span>' : '') +
                '</div>' +
                '<div class="mensajeria-fila-meta">' +
                    '<span class="badge mensajeria-badge-estado mensajeria-badge-' + escapeHtml(est.clave || '') + '">' + escapeHtml(est.etiqueta || '') + '</span>' +
                    '<span class="mensajeria-fila-fecha">' + escapeHtml(row.fecha || '') + '</span>' +
                '</div>' +
            '</div>';
    }

    function renderFilaConversacion(row) {
        const nombre = row.comprador || 'Comprador';
        const preview = row.ultimo_mensaje || row.referencia || '';

        return '' +
            '<div class="mensajeria-fila">' +
                '<div class="mensajeria-avatar ' + tonoAvatar(nombre) + '">' + escapeHtml(iniciales(nombre)) + '</div>' +
                '<div class="mensajeria-fila-texto">' +
                    '<div class="mensajeria-fila-nombre">' + escapeHtml(nombre) + '</div>' +
                    '<div class="mensajeria-fila-preview">' +
                        ({ pregunta: '<i class="fas fa-question-circle me-1" title="Pregunta"></i>',
                            compra: '<i class="fas fa-truck me-1" title="Compra nuestra"></i>' }[row.tipo]
                            || '<i class="fas fa-shopping-bag me-1" title="Post-venta"></i>') + escapeHtml(preview) + '</div>' +
                    (row.tipo === 'compra'
                        ? '<div class="mensajeria-fila-gestiones"><span class="badge mensajeria-badge-compra">Compra a un vendedor</span></div>' : '') +
                    ((row.gestiones || []).length
                        ? '<div class="mensajeria-fila-gestiones">' + row.gestiones.map((g) =>
                            '<span class="badge mensajeria-badge-gestion">' + escapeHtml(g.etiqueta) + '</span>').join('') + '</div>'
                        : '') +
                    (row.factura_lista
                        ? '<div class="mensajeria-fila-gestiones"><span class="badge mensajeria-badge-factura"><i class="fas fa-file-invoice me-1"></i>Factura lista para enviar</span></div>' : '') +
                    (row.estado_bandeja && row.estado_bandeja.motivo ? '<span class="mensajeria-motivo">' + escapeHtml(row.estado_bandeja.motivo) + '</span>' : '') +
                '</div>' +
                '<div class="mensajeria-fila-meta">' +
                    badgeBandeja(row.estado_bandeja, row.bloqueo_ml) +
                    '<span class="mensajeria-fila-fecha">' + escapeHtml(row.ultimo_mensaje_en || '') + '</span>' +
                '</div>' +
            '</div>';
    }

    /** Spec 136: un solo estado por fila (Para responder, Respondió el bot, Resuelta por el bot…). */
    function badgeBandeja(est, motivoBloqueo) {
        if (!est) { return ''; }
        if (est.clave === 'bloqueada') {
            return '<span class="badge mensajeria-badge-estado ' + claseBadgeBloqueo(motivoBloqueo) + '"><i class="fas fa-lock me-1"></i>' + escapeHtml(est.etiqueta) + '</span>';
        }
        const icono = ['respondio_bot', 'resuelta_bot', 'bot_respondiendo'].includes(est.clave) ? '<i class="fas fa-robot me-1"></i>' : '';
        return '<span class="badge mensajeria-badge-estado mensajeria-badge-' + escapeHtml(est.clave) + '">' + icono + escapeHtml(est.etiqueta) + '</span>';
    }

    /** Si Mercado Libre bloqueó la conversación, eso dice más que "Pendiente": reclamo, venta cancelada… */
    function badgeEstado(estado, motivoBloqueo, etiquetaBloqueo) {
        if (etiquetaBloqueo) {
            return '<span class="badge mensajeria-badge-estado ' + claseBadgeBloqueo(motivoBloqueo) + '"><i class="fas fa-lock me-1"></i>' + escapeHtml(etiquetaBloqueo) + '</span>';
        }
        return '<span class="badge ' + claseBadgeEstado(estado) + ' mensajeria-badge-estado">' + etiquetaEstado(estado) + '</span>';
    }
    /** Reclamo y mediación son urgentes (bajan la reputación); el resto es informativo. */
    function claseBadgeBloqueo(motivo) {
        return ['blocked_by_claim', 'blocked_by_mediation'].includes(motivo) ? 'mensajeria-badge-reclamo' : 'mensajeria-badge-bloqueada';
    }
    function pintarEstadoCabecera(estado, motivoBloqueo, etiquetaBloqueo) {
        $('#mensajeria-conversacion-estado').replaceWith($(badgeEstado(estado, motivoBloqueo, etiquetaBloqueo)).attr('id', 'mensajeria-conversacion-estado'));
    }

    function claseBadgeEstado(estado) {
        return { pendiente: 'mensajeria-badge-pendiente', respondida: 'mensajeria-badge-respondida', resuelta: 'mensajeria-badge-resuelta', cerrada: 'mensajeria-badge-cerrada' }[estado] || 'bg-light';
    }
    function etiquetaEstado(estado) {
        return { pendiente: 'Pendiente', respondida: 'Respondida', resuelta: 'Resuelta', cerrada: 'Cerrada' }[estado] || estado || '';
    }

    function abrirConversacion(id) {
        cerrarReclamoEnPanel();
        conversacionActualId = id;

        $.get(rutas.show + '/' + id).done(function (resp) {
            // Si mientras tanto se abrió otra conversación, esta respuesta ya no va.
            if (!resp.ok || id !== conversacionActualId) { return; }
            renderizarConversacion(resp.conversacion);
            marcarVista();
        }).fail(function () {
            toast('error', 'No se pudo cargar la conversación.');
            // En el celular no puede quedar una pantalla cargando para siempre.
            if (id === conversacionActualId && $('#mensajeria-conversacion').hasClass('mensajeria-cargando')) { volverALaLista(); }
        });
    }

    // Con la pestaña oculta nadie la vio: queda sin leer hasta volver.
    function marcarVista() {
        if (conversacionActualId && !document.hidden) { $(document).trigger('mensajes:vista', [conversacionActualId]); }
    }

    /** Desde la campanita: en esta misma pantalla se abre sin recargar. */
    function abrirDesdeCampanita(id) {
        conversacionesNuevas.delete(id);
        entrarAlChat(id);
        abrirConversacion(id);
        if (tabla) { tabla.ajax.reload(null, false); }
    }

    // Spec 136: una acción en un reclamo cambia su estado en la pestaña.
    $(document).on('reclamos:cambio', function () {
        if (tabla && pestanaActual === 'reclamos') { tabla.ajax.reload(null, false); }
    });

    function inicializarCampanita() {
        $(document).on('click', '.js-notif-mensaje', function (e) {
            if (e.ctrlKey || e.metaKey || e.shiftKey) { return; }
            e.preventDefault();
            abrirDesdeCampanita(Number($(this).data('conversacion')));
            const boton = document.getElementById('notif-mensajes-toggle');
            if (boton && window.bootstrap) { window.bootstrap.Dropdown.getOrCreateInstance(boton).hide(); }
        });
        document.addEventListener('visibilitychange', marcarVista);

        const url = new URL(window.location.href);
        const id = Number(url.searchParams.get('conversacion'));
        if (id) {
            url.searchParams.delete('conversacion');
            window.history.replaceState(null, '', url);
            abrirDesdeCampanita(id);
        }

        // Spec 134: desde la barra de reclamos o la venta. Si tiene conversación se abre también.
        const reclamo = Number(url.searchParams.get('reclamo'));
        if (reclamo && window.ReclamoFicha) {
            url.searchParams.delete('reclamo');
            window.history.replaceState(null, '', url);
            $.getJSON(window.ReclamoFichaConfig.base + '/' + reclamo).done(function (r) {
                if (r.ficha && r.ficha.conversacion_id) { abrirDesdeCampanita(Number(r.ficha.conversacion_id)); }
            });
            window.ReclamoFicha.abrir(reclamo);
        }
    }

    /**
     * Mercado Libre bloquea la mensajería de una venta con reclamo abierto o cancelada: se avisa y
     * no se deja escribir, en vez de dejar mandar algo que vuelve con "falta de permisos".
     */
    function pintarBloqueo(bloqueo, esCompra) {
        const conReclamo = !!reclamoActualId && !esCompra;
        $('#form-responder-mensajeria').toggleClass('d-none', esCompra || !!bloqueo || conReclamo);
        $('#mensajeria-aviso-bloqueo').toggleClass('d-none', !bloqueo || conReclamo);
        $('#mensajeria-aviso-bloqueo-texto').text(bloqueo || '');
        $('#mensajeria-reclamo').toggleClass('d-none', !conReclamo);
    }

    /** Spec 134: el recuadro del reclamo se pide una vez por conversación (los repintados no lo vuelven a pedir). */
    function pintarReclamo(conversacionId) {
        const clave = reclamoActualId ? conversacionId + ':' + reclamoActualId : null;
        if (!clave || clave === reclamoPintado || !window.ReclamoFicha) { if (!clave) { reclamoPintado = null; } return; }
        reclamoPintado = clave;
        const $caja = $('#mensajeria-reclamo').html('<span class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Cargando el reclamo…</span>');
        window.ReclamoFicha.resumen(reclamoActualId, $caja).fail(function () {
            $caja.html('<i class="fas fa-lock me-1"></i> Esta venta tiene un reclamo abierto: Mercado Libre cerró los mensajes.');
        });
    }

    /** Lo guardado puede tener unos minutos: se vuelve a preguntar sin demorar la apertura. */
    function consultarBloqueo(id) {
        $.get(rutas.show + '/' + id + '/bloqueo').done(function (resp) {
            if (resp.ok && id === conversacionActualId && conversacionActualTipo !== 'compra') {
                pintarBloqueo(resp.bloqueo, false);
                pintarEstadoCabecera(conversacionActualEstado, resp.motivo, resp.etiqueta);
            }
        });
    }

    function renderizarConversacion(conversacion) {
        conversacionActualTipo = conversacion.tipo;
        conversacionActualEstado = conversacion.estado;
        $('#btn-mensajeria-contexto')
            .html({ pregunta: '<i class="fas fa-box-open me-1"></i> Ver producto', compra: '<i class="fas fa-truck me-1"></i> Ver compra' }[conversacion.tipo]
                || '<i class="fas fa-receipt me-1"></i> Ver venta');
        // En una compra del otro lado hay un vendedor: Mercado Libre sólo deja contestarle desde allá.
        const esCompra = conversacion.tipo === 'compra';
        $('#mensajeria-aviso-compra').toggleClass('d-none', !esCompra);
        reclamoActualId = conversacion.reclamo_id || null;
        pintarBloqueo(conversacion.bloqueo, esCompra);
        pintarReclamo(conversacion.id);
        if (!esCompra && conversacion.tipo !== 'pregunta') { consultarBloqueo(conversacion.id); }
        (conversacion.mensajes || []).forEach((m) => mensajesVistos.add(m.id));
        $('#mensajeria-sin-seleccion').addClass('d-none');
        $('#mensajeria-conversacion').removeClass('d-none mensajeria-cargando').addClass('d-flex');

        const referencia = conversacion.tipo === 'pregunta'
            ? (conversacion.publicacion_producto && conversacion.publicacion_producto.producto
                ? conversacion.publicacion_producto.producto.nombre
                : conversacion.publicacion_id_ml)
            : esCompra ? 'Compra nuestra a este vendedor · ' + conversacion.pack_id_ml
            : (conversacion.orden ? 'Orden ' + conversacion.orden.ml_order_id : (conversacion.pack_id_ml ? 'Pack ' + conversacion.pack_id_ml + ' (sin sincronizar)' : '—'));

        const nombre = conversacion.comprador_nickname || conversacion.comprador_ml_id;

        $('#mensajeria-conversacion-avatar').attr('class', 'mensajeria-avatar ' + tonoAvatar(nombre)).text(iniciales(nombre));
        $('#mensajeria-conversacion-titulo').text(nombre);
        $('#mensajeria-conversacion-subtitulo').text((referencia || '') + (conversacion.zona && conversacion.zona.texto ? ' · ' + conversacion.zona.texto : ''));
        if (conversacion.estado_bandeja && !conversacion.bloqueo_etiqueta) {
            $('#mensajeria-conversacion-estado').replaceWith($(badgeBandeja(conversacion.estado_bandeja)).attr('id', 'mensajeria-conversacion-estado'));
        } else {
            pintarEstadoCabecera(conversacion.estado, conversacion.bloqueo_ml, conversacion.bloqueo_etiqueta);
        }

        ultimoMensajeId = conversacion.ultimo_mensaje_id;
        conversacionPendiente = conversacion.estado === 'pendiente';
        gestionesAbiertas = (conversacion.gestiones || []).filter((g) => g.estado === 'abierta');
        $('#btn-mensajeria-resolver').toggleClass('d-none', !ultimoMensajeId || !(conversacionPendiente || gestionesAbiertas.length));
        $('#mensajeria-resuelta').toggleClass('d-none', conversacion.estado !== 'resuelta');
        $('#mensajeria-resuelta-detalle').text(conversacion.resuelta_por_bot
            ? 'La resolvió el bot el ' + formatearDia(conversacion.resuelta_en) + ' ' + formatearHora(conversacion.resuelta_en) + ': era un mensaje de cierre, no hacía falta contestar.'
            : 'Resuelta el ' + formatearDia(conversacion.resuelta_en) + ' ' + formatearHora(conversacion.resuelta_en) +
                (conversacion.resuelta_por ? ' por ' + conversacion.resuelta_por : '') + ', sin enviar respuesta.');

        pintarMensajes(conversacion.mensajes || []);

        conversacionRespondida = conversacion.estado === 'respondida' || conversacion.estado === 'cerrada';

        cambiarBorrador(conversacion.id);

        sugerenciasActuales = conversacion.sugerencias || [];
        facturaDisponible = conversacion.factura || null;
        if (facturaAMano && !facturaDisponible) {
            facturaAMano = conFactura = false;
            if (!enviando.has(conversacion.id)) { toast('warning', 'La factura que ibas a enviar ya no está disponible.'); }
        }
        // Repintar la misma conversación no puede perder cuál sugerencia se está por enviar.
        if (!sugerenciasActuales.some((x) => x.id === sugerenciaSeleccionadaId && x.estado === 'lista' && !x.factura_invalida)) {
            const llevabaFactura = conFactura && !facturaAMano;
            sugerenciaSeleccionadaId = null;
            conFactura = facturaAMano;
            // La factura que iba a mandar dejó de corresponder: el texto que la anuncia no puede quedar.
            if (llevabaFactura && !enviando.has(conversacion.id)) {
                $('#mensajeria-texto-respuesta').val('').trigger('input');
                toast('warning', 'La factura que ibas a enviar ya no está disponible.');
            }
        }
        actualizarCuadro();
        pintarSugerencias(conversacion);
        pintarGestiones(conversacion.gestiones || [], conversacion.estado === 'resuelta');

        // Al final: los paneles de arriba del cuadro achican el chat y taparían el último mensaje.
        const $chat = $('#mensajeria-mensajes');
        $chat.scrollTop($chat[0] ? $chat[0].scrollHeight : 0);
    }

    const sugerenciaSeleccionada = () => sugerenciasActuales.find((x) => x.id === sugerenciaSeleccionadaId) || null;
    const esPosterior = (x) => !!x && x.origen === 'factura_posterior';

    function chipFactura(a, quitar) {
        return '<span class="mensajeria-factura">' +
            '<button type="button" class="mensajeria-factura-ver js-ver-factura" data-url="' + escapeHtml(a.url) + '" data-titulo="' + escapeHtml(a.etiqueta) + '" title="Ver la factura">' +
                '<i class="fas fa-file-pdf me-1"></i>' + escapeHtml(a.etiqueta) + '</button>' +
            (quitar ? '<button type="button" class="mensajeria-factura-quitar js-quitar-factura" title="Quitar la factura" aria-label="Quitar la factura"><i class="fas fa-times"></i></button>' : '') +
        '</span>';
    }

    /** Estado del cuadro de respuesta: habilitado o no, facturas que lleva y "Enviando…". */
    function actualizarCuadro() {
        const x = sugerenciaSeleccionada();
        const saliendo = enviando.has(conversacionActualId);
        // Con la conversación ya respondida sólo se puede mandar la factura prometida.
        const bloqueado = saliendo || (conversacionRespondida && !((esPosterior(x) || facturaAMano) && conFactura));
        const facturas = !conFactura ? [] : (facturaAMano ? (facturaDisponible || {}).adjuntos : (x || {}).adjuntos) || [];

        $('#mensajeria-texto-respuesta').prop('disabled', bloqueado);
        $('#form-responder-mensajeria button[type="submit"]').prop('disabled', bloqueado)
            .html(saliendo ? '<i class="fas fa-spinner fa-spin"></i>' : '<i class="fas fa-paper-plane"></i>');
        // Se quita todo junto: el servidor manda todas las facturas de la compra o ninguna.
        $('#mensajeria-adjuntos-respuesta').toggleClass('d-none', !facturas.length)
            .html(facturas.map((a, i) => chipFactura(a, !saliendo && i === facturas.length - 1)).join(''));
        pintarFacturaDisponible(!!facturaDisponible && !conFactura && !saliendo);
        $('#mensajeria-enviando').toggleClass('d-none', !saliendo)
            .text(facturas.length ? 'Enviando el mensaje con la factura…' : 'Enviando…');
    }

    function pintarFacturaDisponible(mostrar) {
        const f = facturaDisponible;
        const varias = mostrar && f.adjuntos.length > 1;
        $('#mensajeria-factura-disponible').toggleClass('d-none', !mostrar).html(!mostrar ? '' :
            '<strong>' + (f.ya_enviada ? 'Factura ya enviada' : (varias ? 'Facturas disponibles' : 'Factura disponible')) + '</strong>' +
            '<div class="mensajeria-facturas">' + f.adjuntos.map((a) => chipFactura(a, false)).join('') + '</div>' +
            '<button type="button" class="btn btn-sm mensajeria-btn-secundario js-adjuntar-factura"><i class="fas fa-paperclip me-1"></i>' +
                (f.ya_enviada ? 'Adjuntar de nuevo' : 'Adjuntar') + '</button>' +
            (f.aviso ? '<div class="mensajeria-sugerencia-aviso"><i class="fas fa-exclamation-triangle me-1"></i>' + escapeHtml(f.aviso) + '</div>' : ''));
    }

    /** Al pasar a otra conversación guarda lo escrito en la anterior y trae lo de ésta. */
    function cambiarBorrador(id) {
        const $textarea = $('#mensajeria-texto-respuesta');
        if (conversacionPintadaId !== id) {
            if (conversacionPintadaId !== null) {
                borradores[conversacionPintadaId] = { texto: $textarea.val() || '', sugerencia: sugerenciaSeleccionadaId, factura: conFactura, aMano: facturaAMano };
            }
            const b = borradores[id] || { texto: '', sugerencia: null, factura: false, aMano: false };
            $textarea.val(b.texto);
            sugerenciaSeleccionadaId = b.sugerencia;
            conFactura = b.factura;
            facturaAMano = b.aMano;
            conversacionPintadaId = id;
        }
        $textarea.attr('maxlength', maxCaracteres()).trigger('input');
    }

    // ---- Bot: sugerencias y gestiones (spec 126) ----

    /** De dónde salió cada dato de una respuesta encontrada (spec 128). */
    function pintarFuentes(x) {
        if (!(x.fuentes || []).length) { return ''; }
        return '<div class="mensajeria-fuentes"><div class="mensajeria-fuentes-titulo">De dónde sale <span>(consultado el ' +
                formatearDia(x.consultada_en) + ' ' + formatearHora(x.consultada_en) + ')</span></div><ul>' +
            x.fuentes.map((f) => '<li><strong>' + escapeHtml(f.titulo) + ':</strong> <span class="mensajeria-fuente-dato">' + escapeHtml(f.dato) + '</span>' +
                (/^https:\/\/articulo\.mercadolibre\.com\.ar\//.test(f.url || '')
                    ? ' <a href="' + escapeHtml(f.url) + '" target="_blank" rel="noopener">Ver publicación</a>' : '') + '</li>').join('') +
            '</ul></div>';
    }

    function pintarSugerencias(conversacion) {
        const $panel = $('#mensajeria-sugerencia');
        if (!$panel.length) { return; }

        const pendiente = conversacion.estado === 'pendiente';
        const puede = cfg.puedeResponder;

        $('#mensajeria-sugerencias-lista').html(sugerenciasActuales.map(function (x) {
            const boton = (clase, texto, estilo) => (puede
                ? '<button type="button" class="btn btn-sm ' + estilo + ' ' + clase + '" data-id="' + Number(x.id) + '">' + texto + '</button>' : '');
            const caso = '<div class="mensajeria-sugerencia-caso"><i class="fas fa-robot me-1"></i> ' + escapeHtml(esPosterior(x) ? 'La factura ya está lista' : (x.caso_nombre || 'Mensaje del comprador')) + '</div>';
            const aviso = x.aviso ? '<div class="mensajeria-sugerencia-aviso"><i class="fas fa-exclamation-triangle me-1"></i>' + escapeHtml(x.aviso) + '</div>' : '';
            let cuerpo;

            if (x.estado === 'generando') {
                cuerpo = '<i class="fas fa-spinner fa-spin me-1"></i> Generando sugerencia…';
            } else if (x.estado === 'error') {
                cuerpo = escapeHtml(x.error || 'No se pudo generar la sugerencia.') +
                    '<div class="mensajeria-sugerencia-acciones">' + boton('js-reintentar-sugerencia', 'Reintentar', 'mensajeria-btn-secundario') + '</div>';
            } else if (x.estado === 'lista' && x.factura_invalida) {
                // La trae la revisión de facturas cuando se arregle; a mano sólo se puede pedir la otra.
                cuerpo = caso + aviso + (esPosterior(x) || !pendiente ? '' :
                    '<div class="mensajeria-sugerencia-acciones">' + boton('js-reintentar-sugerencia', 'Pedir otra sugerencia', 'mensajeria-btn-secundario') + '</div>');
            } else if (x.estado === 'lista') {
                cuerpo = caso + '<div class="mensajeria-sugerencia-texto">' + escapeHtml(x.texto) + '</div>' +
                    pintarFuentes(x) +
                    ((x.adjuntos || []).length ? '<div class="mensajeria-facturas">' + x.adjuntos.map((a) => chipFactura(a, false)).join('') + '</div>' : '') + aviso +
                    '<div class="mensajeria-sugerencia-acciones">' +
                        boton('js-usar-sugerencia', '<i class="fas fa-reply me-1"></i> Usar sugerencia', 'btn-primary') +
                        boton('js-descartar-sugerencia', 'No corresponde', 'mensajeria-btn-secundario') + '</div>';
            } else if (x.caso === 'pregunta') {
                // Spec 128: no es un problema, sólo no hay texto para proponer.
                const hay = (x.fuentes || []).length > 0;
                cuerpo = (hay ? caso + '<div>No alcanza para contestar, pero encontré esto:</div>' + pintarFuentes(x)
                    : '<div><i class="fas fa-robot me-1"></i> No encontré la respuesta en la publicación ni en el CRM.</div>') +
                    (hay ? '<div class="mensajeria-sugerencia-acciones">' + boton('js-descartar-sugerencia', 'No corresponde', 'mensajeria-btn-secundario') + '</div>' : '');
            } else {
                cuerpo = caso + '<div><strong>Lo tiene que ver una persona.</strong> ' + escapeHtml(x.motivo || '') + '</div>' +
                    '<div class="mensajeria-sugerencia-acciones">' + boton('js-descartar-sugerencia', 'No corresponde', 'mensajeria-btn-secundario') + '</div>';
            }

            const tono = x.caso === 'pregunta' && x.estado === 'persona' ? ' es-neutra'
                : ({ persona: ' es-persona', error: ' es-error' }[x.estado] || '');
            return '<div class="mensajeria-sugerencia-item' + tono + '">' + cuerpo + '</div>';
        }).join(''));

        const pedir = pendiente && puede && !sugerenciasActuales.length && conversacion.tipo !== 'compra';
        $('#btn-pedir-sugerencia').toggleClass('d-none', !pedir);
        $panel.toggleClass('d-none', !sugerenciasActuales.length && !pedir);
    }

    function pintarGestiones(gestiones, conversacionResuelta) {
        $('#mensajeria-gestiones').toggleClass('d-none', !gestiones.length)
            .toggleClass('sin-pendientes', !gestiones.some((g) => g.estado === 'abierta')).html(gestiones.map(function (g) {
            const abierta = g.estado === 'abierta';
            const pie = abierta
                ? 'Desde el ' + formatearDia(g.creada_en) + ' ' + formatearHora(g.creada_en)
                : 'Resuelta el ' + formatearDia(g.cerrada_en) + (g.cerrada_por ? ' por ' + g.cerrada_por : '');

            return '<div class="mensajeria-gestion' + (abierta ? '' : ' es-resuelta') + '">' +
                '<div class="mensajeria-gestion-datos">' +
                    '<span class="badge ' + (abierta ? 'mensajeria-badge-gestion' : 'mensajeria-badge-respondida') + '"><i class="fas ' + escapeHtml(g.icono) + ' me-1"></i>' + escapeHtml(g.etiqueta) + '</span> ' +
                    '<small>' + escapeHtml(pie) + '</small>' +
                    (abierta ? '<details class="mensajeria-gestion-mensaje"><summary>' + escapeHtml(g.detalle) + '</summary>' +
                        '<div class="mensajeria-gestion-detalle">' + escapeHtml(g.detalle) + '</div></details>' : '') +
                    (abierta && g.aviso ? '<div class="mensajeria-gestion-aviso"><i class="fas fa-info-circle me-1"></i>' + escapeHtml(g.aviso) + '</div>' : '') +
                '</div>' +
                // Con la conversación resuelta el único botón para deshacer es "Volver a pendiente".
                (cfg.puedeResponder && !abierta && !conversacionResuelta
                    ? '<button type="button" class="btn btn-sm text-nowrap mensajeria-btn-secundario js-gestion" data-id="' + Number(g.id) + '">' + escapeHtml(g.reabrir) + '</button>'
                    : '') +
            '</div>';
        }).join(''));
    }

    /** Pedido AJAX de una acción sobre la conversación: deshabilita el botón, avisa y repinta la conversación. */
    function accionBot($boton, opciones, exito, fallo) {
        const id = conversacionActualId;
        $boton.prop('disabled', true);

        $.ajax(opciones).done(function () {
            if (exito) { toast('success', exito); }
            if (id === conversacionActualId) { abrirConversacion(id); }
            if (tabla) { tabla.ajax.reload(null, false); }
        }).fail(function (xhr) {
            toast('error', (xhr.responseJSON && xhr.responseJSON.message) || fallo);
            // Cambió mientras se miraba: se muestra lo nuevo.
            if (xhr.status === 409) {
                if (id === conversacionActualId) { abrirConversacion(id); }
                if (tabla) { tabla.ajax.reload(null, false); }
            }
        }).always(function () {
            $boton.prop('disabled', false);
        });
    }

    /** Un solo Resolver para la conversación y lo anotado en ella, y un solo camino para deshacerlo (spec 130). */
    function inicializarResolver() {
        // Con otra conversación cargando, lo que está a la vista todavía es la anterior.
        const lista = () => conversacionActualId && conversacionPintadaId === conversacionActualId && !enviando.has(conversacionActualId);
        const cambiar = function ($boton, visto, datos, exito) {
            accionBot($boton, {
                url: rutas.estado + '/' + visto.id + '/estado', method: 'PATCH',
                data: Object.assign({ ultimo_mensaje_id: visto.ultimo }, datos),
            }, exito, 'No se pudo cambiar el estado.');
        };
        const resolver = ($boton, visto, gestiones) => cambiar($boton, visto, { estado: 'resuelta', gestiones: gestiones },
            visto.pendiente ? 'Conversación resuelta.' : 'Pendiente resuelto.');
        let visto = null; // lo que estaba a la vista al tocar Resolver: un mensaje posterior no se da por visto

        $('#btn-mensajeria-resolver').on('click', function () {
            if (!lista()) { return; }
            visto = { id: conversacionActualId, ultimo: ultimoMensajeId, pendiente: conversacionPendiente };

            // Sólo se pregunta cuando hay algo para decidir.
            if (!gestionesAbiertas.length || (!visto.pendiente && gestionesAbiertas.length === 1)) {
                resolver($(this), visto, gestionesAbiertas.map((g) => g.id));
                return;
            }
            $('#mensajeria-resolver-gestiones').html(gestionesAbiertas.map((g) =>
                '<div class="form-check"><input class="form-check-input" type="checkbox" checked value="' + Number(g.id) + '" id="resolver-gestion-' + Number(g.id) + '">' +
                '<label class="form-check-label" for="resolver-gestion-' + Number(g.id) + '">' + escapeHtml(g.etiqueta) + '</label></div>').join(''));
            $('#modal-mensajeria-resolver').modal('show');
        });
        $('#btn-mensajeria-resolver-confirmar').on('click', function () {
            const hechas = $('#mensajeria-resolver-gestiones input:checked').map((_, el) => Number(el.value)).get();
            if (!visto.pendiente && !hechas.length) {
                toast('warning', 'Marcá qué está hecho.');
                return;
            }
            $('#modal-mensajeria-resolver').modal('hide');
            resolver($('#btn-mensajeria-resolver'), visto, hechas);
        });
        $('#btn-mensajeria-reabrir').on('click', function () {
            if (!lista()) { return; }
            cambiar($(this), { id: conversacionActualId, ultimo: ultimoMensajeId }, { estado: 'pendiente' }, 'La conversación volvió a Pendientes.');
        });
    }

    function inicializarSugerencia() {
        const pedir = function () {
            if (!conversacionActualId) { return; }
            accionBot($(this), { url: rutas.sugerencia + '/' + conversacionActualId + '/sugerencia', method: 'POST' }, null, 'No se pudo pedir la sugerencia.');
        };
        $('#btn-pedir-sugerencia').on('click', pedir);

        $('#mensajeria-sugerencias-lista')
            .on('click', '.js-reintentar-sugerencia', pedir)
            .on('click', '.js-usar-sugerencia', function () {
                const sugerencia = sugerenciasActuales.find((x) => x.id === Number($(this).data('id')));
                if (!sugerencia || sugerencia.estado !== 'lista' || sugerencia.factura_invalida || enviando.has(conversacionActualId)) { return; }
                sugerenciaSeleccionadaId = sugerencia.id;
                facturaAMano = facturaAMano && !(sugerencia.adjuntos || []).length;
                conFactura = facturaAMano || (sugerencia.adjuntos || []).length > 0;
                actualizarCuadro();
                $('#mensajeria-texto-respuesta').val(sugerencia.texto || '').trigger('input').focus();
            })
            .on('click', '.js-descartar-sugerencia', function () {
                accionBot($(this), { url: rutas.descartar + '/' + $(this).data('id') + '/descartar', method: 'POST' },
                    'Sugerencia descartada.', 'No se pudo descartar la sugerencia.');
            });

        $('#mensajeria-conversacion').on('click', '.js-ver-factura', function () {
            verPdf($(this).data('url'), $(this).data('titulo'));
        }).on('click', '.js-adjuntar-factura', function () {
            // Con otra conversación cargando, la factura a la vista todavía es de la anterior.
            if (!facturaDisponible || conversacionPintadaId !== conversacionActualId || enviando.has(conversacionActualId)) { return; }
            // La de la sugerencia elegida, si la trae (se la había quitado); si no, la de la venta.
            facturaAMano = !((sugerenciaSeleccionada() || {}).adjuntos || []).length;
            conFactura = true;
            actualizarCuadro();
            const $texto = $('#mensajeria-texto-respuesta');
            if (!$texto.val().trim()) { $texto.val(facturaDisponible.texto || ''); }
            $texto.trigger('input').focus();
        }).on('click', '.js-quitar-factura', function () {
            // Ya contestada, sin la factura no hay nada para mandar; y el texto que se puso solo se va con ella.
            const posterior = esPosterior(sugerenciaSeleccionada()) || (facturaAMano && (conversacionRespondida
                || $('#mensajeria-texto-respuesta').val() === (facturaDisponible || {}).texto));
            conFactura = facturaAMano = false;
            if (posterior) {
                sugerenciaSeleccionadaId = null;
                $('#mensajeria-texto-respuesta').val('').trigger('input');
            } else {
                toast('warning', 'Se envía sin la factura: revisá que el texto no diga que va adjunta.');
            }
            actualizarCuadro();
            $('#mensajeria-texto-respuesta').focus();
        });

        $('#mensajeria-gestiones').on('click', '.js-gestion', function () {
            accionBot($(this), { url: rutas.gestiones + '/' + $(this).data('id'), method: 'PATCH', data: { estado: 'abierta' } },
                'Pendiente reabierto.', 'No se pudo reabrir.');
        });
    }

    // ---- Archivos de los mensajes (spec 127) ----

    function verPdf(url, titulo) {
        if (window.AppPdf) { window.AppPdf.abrir(url, titulo); } else { window.open(url, '_blank'); }
    }

    const SIN_ARCHIVO = 'Mercado Libre no entregó el archivo.';

    function pintarArchivo(a) {
        const aviso = (texto) => $('<div>').addClass('mensajeria-archivo-aviso').append($('<i>').addClass('fas fa-exclamation-triangle me-1'), document.createTextNode(texto));

        if (a.clase === 'bloqueado') { return aviso('Mercado Libre marcó "' + a.nombre + '" como peligroso: no se puede abrir.'); }

        if (a.clase === 'imagen') {
            const $boton = $('<button type="button">').addClass('mensajeria-archivo-imagen').attr('title', 'Agrandar ' + a.nombre);
            $('<img>').attr({ alt: a.nombre, loading: 'lazy' })
                .on('error', function () { $boton.replaceWith(aviso(SIN_ARCHIVO)); })
                .attr('src', a.url).appendTo($boton);
            return $boton.on('click', function () {
                $('#mensajeria-imagen-titulo').text(a.nombre);
                $('#mensajeria-imagen-grande').attr({ src: a.url, alt: a.nombre });
                window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-mensajeria-imagen')).show();
            });
        }

        const esPdf = a.clase === 'pdf';
        return $('<button type="button">').addClass('mensajeria-archivo').attr('title', (esPdf ? 'Ver ' : 'Descargar ') + a.nombre)
            .append($('<i>').addClass('fas me-2 ' + (esPdf ? 'fa-file-pdf' : 'fa-download')), $('<span>').text(a.nombre))
            .on('click', function () {
                if (esPdf) { verPdf(a.url, a.nombre); return; }
                const $boton = $(this).prop('disabled', true);
                fetch(a.url, { credentials: 'same-origin' })
                    .then((resp) => { if (!resp.ok) { throw new Error(); } return resp.blob(); })
                    .then(function (blob) {
                        const url = URL.createObjectURL(blob);
                        $('<a>').attr({ href: url, download: a.nombre })[0].click();
                        setTimeout(() => URL.revokeObjectURL(url), 10000);
                    })
                    .catch(() => toast('error', SIN_ARCHIVO))
                    .finally(() => $boton.prop('disabled', false));
            });
    }

    function pintarMensajes(mensajes) {
        const $cont = $('#mensajeria-mensajes').empty();
        let fechaAnterior = null;

        mensajes.forEach(function (m) {
            const fechaDia = formatearDia(m.enviado_en);
            if (fechaDia !== fechaAnterior) {
                $cont.append($('<div>').addClass('mensajeria-separador-fecha').text(fechaDia));
                fechaAnterior = fechaDia;
            }

            const esNegocio = m.origen === 'negocio';
            const $fila = $('<div>').addClass('mensajeria-burbuja-fila ' + (esNegocio ? 'es-negocio' : 'es-comprador'));
            const $contenido = $('<div>').addClass('mensajeria-burbuja-contenido');
            const archivos = m.archivos || [];
            // Con los archivos a la vista, la leyenda que los reemplazaba sobra.
            const texto = archivos.length ? String(m.texto || '').replace(cfg.leyendaAdjunto, '').trim() : m.texto;
            const $hora = $('<span>').addClass('mensajeria-burbuja-hora').text(formatearHora(m.enviado_en));

            $contenido.addClass(esNegocio ? 'message-sent' : 'message-received');
            // Specs 131/133: la mandó el bot solo (fuera de horario o respuesta encontrada).
            if (m.automatica) {
                $contenido.append($('<span>').addClass('mensajeria-burbuja-automatica')
                    .html('<i class="fas fa-robot me-1"></i>Respuesta automática del bot'));
            }
            if (texto || !archivos.length) { $contenido.append($('<p>').text(texto)); }
            archivos.forEach((a) => $contenido.append(pintarArchivo(a)));
            $contenido.append($hora);
            $fila.append($contenido);
            $cont.append($fila);
        });
    }

    function formatearDia(iso) {
        if (!iso) { return ''; }
        return new Date(iso).toLocaleDateString('es-AR', { day: '2-digit', month: '2-digit', year: 'numeric' });
    }
    function formatearHora(iso) {
        if (!iso) { return ''; }
        return new Date(iso).toLocaleTimeString('es-AR', { hour: '2-digit', minute: '2-digit' });
    }

    function inicializarFormularioRespuesta() {
        const $textarea = $('#mensajeria-texto-respuesta');
        const $contador = $('.mensajeria-contador-caracteres');

        $textarea.on('input', function () {
            const $el = $(this);
            $el.css('height', 'auto').css('height', Math.min($el[0].scrollHeight, 96) + 'px');
            $contador.text($el.val().length + ' / ' + maxCaracteres());
            // Borró todo: lo que escriba ahora ya no sale de la sugerencia.
            if (!$el.val() && !conFactura) { sugerenciaSeleccionadaId = null; }
        });

        $('#form-responder-mensajeria').on('submit', function (e) {
            e.preventDefault();

            // Con otra conversación cargando, el texto a la vista todavía es de la anterior.
            if (!conversacionActualId || conversacionPintadaId !== conversacionActualId) { return; }

            const id = conversacionActualId;
            const texto = $textarea.val();
            if (enviando.has(id)) { return; }

            const datos = { texto: texto };
            if (sugerenciaSeleccionadaId) { datos.sugerencia_id = sugerenciaSeleccionadaId; }
            if (conFactura) { datos.adjuntar_factura = 1; }
            enviando.add(id);
            actualizarCuadro();

            $.post(rutas.responder + '/' + id + '/responder', datos)
                .done(function () {
                    toast('success', 'Respuesta enviada.');
                    delete borradores[id];
                    if (conversacionPintadaId === id) {
                        conFactura = facturaAMano = false;
                        $textarea.val('').css('height', 'auto');
                        $contador.text('0 / ' + maxCaracteres());
                        sugerenciaSeleccionadaId = null;
                    }
                    if (conversacionActualId === id) { abrirConversacion(id); }
                    if (tabla) { tabla.ajax.reload(null, false); }
                })
                .fail(function (xhr) {
                    const mensaje = (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo enviar la respuesta.';
                    toast('error', mensaje);
                    // Lo escrito queda; lo que se puede mandar pudo haber cambiado.
                    const bloqueada = !!(xhr.responseJSON && xhr.responseJSON.bloqueada);
                    if ((datos.adjuntar_factura || bloqueada) && conversacionActualId === id) { abrirConversacion(id); }
                })
                .always(function () {
                    enviando.delete(id);
                    actualizarCuadro();
                });
        });
    }

    function actualizarTitulo(pendientes) {
        document.title = (pendientes > 0 ? '(' + pendientes + ') ' : '') + tituloBase;
    }

    function consultarNovedades() {
        return $.get(rutas.actualizaciones, ultimaActualizacion ? { desde: ultimaActualizacion } : {})
            .done(function (resp) {
                if (!resp.ok) { return; }
                const primeraVez = ultimaActualizacion === null;
                ultimaActualizacion = resp.ahora;
                actualizarTitulo(resp.pendientes || 0);
                pintarContadores(resp.contadores);

                if (primeraVez) { return; }

                const nuevos = (resp.mensajes || []).filter((m) => !mensajesVistos.has(m.id));
                nuevos.forEach(function (m) {
                    mensajesVistos.add(m.id);
                    if (m.origen === 'comprador' && m.ml_conversacion_id !== conversacionActualId) {
                        conversacionesNuevas.add(m.ml_conversacion_id);
                    }
                });

                const huboCambios = (resp.conversaciones && resp.conversaciones.length) || nuevos.length;
                if (huboCambios && tabla) {
                    tabla.ajax.reload(null, false);
                }
                // Los mensajes nuevos se avisan en la campanita, no con un toast: los toasts son para
                // el resultado de lo que hace la persona.
                if (huboCambios) { $(document).trigger('mensajes:novedades'); }

                // Conversación abierta: se vuelve a pedir y se repinta el chat; el texto que se
                // está escribiendo vive en el textarea, que no se toca.
                const tocaLaAbierta = conversacionActualId && (
                    nuevos.some((m) => m.ml_conversacion_id === conversacionActualId)
                    || (resp.conversaciones || []).some((c) => c.id === conversacionActualId)
                );
                if (tocaLaAbierta) {
                    abrirConversacion(conversacionActualId);
                }
            });
    }

    // Con la pestaña oculta no se pide: de eso se ocupa la tarea del servidor cada 2 minutos. Si falla
    // no se avisa, porque vuelve a intentar solo.
    let releyendo = false;
    function releerEnMercadoLibre() {
        if (releyendo || document.hidden) { return; }
        releyendo = true;
        $.post(rutas.releer, conversacionActualId ? { conversacion: conversacionActualId } : {})
            .done(function (resp) { if (resp.nuevos) { consultarNovedades(); } })
            .always(function () { releyendo = false; });
    }

    function iniciarPolling() {
        // Primero el cursor de novedades: lo que traiga la relectura tiene que ser posterior.
        consultarNovedades().always(releerEnMercadoLibre);
        setInterval(consultarNovedades, POLL_MS);
        setInterval(releerEnMercadoLibre, RELEER_MS);
        document.addEventListener('visibilitychange', releerEnMercadoLibre);
    }

    // ---- Panel lateral: venta asociada / producto (spec 124) ----

    function moneda(valor) {
        if (valor == null || valor === '') { return '—'; }
        return '$ ' + Number(valor).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function cantidad(valor) {
        return Number(valor || 0).toLocaleString('es-AR', { maximumFractionDigits: 4 });
    }
    function fechaCorta(iso) {
        if (!iso) { return '—'; }
        const solo = String(iso).slice(0, 10).split('-');
        if (solo.length === 3 && String(iso).length === 10) { return solo[2] + '/' + solo[1] + '/' + solo[0]; }
        return formatearDia(iso);
    }
    function dato(etiqueta, valor) {
        return '<div class="mensajeria-ctx-dato"><span>' + escapeHtml(etiqueta) + '</span><strong>' + (valor == null || valor === '' ? '—' : valor) + '</strong></div>';
    }
    function seccion(titulo, cuerpo) {
        return '<div class="mensajeria-ctx-seccion"><h6>' + escapeHtml(titulo) + '</h6>' + cuerpo + '</div>';
    }
    function tablaItems(items) {
        if (!items || !items.length) { return '<p class="text-muted small mb-0">Sin productos.</p>'; }
        // Lista y no <table>: el estilo global de tablas del template no entra en el panel angosto.
        return items.map((i) => '<div class="mensajeria-ctx-item"><div>' + escapeHtml(i.descripcion) +
            '<small>' + cantidad(i.cantidad) + ' × ' + moneda(i.precio_unitario) + '</small></div><strong>' + moneda(i.subtotal) + '</strong></div>').join('');
    }
    function enlace(url, texto, externo) {
        return '<a href="' + escapeHtml(url) + '"' + (externo ? ' target="_blank" rel="noopener"' : '') + '>' + escapeHtml(texto) + '</a>';
    }

    function pintarPostVenta(ctx) {
        if (!ctx.sincronizada) {
            return '<div class="alert alert-warning small mb-0">La orden ' + escapeHtml(ctx.pack_id || '') + ' todavía no se sincronizó en el CRM.</div>';
        }

        return ctx.ordenes.map(function (o) {
            let html = '<div class="mensajeria-ctx-orden">';
            const alertas = [];
            if (o.en_mediacion) { alertas.push('<span class="badge bg-danger">En mediación</span>'); }
            if (o.alerta_fraude) { alertas.push('<span class="badge bg-danger">Alerta de fraude</span>'); }

            html += seccion('Orden de Mercado Libre',
                dato('N° de orden', escapeHtml(o.ml_order_id)) +
                dato('Estado', escapeHtml(o.estado_ml)) +
                dato('Fecha', escapeHtml(fechaCorta(o.fecha))) +
                dato('Comprador', escapeHtml(o.comprador)) +
                (alertas.length ? '<div class="mt-1">' + alertas.join(' ') + '</div>' : ''));

            const v = o.venta;
            if (!v) {
                html += '<div class="alert alert-info small">Todavía no hay venta en el CRM para esta orden.</div>';
                html += seccion('Productos', tablaItems(o.items) + '<div class="mensajeria-ctx-total">Total ' + moneda(o.total) + '</div>');
            } else {
                const c = v.cliente || {};
                html += seccion('Cliente',
                    dato('Nombre', escapeHtml(c.nombre)) +
                    dato('Documento', escapeHtml(c.documento)) +
                    dato('Teléfono', c.telefono ? escapeHtml(c.telefono) + (c.whatsapp_url ? ' · ' + enlace(c.whatsapp_url, 'WhatsApp', true) : '') : null) +
                    dato('Email', escapeHtml(c.email)));
                html += seccion('Venta',
                    dato('Comprobante', escapeHtml(v.comprobante)) +
                    dato('Fecha', escapeHtml(fechaCorta(v.fecha))) +
                    dato('Vendedor', escapeHtml(v.vendedor)));
                html += seccion('Productos', tablaItems(v.items) + '<div class="mensajeria-ctx-total">Total ' + moneda(v.total) + '</div>');
                html += seccion('Cobro',
                    dato('Cobrado', moneda(v.cobrado)) +
                    dato('Saldo', moneda(v.saldo)) +
                    dato('Estado', escapeHtml(v.estado_cobro)));
                const f = v.comprobante_fiscal;
                html += seccion('Factura', f
                    ? dato('Tipo', escapeHtml(f.tipo)) + dato('Número', escapeHtml(f.numero)) + dato('ARCA', escapeHtml(f.estado_arca))
                    : '<p class="text-muted small mb-0">Sin comprobante fiscal.</p>');
                const remitos = (v.remitos || []).map((r) => escapeHtml((r.numero || 's/n') + ' · ' + fechaCorta(r.fecha) + (r.transportista ? ' · ' + r.transportista : ''))).join('<br>');
                html += seccion('Remitos', remitos || '<p class="text-muted small mb-0">Sin remitos.</p>');
                html += '<a href="' + escapeHtml(v.url) + '" class="btn btn-primary btn-sm w-100 mb-3"><i class="fas fa-external-link-alt me-1"></i> Abrir venta</a>';
            }

            return html + seccionEnvio(o) + '</div>';
        }).join('');
    }

    function seccionEnvio(o) {
        return seccion('Envío', o.envio_id
            ? '<div class="mensajeria-ctx-envio" data-envio-id="' + escapeHtml(o.envio_id) + '"><span class="text-muted small"><i class="fas fa-spinner fa-spin me-1"></i> Consultando a Mercado Libre…</span></div>'
            : '<p class="text-muted small mb-0">La orden no tiene envío de Mercado Libre.</p>');
    }

    function pintarCompra(ctx) {
        if (!(ctx.ordenes || []).length) {
            return '<div class="alert alert-warning small mb-0">No se pudo consultar esta compra en Mercado Libre.</div>';
        }

        return ctx.ordenes.map((o) => '<div class="mensajeria-ctx-orden">' +
            seccion('Compra en Mercado Libre',
                dato('N° de compra', escapeHtml(o.ml_order_id)) +
                dato('Estado', escapeHtml(o.estado_ml)) +
                dato('Fecha', escapeHtml(fechaCorta(o.fecha))) +
                dato('Vendedor', escapeHtml(o.vendedor))) +
            seccion('Productos', tablaItems(o.items) + '<div class="mensajeria-ctx-total">Total ' + moneda(o.total) + '</div>') +
            seccionEnvio(o) + '</div>').join('');
    }

    function pintarPregunta(ctx) {
        const p = ctx.publicacion || {};
        let html = '';

        if (!p.vinculada) {
            html += '<div class="alert alert-warning small">Publicación sin vincular a un producto del CRM.</div>';
        }

        html += seccion('Publicación',
            dato('Código', p.url ? enlace(p.url, p.ml_item_id, true) : escapeHtml(p.ml_item_id)) +
            dato('Título', escapeHtml(p.titulo)) +
            dato('Precio publicado', p.precio_publicado != null ? moneda(p.precio_publicado) : null) +
            dato('Tipo', escapeHtml(p.tipo)) +
            dato('Logística', escapeHtml(p.logistica)));

        const pr = ctx.producto;
        if (pr) {
            html += seccion('Producto del CRM',
                dato('Nombre', escapeHtml(pr.nombre)) +
                dato('Código', escapeHtml(pr.codigo)) +
                dato('Precio de venta', moneda(pr.precio_venta)) +
                dato('Stock total', cantidad(pr.stock_total)));
        }

        const compras = ctx.compras_anteriores || [];
        html += seccion('Compras anteriores del comprador', compras.length
            ? compras.map((c) => '<div class="mensajeria-ctx-item"><div>' + (c.venta_url ? enlace(c.venta_url, 'Orden ' + c.ml_order_id) : escapeHtml('Orden ' + c.ml_order_id)) +
                '<small>' + escapeHtml(fechaCorta(c.fecha)) + (c.venta_url ? '' : ' · sin venta en el CRM') + '</small></div><strong>' + moneda(c.total) + '</strong></div>').join('')
            : '<p class="text-muted small mb-0">No tiene compras anteriores.</p>');

        return html;
    }

    function pintarEnvios(resp) {
        const porId = {};
        (resp.envios || []).forEach((e) => { porId[String(e.envio_id)] = e; });

        $('#mensajeria-contexto-cuerpo .mensajeria-ctx-envio').each(function () {
            const e = porId[String($(this).data('envio-id'))];
            if (!e) {
                $(this).html('<p class="text-muted small mb-0">Sin datos del envío.</p>');
            } else if (e.error) {
                $(this).html('<div class="alert alert-warning small mb-0">' + escapeHtml(e.error) + '</div>');
            } else {
                $(this).html(
                    dato('Estado', escapeHtml(e.estado) + (e.subestado ? ' <small class="text-muted">(' + escapeHtml(e.subestado) + ')</small>' : '')) +
                    dato('Seguimiento', escapeHtml(e.seguimiento)) +
                    dato('Logística', escapeHtml(e.logistica)) +
                    (e.fecha_entregado ? dato('Entregado', escapeHtml(formatearDia(e.fecha_entregado))) : ''));
            }
        });
    }

    function abrirContexto() {
        if (!conversacionActualId) { return; }
        const id = conversacionActualId;
        const $cuerpo = $('#mensajeria-contexto-cuerpo');
        $('#mensajeria-contexto-titulo').text({ pregunta: 'Producto', compra: 'Compra' }[conversacionActualTipo] || 'Venta asociada');
        $cuerpo.html('<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i> Cargando…</div>');

        const el = document.getElementById('mensajeria-contexto');
        if (el && window.bootstrap) { window.bootstrap.Offcanvas.getOrCreateInstance(el).show(); }

        $.get(rutas.show + '/' + id + '/contexto')
            .done(function (ctx) {
                if (id !== conversacionActualId) { return; }
                $cuerpo.html(({ pregunta: pintarPregunta, compra: pintarCompra }[ctx.tipo] || pintarPostVenta)(ctx));

                if (ctx.tipo !== 'pregunta' && $cuerpo.find('.mensajeria-ctx-envio').length) {
                    $.get(rutas.show + '/' + id + '/envio')
                        .done(function (resp) { if (id === conversacionActualId) { pintarEnvios(resp); } })
                        .fail(function () { pintarEnvios({ envios: [] }); $cuerpo.find('.mensajeria-ctx-envio').html('<div class="alert alert-warning small mb-0">No se pudo consultar el estado del envío en Mercado Libre</div>'); });
                }
            })
            .fail(function () {
                $cuerpo.html('<div class="alert alert-danger small">No se pudo cargar la información.</div>');
                toast('error', 'No se pudo cargar la información de la conversación.');
            });
    }

    $(function () {
        $('#btn-mensajeria-contexto').on('click', abrirContexto);
    });
})();
