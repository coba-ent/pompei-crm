/**
 * Spec 134 — pantalla Reclamos de Mercado Libre: DataTable server-side (stateSave, colvis, colReorder con la columna
 * de acciones fija), vistas Me toca / Abiertos / Cerrados / Todos y filtro por tipo (Select2). La ficha se abre en
 * el modal de `reclamo-ficha.js`.
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    const cfg = window.ReclamosConfig;
    if (!$ || !cfg || !$('#tabla-reclamos').length) { return; }

    const CLAVE_VISTA = 'reclamos:vista';
    let vista = localStorage.getItem(CLAVE_VISTA) || 'todos';

    if (window.toastr) {
        window.toastr.options = {
            closeButton: true, progressBar: true, positionClass: 'toast-top-right',
            preventDuplicates: true, newestOnTop: true, timeOut: 4000, extendedTimeOut: 1500,
        };
    }

    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();

    const LANG = {
        search: 'Buscar:', lengthMenu: 'Mostrar _MENU_ registros',
        info: 'Mostrando _START_ a _END_ de _TOTAL_', infoEmpty: 'Sin registros',
        infoFiltered: '(filtrado de _MAX_ en total)', zeroRecords: 'No hay reclamos',
        paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' },
        processing: 'Cargando...',
    };

    function acciones(r) {
        const items = ['<li><a class="dropdown-item js-reclamo-abrir" href="#" data-id="' + Number(r.id) + '"><i class="fas fa-eye me-2"></i>Ver ficha</a></li>'];
        if (r.venta_url) { items.push('<li><a class="dropdown-item" href="' + esc(r.venta_url) + '"><i class="fas fa-receipt me-2"></i>Ir a la venta</a></li>'); }
        if (r.conversacion_url) { items.push('<li><a class="dropdown-item" href="' + esc(r.conversacion_url) + '"><i class="fas fa-comments me-2"></i>Ir a la conversación</a></li>'); }
        if (r.url_ml) { items.push('<li><a class="dropdown-item" href="' + esc(r.url_ml) + '" target="_blank" rel="noopener"><i class="fas fa-up-right-from-square me-2"></i>Abrir en Mercado Libre</a></li>'); }
        return '<div class="dropdown"><button class="btn btn-sm btn-light py-0 px-2" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-label="Acciones">' +
            '<i class="fas fa-ellipsis-v"></i></button><ul class="dropdown-menu">' + items.join('') + '</ul></div>';
    }

    function vence(v, r) {
        if (!v) { return ''; }
        const urgente = r.vence_iso && (new Date(r.vence_iso).getTime() - Date.now()) < 24 * 3600000;
        return '<span class="' + (urgente ? 'text-danger fw-semibold' : '') + '">' + esc(v) + '</span>';
    }

    const $tabla = $('#tabla-reclamos');
    const tabla = $tabla.DataTable({
        processing: true,
        serverSide: true,
        responsive: false,
        language: LANG,
        ajax: {
            url: cfg.rutas.datatable,
            data: function (d) { d.vista = vista; d.tipo = $('#reclamos-f-tipo').val() || []; },
        },
        columns: [
            { data: 'id', name: 'acciones', orderable: false, searchable: false, className: 'no-colvis', render: (v, t, r) => acciones(r) },
            { data: 'reclamo', name: 'reclamo', searchable: false, render: (v, t, r) => '<a href="#" class="js-reclamo-abrir" data-id="' + Number(r.id) + '">' + esc(v) + '</a>' },
            { data: 'abierto', name: 'abierto', searchable: false },
            { data: 'comprador', name: 'comprador', orderable: false, searchable: false },
            { data: 'producto', name: 'producto', orderable: false, searchable: false, render: (v) => '<div style="white-space:normal; min-width:180px">' + (v || '') + '</div>' },
            { data: 'tipo_texto', name: 'tipo_texto', searchable: false },
            { data: 'motivo', name: 'motivo', orderable: false, searchable: false, render: (v) => '<div style="white-space:normal; min-width:160px">' + (v || '') + '</div>' },
            { data: 'etapa_texto', name: 'etapa_texto', searchable: false },
            { data: 'le_toca', name: 'le_toca', orderable: false, searchable: false, render: (v) => v === 'Pompei' ? '<span class="badge bg-warning text-dark">Pompei</span>' : (v || '') },
            { data: 'vence', name: 'vence', searchable: false, render: vence },
            { data: 'reputacion', name: 'reputacion', orderable: false, searchable: false, render: (v) => v === 'Afecta la reputación' ? '<span class="text-danger fw-semibold">' + v + '</span>' : (v || '') },
            { data: 'estado_texto', name: 'estado_texto', searchable: false, render: (v) => '<span class="badge ' + (v === 'Abierto' ? 'bg-danger' : 'bg-secondary') + '">' + esc(v) + '</span>' },
            { data: 'venta_id', name: 'venta', orderable: false, searchable: false, render: (v, t, r) => r.venta_url ? '<a href="' + esc(r.venta_url) + '">#' + Number(v) + '</a>' : '' },
        ],
        order: [],
        stateSave: true,
        colReorder: { fixedColumnsLeft: 1 },
        buttons: [{ extend: 'colvis', text: '<i class="fas fa-table-columns"></i>', className: 'btn btn-sm btn-outline-secondary', columns: ':not(.no-colvis)' }],
    });

    $tabla.one('init.dt', () => tabla.buttons().container().appendTo('#dt-buttons-reclamos'));

    function pintarVista() {
        $('#reclamos-vistas [data-vista]').each(function () { $(this).toggleClass('active', $(this).data('vista') === vista); });
    }
    pintarVista();

    $('#reclamos-vistas').on('click', '[data-vista]', function () {
        vista = $(this).data('vista');
        localStorage.setItem(CLAVE_VISTA, vista);
        pintarVista();
        tabla.ajax.reload();
    });

    if ($.fn.select2) {
        $('#reclamos-f-tipo').select2({ width: '100%', placeholder: 'Todos (sin cancelaciones del comprador)', allowClear: true });
    }
    $('#reclamos-f-tipo').on('change', () => tabla.ajax.reload());

    $tabla.on('click', '.js-reclamo-abrir', function (e) { e.preventDefault(); });
    $(document).on('reclamos:cambio', () => tabla.ajax.reload(null, false));
})();
