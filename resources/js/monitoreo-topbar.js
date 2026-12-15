/**
 * Barra superior de Monitoreo (spec 073): indicador de problemas. La campanita pasó a ser de los
 * mensajes de Mercado Libre (mensajes-topbar.js), porque acá repetía lo mismo que el indicador.
 *
 * Se refresca al cargar y cada 5 minutos con la pestaña abierta (FR-029, FR-037a).
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    if (!$) {
        console.error('[monitoreo-topbar] jQuery no está disponible.');
        return;
    }

    const cfg = window.MonitoreoTopbarConfig || {};
    const rutas = cfg.rutas || {};
    if (!rutas.resumen) { return; }

    const REFRESCO_MS = 5 * 60 * 1000;

    function numero(v, decimales) {
        if (v === null || v === undefined) { return '—'; }
        return Number(v).toLocaleString('es-AR', { minimumFractionDigits: decimales || 0, maximumFractionDigits: decimales || 0 });
    }

    // Un renglón conciso por categoría (nunca uno por episodio) — no importa si son 3 o 300.
    const CATEGORIAS = {
        publicaciones: {
            icono: 'fa-satellite-dish', texto: 'no está actualizando su stock', textoPlural: 'no están actualizando su stock',
            bloque: 'publicaciones',
        },
        reponer: {
            icono: 'fa-boxes-stacked', texto: 'necesita revisión por punto de reposición', textoPlural: 'necesitan revisión por punto de reposición',
            bloque: 'reponer',
        },
    };

    function renglonCategoria(cantidad, sustantivo, categoria) {
        const c = CATEGORIAS[categoria];
        const texto = cantidad === 1 ? c.texto : c.textoPlural;
        const palabra = cantidad === 1 ? sustantivo.singular : sustantivo.plural;

        return '' +
            '<a href="' + rutas.panel + '?bloque=' + c.bloque + '" class="small d-flex align-items-start gap-2 text-decoration-none text-body py-2 border-bottom">' +
            '<i class="fas ' + c.icono + ' text-warning mt-1"></i>' +
            '<span>Hay <strong>' + numero(cantidad) + '</strong> ' + palabra + ' que ' + texto + '.</span>' +
            '</a>';
    }

    function pintarIndicador(d) {
        const hayAlgo = d.conteos.publicacionesFallando > 0 || d.conteos.aReponer > 0 || d.conteos.sincronizacionAlerta;
        $('#monitoreo-indicador-badge').toggleClass('d-none', !hayAlgo);
        $('#monitoreo-indicador-toggle').toggleClass('text-warning', hayAlgo);

        const $panel = $('#monitoreo-indicador-panel');
        $panel.empty();

        if (!hayAlgo) {
            $panel.append('<p class="text-muted text-center mb-0" id="monitoreo-indicador-vacio">Todo en orden.</p>');
            return;
        }

        if (d.conteos.sincronizacionAlerta) {
            $panel.append('<div class="alert alert-warning py-2 mb-2 small">Una sincronización con Mercado Libre lleva más de 15 minutos sin correr.</div>');
        }
        if (d.conteos.publicacionesFallando > 0) {
            $panel.append(renglonCategoria(d.conteos.publicacionesFallando, { singular: 'publicación de Mercado Libre', plural: 'publicaciones de Mercado Libre' }, 'publicaciones'));
        }
        if (d.conteos.aReponer > 0) {
            $panel.append(renglonCategoria(d.conteos.aReponer, { singular: 'producto', plural: 'productos' }, 'reponer'));
        }

        $panel.append('<a href="' + rutas.panel + '" class="btn btn-sm btn-primary w-100 mt-2">Ir a Monitoreo</a>');
    }

    function cargar() {
        $.getJSON(rutas.resumen).done(function (d) {
            pintarIndicador(d);
        }).fail(function () {
            // El resumen se llama desde todas las pantallas: una falla acá no debe romper nada
            // visible más allá de dejar el indicador sin actualizar.
            console.warn('[monitoreo-topbar] no se pudo cargar el resumen.');
        });
    }

    $(function () {
        cargar();
        setInterval(cargar, REFRESCO_MS);
    });
})();
