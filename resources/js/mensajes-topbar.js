/**
 * Campanita de mensajes de Mercado Libre, en la barra superior de todas las pantallas: lo que llegó y
 * todavía no se contestó queda guardado acá. La bandeja la refresca apenas entra algo
 * (`mensajes:novedades`) y marca como leída la conversación que se abre (`mensajes:vista`).
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    const rutas = (window.MensajesTopbarConfig || {}).rutas;
    if (!$ || !rutas) { return; }

    const REFRESCO_MS = 30000;
    const CSRF = $('meta[name="csrf-token"]').attr('content');
    let aLaVista = [];

    const escapar = (t) => $('<div>').text(t == null ? '' : String(t)).html();

    function hace(iso) {
        const min = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000));
        if (min < 1) { return 'Recién'; }
        if (min < 60) { return 'Hace ' + min + ' min'; }
        if (min < 24 * 60) { return 'Hace ' + Math.floor(min / 60) + ' h'; }
        const dias = Math.floor(min / 1440);
        return 'Hace ' + dias + (dias === 1 ? ' día' : ' días');
    }

    function renglon(n) {
        const pregunta = n.tipo === 'pregunta';
        return '<li class="' + (n.leida ? 'notif-mensaje-leida' : '') + '">' +
            '<div class="timeline-badge ' + (n.leida ? 'dark' : (pregunta ? 'warning' : 'primary')) + '"></div>' +
            '<a class="timeline-panel text-muted js-notif-mensaje" data-conversacion="' + Number(n.conversacion) + '" href="' +
            escapar(rutas.bandeja) + '?conversacion=' + Number(n.conversacion) + '">' +
            '<span>' + escapar(hace(n.enviado_en)) + ' · ' + ({ pregunta: 'Pregunta', compra: 'Compra' }[n.tipo] || 'Venta') + '</span>' +
            '<h6 class="mb-0">' + escapar(n.comprador) + '</h6>' +
            '<p class="mb-0">' + escapar(n.texto) + '</p></a></li>';
    }

    function pintar(d) {
        const items = d.items || [];
        aLaVista = items.filter((n) => !n.leida).map((n) => n.clave);
        $('#notif-mensajes-badge').text(d.sinLeer > 99 ? '99+' : d.sinLeer).toggleClass('d-none', !d.sinLeer);
        $('#notif-mensajes-marcar').toggleClass('d-none', !d.sinLeer);
        $('#notif-mensajes-vacio').toggleClass('d-none', items.length > 0);
        $('#notif-mensajes-lista').html(items.map(renglon).join(''));
    }

    // Si falla no se avisa: vuelve a intentar sola y no puede molestar en otras pantallas.
    const cargar = () => $.getJSON(rutas.lista).done(pintar);
    const leer = (datos) => $.ajax({ url: rutas.leer, method: 'POST', data: datos, headers: { 'X-CSRF-TOKEN': CSRF } }).done(pintar);

    $(document)
        .on('mensajes:novedades', cargar)
        .on('mensajes:vista', (e, id) => leer({ conversacion: id }))
        .on('click', '#notif-mensajes-marcar', function (e) {
            e.preventDefault();
            e.stopPropagation(); // Que el desplegable quede abierto.
            // Sólo lo que estaba a la vista: algo que entró recién no se da por leído.
            if (aLaVista.length) { leer({ claves: aLaVista }); }
        });

    $(function () {
        cargar();
        setInterval(() => { if (!document.hidden) { cargar(); } }, REFRESCO_MS);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) { cargar(); } });
    });
})();
