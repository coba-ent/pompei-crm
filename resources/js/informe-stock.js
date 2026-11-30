/**
 * Informe de Stock — DataTable server-side de sólo lectura + filtros + KPIs.
 *
 * Reutiliza el patrón de Productos: jQuery, Toastr, DataTables, Select2 y
 * bootstrap-daterangepicker cargados globalmente por el template NexaDash
 * (config/dz.php pagelevel 'informe-stock').
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    if (!$) {
        console.error('[informe-stock] jQuery no está disponible.');
        return;
    }

    const cfg = window.InformeStockConfig || {};
    const rutas = cfg.rutas || {};

    // Configuración global reutilizable de Toastr.
    if (window.toastr) {
        window.toastr.options = {
            closeButton: true,
            progressBar: true,
            positionClass: 'toast-top-right',
            preventDuplicates: true,
            newestOnTop: true,
            timeOut: 4000,
            extendedTimeOut: 1500,
        };
    }

    const CSRF = $('meta[name="csrf-token"]').attr('content');
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': CSRF } });

    $(function () {
        const $tabla = $('#tabla-informe-stock');
        if (!$tabla.length) {
            return;
        }

        const hasSelect2 = !!($.fn && $.fn.select2);
        function initSelect2($el, opts) {
            if (!hasSelect2 || !$el || !$el.length) { return; }
            $el.select2(Object.assign({ width: '100%', theme: 'default' }, opts || {}));
        }
        function refreshSelect2($el) {
            if (hasSelect2 && $el && $el.length && $el.hasClass('select2-hidden-accessible')) {
                $el.trigger('change.select2');
            }
        }

        function etiquetaProducto(p) {
            const texto = p.codigo ? (p.nombre + ' (' + p.codigo + ')') : p.nombre;
            return p.activo === false ? texto + ' (inactivo)' : texto;
        }

        // --- Selects dinámicos con Select2 (Usuario, Operación, Proveedor, Tipo de Producto, Estado) ---
        initSelect2($('#filtro-usuario'));
        initSelect2($('#filtro-operacion'));
        initSelect2($('#filtro-proveedor'));
        initSelect2($('#filtro-tipo-producto'));
        initSelect2($('#filtro-deposito'));
        initSelect2($('#filtro-estado'), { minimumResultsForSearch: Infinity });

        // Picker de producto con Select2 + búsqueda remota (igual que el de Ajuste de Stock global).
        initSelect2($('#filtro-producto'), {
            placeholder: 'Todos',
            allowClear: true,
            minimumInputLength: 0,
            ajax: {
                url: rutas.opciones,
                dataType: 'json',
                delay: 250,
                data: function (params) { return { q: params.term || '' }; },
                processResults: function (data) {
                    return { results: (data.data || []).map(function (p) { return { id: p.id, text: etiquetaProducto(p) }; }) };
                },
            },
        });

        // --- Rango de fechas (bootstrap-daterangepicker) ---
        let fechaDesde = '';
        let fechaHasta = '';

        // Filtros de pantalla: los usan la tabla y el Exportar, para que el Excel traiga
        // exactamente lo que se está viendo.
        function filtrosVigentes() {
            const f = {
                usuario_id: $('#filtro-usuario').val(),
                operacion: $('#filtro-operacion').val(),
                proveedor_id: $('#filtro-proveedor').val(),
                tipo_producto_id: $('#filtro-tipo-producto').val(),
                producto_id: $('#filtro-producto').val(),
                deposito_id: $('#filtro-deposito').val(),
                estado: $('#filtro-estado').val(),
                fecha_desde: fechaDesde,
                fecha_hasta: fechaHasta,
            };
            Object.keys(f).forEach(function (k) { if (f[k] === null || f[k] === undefined || f[k] === '') { delete f[k]; } });
            return f;
        }

        if ($.fn.daterangepicker) {
            // Helper compartido (spec 067): trae los 7 presets, "Desde - Hasta" y el
            // "Borrar filtro" del botón de cancelar. Este picker era una copia anterior al
            // helper y decía "Limpiar" / "Personalizado", distinto del resto de los informes.
            $('#filtro-rango-fechas').daterangepicker(window.RangoEmision.opciones());
            $('#filtro-rango-fechas').on('apply.daterangepicker', function (e, picker) {
                fechaDesde = picker.startDate.format('YYYY-MM-DD');
                fechaHasta = picker.endDate.format('YYYY-MM-DD');
                $(this).val(picker.startDate.format('DD/MM/YYYY') + ' - ' + picker.endDate.format('DD/MM/YYYY'));
                tabla.ajax.reload();
                refrescarStats();
            });
            $('#filtro-rango-fechas').on('cancel.daterangepicker', function () {
                fechaDesde = '';
                fechaHasta = '';
                $(this).val('');
                tabla.ajax.reload();
                refrescarStats();
            });
            // La "x" hace lo mismo que "Borrar filtro" del picker, sin tener que abrirlo.
            $('#btn-limpiar-rango-fechas').on('click', function () {
                $('#filtro-rango-fechas').trigger('cancel.daterangepicker');
            });
        }

        // --- DataTable server-side ---
        const tabla = $tabla.DataTable({
            processing: true,
            serverSide: true,
            language: {
                lengthMenu: 'Mostrar _MENU_ registros',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ movimientos',
                infoEmpty: 'Sin movimientos',
                infoFiltered: '(filtrado de _MAX_ en total)',
                zeroRecords: 'No se encontraron movimientos',
                paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' },
                processing: 'Cargando...',
            },
            ajax: {
                url: rutas.data,
                data: function (d) { Object.assign(d, filtrosVigentes()); },
            },
            columns: [
                {
                    // Id del documento origen, con enlace a la venta/compra. Lo resuelve el
                    // servidor (`documento`), así que acá sólo se pinta. `orderable:false` y
                    // `searchable:false` porque es una columna calculada que no existe en el
                    // SELECT: ordenar o buscar por ella reventaría la query.
                    data: 'documento', name: 'documento', orderable: false, searchable: false,
                    render: function (doc) {
                        if (!doc) { return ''; }
                        // NC/ND: abre la nota (con lo que devolvió) en el modal de PDF.
                        if (doc.pdf_url) {
                            return `<a href="${doc.pdf_url}" data-pdf-url="${doc.pdf_url}" data-pdf-titulo="Nota de Crédito/Débito #${doc.id}" title="Ver nota #${doc.id}">${doc.id}</a>`;
                        }
                        if (!doc.url) { return doc.id; }

                        return `<a href="${doc.url}" title="Ver ${doc.tipo} #${doc.id}">${doc.id}</a>`;
                    },
                },
                {
                    // Calificadas con su tabla: `fecha`, `tipo` y `cantidad` existen también
                    // en `productos`/otras tablas del join, y el WHERE que arma el buscador
                    // global fallaba con "Column 'tipo' in WHERE is ambiguous".
                    data: 'fecha', name: 'mov.fecha',
                    render: function (val) {
                        if (!val) return '';
                        const texto = String(val);
                        const fecha = texto.slice(0, 10).split('-').reverse().join('/');
                        const hora = texto.slice(11, 16);
                        return hora ? `${fecha} ${hora}` : fecha;
                    },
                },
                {
                    data: 'tipo', name: 'mov.tipo',
                    render: function (val) {
                        const etiquetas = { ajuste: 'Ajuste', transferencia: 'Transferencia', entrada: 'Entrada', salida: 'Salida' };
                        return etiquetas[val] || val;
                    },
                },
                // `detalle`, `stock_saldo` y `usuario` son ALIAS del SELECT (un CASE, una window
                // function y un join), no columnas reales: el buscador global los metía en el
                // WHERE y la consulta reventaba con "Unknown column 'detalle' in 'WHERE'".
                // Ancho fijo y texto en varias líneas (`col-detalle`, contagram-custom.css): con el
                // `nowrap` de la tabla, un detalle largo estiraba la columna y empujaba el resto
                // fuera de la pantalla (pedido del 21/10/2026).
                { data: 'detalle', name: 'detalle', defaultContent: '', searchable: false, className: 'col-detalle', width: '280px' },
                {
                    // Contagram muestra "(código) - nombre" y no el nombre pelado: el código es
                    // lo que el usuario tiene a mano para identificar el producto. `name` apunta
                    // a la columna real para que el buscador de la DataTable siga funcionando.
                    //
                    // Ojo: en la mayor parte del catálogo el código además viene EMBEBIDO en el
                    // nombre (dato heredado de la importación), así que se ve repetido. Se decidió
                    // no recortarlo acá: es un problema del dato, no de esta pantalla.
                    // Mismo tratamiento que Detalle: ancho fijo y texto en varias líneas (`col-producto`).
                    data: 'producto', name: 'productos.nombre', defaultContent: '', className: 'col-producto', width: '400px',
                    render: function (nombre, tipo, fila) {
                        // En export/orden se usa el valor crudo; el formato es sólo para pantalla.
                        if (tipo !== 'display') { return nombre || ''; }
                        if (!nombre) { return ''; }

                        return fila.producto_codigo ? `(${fila.producto_codigo}) - ${nombre}` : nombre;
                    },
                },
                // `name` con la tabla y columna reales: `deposito` es un alias del SELECT y no
                // se puede usar en el WHERE que arma el buscador de la DataTable.
                { data: 'deposito', name: 'depositos.nombre', defaultContent: '' },
                {
                    data: 'cantidad', name: 'mov.cantidad', className: 'text-end',
                    render: function (val) { return new Intl.NumberFormat('es-AR').format(val || 0); },
                },
                {
                    data: 'stock_saldo', name: 'stock_saldo', className: 'text-end', searchable: false,
                    render: function (val) { return new Intl.NumberFormat('es-AR').format(val || 0); },
                },
                { data: 'usuario', name: 'users.name', defaultContent: '' },
            ],
            // Por fecha DESCENDENTE: es un histórico, y lo primero que se quiere ver es el
            // último movimiento registrado, no el más viejo de la base. La columna 1 es Fecha
            // (la 0 pasó a ser el ID del documento).
            order: [[1, 'desc']],
            stateSave: true,
            colReorder: true, // Arrastrar encabezados reordena las columnas (se guarda con stateSave).
            // El estado guardado (columnas visibles, orden) se descarta si es de una versión con
            // otra cantidad de columnas: al agregarse la columna "ID" (28/08/2026) los estados
            // viejos tenían 8 entradas para 9 columnas, y DataTables restauraba el colvis y el
            // orden corridos un lugar.
            stateLoadParams: function (settings, data) {
                if (!data.columns || data.columns.length !== settings.aoColumns.length) {
                    return false;
                }
            },
            buttons: [
                {
                    extend: 'colvis',
                    text: '<i class="fas fa-table-columns"></i>',
                    className: 'btn btn-outline-secondary',
                },
            ],
        });

        $tabla.one('init.dt', function () {
            tabla.buttons().container().appendTo('#dt-buttons-informe-stock');
        });

        // --- Exportar: mismos filtros que la tabla ---
        $('#btn-exportar').on('click', function () {
            // La descarga del Excel no puede ir por AJAX: el navegador tiene que recibir el
            // archivo como respuesta de una navegación para guardarlo (mismo criterio que
            // los demás informes). No recarga la página: la respuesta es un adjunto.
            // Antes se cuenta: si supera el tope, el servidor contesta JSON y navegar ahí dejaría
            // al usuario en una página con el error crudo.
            const filtros = filtrosVigentes();
            const $btn = $(this);
            $btn.prop('disabled', true);
            $.getJSON(rutas.exportar, Object.assign({ contar: 1 }, filtros))
                .done(function (r) {
                    if (!r.filas) {
                        toastr.warning('No hay movimientos para exportar con los filtros elegidos.');
                        return;
                    }
                    const params = $.param(filtros);
                    window.location.assign(rutas.exportar + (params ? '?' + params : ''));
                    toastr.info('Generando el Excel de ' + new Intl.NumberFormat('es-AR').format(r.filas) + ' movimientos…');
                })
                .fail(function (xhr) {
                    toastr.error((xhr.responseJSON && xhr.responseJSON.mensaje) || 'No se pudo exportar el informe.');
                })
                .always(function () { $btn.prop('disabled', false); });
        });

        // --- Filtros ---
        $('#btn-aplicar-filtros').on('click', function () { tabla.ajax.reload(); refrescarStats(); });
        $('#filtro-usuario, #filtro-operacion, #filtro-proveedor, #filtro-tipo-producto, #filtro-deposito, #filtro-estado, #filtro-producto').on('change', function () {
            tabla.ajax.reload();
            refrescarStats();
        });
        $('#btn-limpiar-filtros').on('click', function () {
            $('#filtro-usuario, #filtro-operacion, #filtro-proveedor, #filtro-tipo-producto, #filtro-deposito').val('').trigger('change.select2');
            $('#filtro-estado').val('todos').trigger('change.select2');
            $('#filtro-producto').val(null).trigger('change');
            $('#filtro-rango-fechas').val('');
            fechaDesde = '';
            fechaHasta = '';
            tabla.ajax.reload();
            refrescarStats();
        });

        // --- KPIs (recalculados según filtros de producto vigentes) ---
        function refrescarStats() {
            if (!rutas.stats) {
                return;
            }
            $.getJSON(rutas.stats, {
                proveedor_id: $('#filtro-proveedor').val(),
                tipo_producto_id: $('#filtro-tipo-producto').val(),
                producto_id: $('#filtro-producto').val(),
                deposito_id: $('#filtro-deposito').val(),
                estado: $('#filtro-estado').val(),
            }).done(function (s) {
                const fmt = function (n) { return new Intl.NumberFormat('es-AR').format(n); };
                const fmtMoney = function (n) { return new Intl.NumberFormat('es-AR', { minimumFractionDigits: 2 }).format(n); };
                $('#stat-unidades').text(fmt(s.unidades_en_stock));
                $('#stat-costo-total').text('$ ' + fmtMoney(s.costo_total));
                $('#stat-valor-venta-total').text('$ ' + fmtMoney(s.valor_venta_total));
            });
        }

        // Pre-selección de "Productos" al llegar desde "Movimientos" de Productos
        // (querystring ?producto_id=): la opción ya viene pre-renderizada en el
        // <option> inicial del select (ver informes/stock/index.blade.php), sólo
        // hace falta refrescar la UI de Select2 para que la muestre seleccionada.
        if (cfg.productoId) {
            refreshSelect2($('#filtro-producto'));
        }
    });
})();
