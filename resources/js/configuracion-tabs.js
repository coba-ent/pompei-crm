/**
 * Configuración & Ajustes (spec 043; revisado por la spec 119): todas las pestañas están siempre
 * visibles y Depósitos es la de por defecto. `?tab=<clave>` abre la pestaña pedida al entrar (lo usa,
 * por ejemplo, el link "configurar WhatsApp" del modal de envío, spec 117).
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    if (!$) {
        console.error('[configuracion-tabs] jQuery no está disponible.');
        return;
    }

    $(function () {
        const $tabs = $('#configuracion-tabs');
        if (!$tabs.length) {
            return;
        }

        const tabPedida = new URLSearchParams(window.location.search).get('tab');
        if (tabPedida) {
            const boton = $tabs.find('[data-tab-clave="' + tabPedida + '"] button').get(0);
            if (boton && window.bootstrap) {
                window.bootstrap.Tab.getOrCreateInstance(boton).show();
            }
        }

        // Las tablas de las pestañas que arrancan ocultas se dibujan sin ancho: reajustarlas al mostrarse.
        $tabs.on('shown.bs.tab', function () {
            if ($.fn.dataTable) {
                $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
            }
        });
    });
})();
