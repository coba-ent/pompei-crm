/**
 * Spec 134 — reclamos de Mercado Libre en la barra superior de todas las pantallas. Es una lista de tareas: el
 * número son los reclamos que esperan a Pompei y sólo baja cuando se resuelven. "Marcar como vistos" apaga el
 * resaltado de lo nuevo, nunca el número. Sin toasts: lo que llega solo no interrumpe (FR-013).
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    const rutas = (window.ReclamosTopbarConfig || {}).rutas;
    if (!$ || !rutas) { return; }

    const REFRESCO_MS = 30000;
    const CSRF = $('meta[name="csrf-token"]').attr('content');
    let aLaVista = [];
    let ultimo = null;

    const escapar = (t) => $('<div>').text(t == null ? '' : String(t)).html();

    /** "Vence en 5 h", "Vence en 2 días", "Venció". */
    function vence(iso) {
        if (!iso) { return ''; }
        const min = Math.round((new Date(iso).getTime() - Date.now()) / 60000);
        if (min <= 0) { return 'Venció'; }
        if (min < 60) { return 'Vence en ' + min + ' min'; }
        if (min < 48 * 60) { return 'Vence en ' + Math.floor(min / 60) + ' h'; }
        return 'Vence en ' + Math.floor(min / 1440) + ' días';
    }

    function renglon(r) {
        const urgente = r.obligatoria && r.vence_en && (new Date(r.vence_en).getTime() - Date.now()) < 24 * 3600000;
        const marcas = [];
        if (r.vence_en) {
            marcas.push('<span class="' + (urgente ? 'text-danger fw-semibold' : '') + '">' + escapar(vence(r.vence_en)) +
                (r.obligatoria ? ' · acción obligatoria' : '') + '</span>');
        }
        if (r.reputacion) { marcas.push('<span class="text-danger">' + escapar(r.reputacion) + '</span>'); }

        return '<li class="' + (r.nuevo ? '' : 'notif-mensaje-leida') + '">' +
            '<div class="timeline-badge ' + (r.nuevo ? 'danger' : 'dark') + '"></div>' +
            '<a class="timeline-panel text-muted" href="' + escapar(r.url) + '">' +
            '<span>' + escapar(r.tipo) + ' · ' + escapar(r.etapa) + (r.nuevo ? ' · <strong class="text-danger">Nuevo</strong>' : '') + '</span>' +
            '<h6 class="mb-0">' + escapar(r.comprador) + '</h6>' +
            '<p class="mb-0">' + escapar(r.motivo) + (r.producto ? ' — ' + escapar(r.producto) : '') + '</p>' +
            (marcas.length ? '<p class="mb-0 small">' + marcas.join(' · ') + '</p>' : '') +
            '</a></li>';
    }

    function pintar(d) {
        ultimo = d;
        const items = d.items || [];
        aLaVista = items.filter((r) => r.nuevo).map((r) => r.clave);
        $('#reclamos-topbar-badge').text(d.cantidad > 99 ? '99+' : d.cantidad).toggleClass('d-none', !d.cantidad)
            .toggleClass('bg-danger', d.nuevos > 0).toggleClass('bg-secondary', !d.nuevos);
        $('#reclamos-topbar-marcar').toggleClass('d-none', !d.nuevos);
        $('#reclamos-topbar-vacio').toggleClass('d-none', items.length > 0);
        $('#reclamos-topbar-lista').html(items.map(renglon).join(''));
    }

    // Si falla no se avisa: vuelve a intentar sola y no puede molestar en otras pantallas.
    const cargar = () => $.getJSON(rutas.lista).done(pintar);

    $(document)
        .on('reclamos:cambio', cargar)
        .on('click', '#reclamos-topbar-marcar', function (e) {
            e.preventDefault();
            e.stopPropagation(); // Que el desplegable quede abierto.
            if (aLaVista.length) {
                $.ajax({ url: rutas.vistos, method: 'POST', data: { claves: aLaVista }, headers: { 'X-CSRF-TOKEN': CSRF } }).done(pintar);
            }
        });

    $(function () {
        cargar();
        setInterval(() => { if (!document.hidden) { cargar(); } }, REFRESCO_MS);
        // La cuenta regresiva se actualiza sola entre consultas.
        setInterval(() => { if (ultimo && !document.hidden) { pintar(ultimo); } }, 60000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) { cargar(); } });
    });
})();
