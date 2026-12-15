/**
 * Módulo Ventas (US2) — listado, formulario de página completa y detalle
 * (barra de ecuación + Cobranza AJAX). Mismo patrón que presupuestos.js.
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    if (!$) {
        console.error('[ventas] jQuery no está disponible.');
        return;
    }

    const cfg = window.VentasConfig || {};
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
            console.log('[ventas][' + tipo + ']', mensaje);
        }
    }

    const CSRF = $('meta[name="csrf-token"]').attr('content');
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': CSRF } });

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
    function money(v) {
        return '$ ' + (Number(v) || 0).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Acepta coma o punto como separador decimal (teclado es-AR) y lo normaliza
    // a punto, que es lo que Number()/el backend esperan.
    function normalizarDecimal(v) {
        return String(v == null ? '' : v).replace(',', '.');
    }

    // Preserva el foco (y la posición del cursor) de un input dentro de un
    // contenedor que se re-renderiza por completo, para que escribir un
    // caracter no lo saque del campo (re-render en cada 'input').
    function capturarFoco(contenedorSelector) {
        const activo = document.activeElement;
        if (!activo || !$.contains(document.querySelector(contenedorSelector), activo)) { return null; }
        const $activo = $(activo);
        return {
            idx: $activo.attr('data-idx'),
            field: $activo.attr('data-field'),
            selectionStart: activo.selectionStart,
            selectionEnd: activo.selectionEnd,
        };
    }
    function restaurarFoco(contenedorSelector, foco) {
        if (!foco || foco.idx === undefined || !foco.field) { return; }
        const $input = $(contenedorSelector).find('[data-idx="' + foco.idx + '"][data-field="' + foco.field + '"]');
        if (!$input.length) { return; }
        $input.trigger('focus');
        if (typeof foco.selectionStart === 'number' && $input[0].setSelectionRange) {
            try { $input[0].setSelectionRange(foco.selectionStart, foco.selectionEnd); } catch (e) { /* input type=number en algunos navegadores no soporta selectionRange */ }
        }
    }

    // Select2 "catálogo editable": opción fija "Crear X" (ícono +) siempre primera
    // en el dropdown, y un ícono de lápiz por fila que abre la edición de ESE ítem
    // sin seleccionarlo (mismo patrón de presupuestos.js, spec 028).
    const ID_CREAR = '__crear__';

    function templateResultCatalogo($el, opts) {
        return function (data) {
            if (!data.id || data.loading) { return data.text; }
            if (data.id === ID_CREAR) {
                const $fila = $('<span class="d-flex align-items-center justify-content-between w-100 text-primary fw-semibold select2-resultado-crear"></span>');
                $fila.append($('<span></span>').text(data.text));
                $fila.append('<i class="fas fa-plus-circle ms-2"></i>');
                return $fila;
            }
            const $fila = $('<span class="d-flex align-items-center justify-content-between w-100"></span>');
            $fila.append($('<span></span>').text(data.text));
            if (typeof opts.onEditar === 'function') {
                const $lapiz = $('<a href="#" class="js-editar-item text-muted ms-2" title="Editar"><i class="fas fa-pencil-alt"></i></a>');
                $lapiz.on('mousedown mouseup', function (e) { e.stopPropagation(); });
                $lapiz.on('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    $el.select2('close');
                    opts.onEditar(data.id, data);
                });
                $fila.append($lapiz);
            }
            return $fila;
        };
    }


    /**
     * Nombre + saldo de cuenta corriente para el buscador de cliente/proveedor (spec 072, FR-014).
     *
     * Negativo = saldo a favor, positivo = deuda, y con saldo cero se muestra sólo el nombre — que
     * es el caso de la enorme mayoría y no tiene por qué ensuciarse con un "$ 0,00". La distinción
     * va en palabras y no sólo en el signo: en un desplegable el signo menos se pierde de vista, y
     * confundir deuda con crédito es el error caro.
     */
    function etiquetaConSaldo(nombre, saldo) {
        const valor = Number(saldo) || 0;
        if (Math.abs(valor) < 0.005) { return nombre; }
        return nombre + (valor < 0 ? '  ·  a favor ' + money(-valor) : '  ·  debe ' + money(valor));
    }

    function iniciarSelect2Catalogo($el, opciones) {
        if (!hasSelect2 || !$el || !$el.length) { return; }
        const opts = opciones || {};
        const select2Opts = Object.assign({}, opts.select2 || {});
        let ultimoTermino = '';

        const ajaxOrig = select2Opts.ajax;
        const processResultsOrig = ajaxOrig.processResults;
        select2Opts.ajax = Object.assign({}, ajaxOrig, {
            processResults: function (resp, params) {
                ultimoTermino = (params && params.term) || '';
                const out = processResultsOrig ? processResultsOrig(resp, params) : { results: resp };
                if (!params.page) {
                    out.results = [{ id: ID_CREAR, text: opts.textoCrear || 'Crear' }].concat(out.results || []);
                }
                return out;
            },
        });

        select2Opts.templateResult = templateResultCatalogo($el, opts);
        initSelect2($el, select2Opts);

        $el.on('select2:selecting', function (e) {
            if (e.params.args.data.id === ID_CREAR) {
                // `preventDefault()` cancela la selección y, con ella, el cierre automático del
                // desplegable: sin este `close()` la lista queda abierta POR ENCIMA del modal que
                // se acaba de abrir, tapándole los primeros campos.
                e.preventDefault();
                $el.select2('close');
                if (typeof opts.onCrear === 'function') { opts.onCrear(ultimoTermino); }
            }
        });
    }

    $(function () {
        inicializarListado();
        inicializarFormulario();
        inicializarDetalle();
    });

    // ---------------------------------------------------------------------
    // Listado (index)
    // ---------------------------------------------------------------------
    function inicializarListado() {
        const $tabla = $('#tabla-ventas');
        if (!$tabla.length) { return; }

        initSelect2($('#filtro-cliente'), {
            placeholder: 'Todos', allowClear: true, multiple: true,
            ajax: {
                url: rutas.clientesOpciones,
                data: (params) => ({ q: params.term }),
                processResults: (data) => ({ results: data.data.map((c) => ({ id: c.id, text: c.nombre })) }),
            },
        });
        initSelect2($('#filtro-categoria'), { placeholder: 'Todas', allowClear: true });
        initSelect2($('#filtro-etiqueta'), { placeholder: 'Todas', allowClear: true });
        initSelect2($('#filtro-vendedor'), { placeholder: 'Todos', allowClear: true });
        initSelect2($('#filtro-usuario'), { placeholder: 'Todos', allowClear: true });
        initSelect2($('#filtro-medio-cobro'), { placeholder: 'Todos', allowClear: true });
        initSelect2($('#filtro-deposito'), { placeholder: 'Todos', allowClear: true });
        initSelect2($('#filtro-estado-cobro'), { placeholder: 'Todos', allowClear: true });
        initSelect2($('#filtro-estado-factura'), { placeholder: 'Todas', allowClear: true });
        initSelect2($('#filtro-remitos'));
        initSelect2($('#filtro-creada-desde'));

        // --- Rangos de fecha (Emisión / Vencimiento) con presets, mismo patrón que informe-stock.js ---
        let emisionDesde = '';
        let emisionHasta = '';
        let vencimientoDesde = '';
        let vencimientoHasta = '';

        function opcionesRango() {
            const hoy = moment();

            return {
                autoUpdateInput: false,
                opens: 'left',
                locale: {
                    format: 'DD/MM/YYYY', applyLabel: 'Aplicar', cancelLabel: 'Borrar filtro',
                    fromLabel: 'Desde', toLabel: 'Hasta', customRangeLabel: 'Desde - Hasta',
                    daysOfWeek: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sa'],
                    monthNames: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'],
                },
                ranges: {
                    Hoy: [hoy.clone(), hoy.clone()],
                    Ayer: [hoy.clone().subtract(1, 'day'), hoy.clone().subtract(1, 'day')],
                    'Última Semana': [hoy.clone().subtract(6, 'days'), hoy.clone()],
                    'Mes actual': [hoy.clone().startOf('month'), hoy.clone().endOf('month')],
                    'Mes anterior': [hoy.clone().subtract(1, 'month').startOf('month'), hoy.clone().subtract(1, 'month').endOf('month')],
                    'Últimos 30 días': [hoy.clone().subtract(29, 'days'), hoy.clone()],
                    'Año actual': [hoy.clone().startOf('year'), hoy.clone().endOf('year')],
                },
            };
        }

        if ($.fn.daterangepicker) {
            $('#filtro-rango-emision').daterangepicker(opcionesRango());
            $('#filtro-rango-emision').on('apply.daterangepicker', function (e, picker) {
                emisionDesde = picker.startDate.format('YYYY-MM-DD');
                emisionHasta = picker.endDate.format('YYYY-MM-DD');
                $(this).val('Emisión: ' + picker.startDate.format('DD/MM/YYYY') + ' - ' + picker.endDate.format('DD/MM/YYYY'));
                tabla.ajax.reload();
            });
            $('#filtro-rango-emision').on('cancel.daterangepicker', function () {
                emisionDesde = ''; emisionHasta = '';
                $(this).val('');
                tabla.ajax.reload();
            });
            // Borrar el texto a mano (o dejarlo en blanco) no dispara ningún evento del
            // daterangepicker -- sin este listener el filtro seguía aplicado con las fechas
            // viejas aunque el input se viera vacío.
            $('#filtro-rango-emision').on('blur keyup', function () {
                if ($(this).val() === '' && emisionDesde !== '') {
                    emisionDesde = ''; emisionHasta = '';
                    tabla.ajax.reload();
                }
            });
            $('#btn-limpiar-rango-emision').on('click', function () {
                emisionDesde = ''; emisionHasta = '';
                $('#filtro-rango-emision').val('');
                tabla.ajax.reload();
            });

            $('#filtro-rango-vencimiento').daterangepicker(opcionesRango());
            $('#filtro-rango-vencimiento').on('apply.daterangepicker', function (e, picker) {
                vencimientoDesde = picker.startDate.format('YYYY-MM-DD');
                vencimientoHasta = picker.endDate.format('YYYY-MM-DD');
                $(this).val('Vencimiento: ' + picker.startDate.format('D MMM') + ' - ' + picker.endDate.format('D MMM'));
                tabla.ajax.reload();
            });
            $('#filtro-rango-vencimiento').on('cancel.daterangepicker', function () {
                vencimientoDesde = ''; vencimientoHasta = '';
                $(this).val('');
                tabla.ajax.reload();
            });
            $('#filtro-rango-vencimiento').on('blur keyup', function () {
                if ($(this).val() === '' && vencimientoDesde !== '') {
                    vencimientoDesde = ''; vencimientoHasta = '';
                    tabla.ajax.reload();
                }
            });
            $('#btn-limpiar-rango-vencimiento').on('click', function () {
                vencimientoDesde = ''; vencimientoHasta = '';
                $('#filtro-rango-vencimiento').val('');
                tabla.ajax.reload();
            });
        }

        function filtrosActuales() {
            return {
                id: $('#filtro-id').val(),
                cliente_id: $('#filtro-cliente').val(),
                buscar: $('#filtro-buscar').val(),
                creada_desde: $('#filtro-creada-desde').val(),
                estado_cobro: $('#filtro-estado-cobro').val(),
                categoria_id: $('#filtro-categoria').val(),
                estado_factura: $('#filtro-estado-factura').val(),
                factura_buscar: $('#filtro-factura').val(),
                etiqueta_id: $('#filtro-etiqueta').val(),
                vendedor_id: $('#filtro-vendedor').val(),
                remitos: $('#filtro-remitos').val(),
                remito_buscar: $('#filtro-remito-buscar').val(),
                deposito_id: $('#filtro-deposito').val(),
                medio_cobro_id: $('#filtro-medio-cobro').val(),
                usuario_id: $('#filtro-usuario').val(),
                nota_cliente: $('#filtro-nota-cliente').val(),
                nota_interna: $('#filtro-nota-interna').val(),
                servicio_desde: AppFecha.get($('#filtro-servicio-desde')),
                servicio_hasta: AppFecha.get($('#filtro-servicio-hasta')),
                emision_desde: emisionDesde,
                emision_hasta: emisionHasta,
                vencimiento_desde: vencimientoDesde,
                vencimiento_hasta: vencimientoHasta,
            };
        }

        const tabla = $tabla.DataTable({
            processing: true, serverSide: true,
            language: {
                search: 'Buscar:', lengthMenu: 'Mostrar _MENU_ registros',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ ventas', infoEmpty: 'Sin ventas',
                infoFiltered: '(filtrado de _MAX_ en total)', zeroRecords: 'No se encontraron ventas',
                paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' },
                processing: 'Cargando...',
            },
            ajax: { url: rutas.data, data: (d) => $.extend(d, filtrosActuales()) },
            columns: [
                // Selección múltiple (spec 109). Al agregarse como primera columna corrió en uno a
                // todas las demás: `order` y `fixedColumnsLeft` de abajo están ajustados a eso.
                {
                    data: null, orderable: false, searchable: false, className: 'text-center no-colvis',
                    render: function (data, type, row) {
                        // `id_num` y no `id`: `id` puede traer el badge HTML de aviso de ML (rompía el atributo).
                        const id = parseInt(row.id_num, 10);
                        return '<input type="checkbox" class="form-check-input js-chk-venta" data-id="' + id + '" aria-label="Seleccionar venta ' + id + '">';
                    },
                },
                { data: 'acciones', name: 'acciones', orderable: false, searchable: false, className: 'no-colvis' },
                { data: 'id', name: 'id' },
                { data: 'creada_desde', name: 'creada_desde' },
                { data: 'created_at', name: 'created_at' },
                { data: 'fecha_emision', name: 'fecha_emision' },
                { data: 'fecha_validez', name: 'fecha_validez' },
                { data: 'cliente', name: 'cliente.nombre' },
                { data: 'productos', name: 'productos', orderable: false, searchable: false },
                { data: 'categoria', name: 'categoria.nombre' },
                { data: 'subtotal_sin_descuento', name: 'subtotal_sin_descuento', render: money },
                { data: 'descuento', name: 'descuento', render: money },
                { data: 'subtotal_con_descuento', name: 'subtotal_con_descuento', render: money },
                { data: 'total', name: 'total', render: money },
                { data: 'a_cobrar', name: 'a_cobrar', render: money },
                { data: 'cobrado', name: 'cobrado', render: money },
                { data: 'etiquetas', name: 'etiquetas' },
                { data: 'medio_de_cobro', name: 'medio_de_cobro' },
                { data: 'nota_cliente', name: 'nota_cliente' },
                { data: 'nota_interna', name: 'nota_interna' },
                { data: 'lista_precio', name: 'lista_precio' },
                { data: 'vendedor', name: 'vendedor' },
            ],
            order: [[4, 'desc']], // "Creado" (índice 4 desde que existe la columna de selección).
            stateSave: true,
            colReorder: { fixedColumnsLeft: 2 }, // Arrastrar encabezados reordena (se guarda con stateSave); selección y Acciones quedan fijas.
            // El badge de aviso (cancelación/reembolso/mediación posterior) lleva su explicación
            // en un tooltip: las filas se redibujan por AJAX, así que hay que instanciarlos en
            // cada draw y descartar los de la tanda anterior, o quedan colgados en el DOM.
            drawCallback: function () {
                $tabla.find('[data-bs-toggle="tooltip"]').each(function () {
                    if (!window.bootstrap) { return; }
                    window.bootstrap.Tooltip.getInstance(this)?.dispose();
                    new window.bootstrap.Tooltip(this);
                });
            },
            buttons: [
                {
                    extend: 'colvis',
                    text: '<i class="fas fa-table-columns"></i>',
                    className: 'btn btn-outline-secondary',
                    // Selección y Acciones no se pueden ocultar. Por clase y no por índice: con
                    // colReorder el índice cambia al arrastrar (CLAUDE.md, regla de tablas).
                    columns: ':not(.no-colvis)',
                },
            ],
        });

        $tabla.one('init.dt', function () {
            tabla.buttons().container().appendTo('#dt-buttons-ventas');
        });

        // Las Cards de KPIs arriba del listado tienen que reflejar los mismos filtros que la
        // tabla — se recalculan en el server (misma query filtrada) cada vez que la tabla
        // vuelve a pedir datos: reload por Buscar/Limpiar, rango de fechas, eliminar, paginado.
        function actualizarKpis() {
            if (!rutas.kpis) { return; }
            $.getJSON(rutas.kpis, filtrosActuales()).done((kpis) => {
                $('#kpi-cantidad').text(kpis.cantidad);
                $('#kpi-cobrado').text(money(kpis.cobrado));
                $('#kpi-a-cobrar').text(money(kpis.a_cobrar));
                $('#kpi-vencido').text(money(kpis.vencido));
                $('#kpi-total').text(money(kpis.total));
            });
        }
        tabla.on('xhr.dt', actualizarKpis);

        // =================================================================
        // SELECCIÓN MÚLTIPLE + ENVÍO MASIVO A ARCA (spec 109)
        // =================================================================
        // La selección es una lista EXPLÍCITA de ids que sobrevive al paginado, al orden, a la
        // búsqueda y a los filtros (ampliación 06/12/2026): se puede ir marcando ventas a lo largo
        // de varias páginas sin perder las de las anteriores. Lo que se termina enviando es
        // exactamente esa lista, y antes de confirmar se muestra venta por venta.
        const seleccion = new Set();

        function esc(texto) { return $('<div>').text(texto == null ? '' : String(texto)).html(); }

        function idsDePagina() {
            return $tabla.find('tbody .js-chk-venta').map(function () { return parseInt($(this).data('id'), 10); }).get();
        }

        function sincronizarCheckboxes() {
            const ids = idsDePagina();
            $tabla.find('tbody .js-chk-venta').each(function () {
                $(this).prop('checked', seleccion.has(parseInt($(this).data('id'), 10)));
            });
            const marcadas = ids.filter((id) => seleccion.has(id)).length;
            $('#chk-seleccionar-todo')
                .prop('checked', ids.length > 0 && marcadas === ids.length)
                .prop('indeterminate', marcadas > 0 && marcadas < ids.length);
        }

        function actualizarBarraSeleccion() {
            const cantidad = seleccion.size;
            const $barra = $('#barra-seleccion');
            if (cantidad === 0) {
                $barra.addClass('d-none').removeClass('d-flex');
                return;
            }
            $barra.removeClass('d-none').addClass('d-flex');
            $('#barra-seleccion-cantidad').text(cantidad);
            $('#barra-seleccion-sufijo').text(cantidad === 1 ? 'venta seleccionada' : 'ventas seleccionadas');

            const enPagina = idsDePagina().filter((id) => seleccion.has(id)).length;
            const fuera = cantidad - enPagina;
            $('#barra-seleccion-fuera').text(fuera > 0 ? '(' + enPagina + ' en esta página y ' + fuera + ' en otras páginas o filtros)' : '');

            const total = tabla.page.info().recordsDisplay;
            const $todos = $('#barra-seleccion-todos');
            if (total > idsDePagina().length && enPagina === idsDePagina().length && filtroAgregado !== claveFiltro()) {
                $todos.removeClass('d-none').text('Seleccionar las ' + total + ' ventas del filtro actual');
            } else {
                $todos.addClass('d-none');
            }
        }

        // Firma del filtro + búsqueda actuales, para no ofrecer "Seleccionar las N" otra vez después
        // de haberlas agregado con ese mismo filtro.
        let filtroAgregado = null;
        function claveFiltro() {
            const p = $.extend({}, tabla.ajax.params());
            delete p.start; delete p.length; delete p.draw; delete p.order; delete p._;
            return JSON.stringify(p);
        }

        function limpiarSeleccion() {
            seleccion.clear();
            filtroAgregado = null;
            sincronizarCheckboxes();
            actualizarBarraSeleccion();
        }

        // Cada página nueva se dibuja con las marcas de la selección (no se limpia nada al paginar).
        tabla.on('draw.dt', function () { sincronizarCheckboxes(); actualizarBarraSeleccion(); });

        $tabla.on('change', '.js-chk-venta', function () {
            const id = parseInt($(this).data('id'), 10);
            if (this.checked) { seleccion.add(id); } else { seleccion.delete(id); }
            sincronizarCheckboxes();
            actualizarBarraSeleccion();
        });

        // El checkbox de cabecera marca / desmarca sólo la página visible.
        $('#chk-seleccionar-todo').on('change', function () {
            const marcar = this.checked;
            idsDePagina().forEach((id) => { if (marcar) { seleccion.add(id); } else { seleccion.delete(id); } });
            sincronizarCheckboxes();
            actualizarBarraSeleccion();
        });

        // "Seleccionar las N ventas del filtro": el server resuelve el filtro + la búsqueda actuales
        // con la misma DataTable del listado y devuelve los ids, que se SUMAN a la selección.
        $('#barra-seleccion-todos').on('click', function (e) {
            e.preventDefault();
            const params = $.extend({}, tabla.ajax.params(), { start: 0, length: -1 });
            const $link = $(this).addClass('disabled').text('Buscando las ventas…');
            // Form-encoded, igual que el pedido propio de la DataTable: el server (Yajra) compara
            // `searchable`/`orderable` contra el string "true", y en JSON llegarían como booleanos
            // y el buscador global se ignoraría en silencio.
            $.ajax({ url: rutas.arcaMasivoIds, method: 'POST', data: params }).done((resp) => {
                (resp.ids || []).forEach((id) => seleccion.add(id));
                filtroAgregado = claveFiltro();
                sincronizarCheckboxes();
                toast('info', 'Se agregaron las ' + resp.total + ' ventas del filtro a la selección.');
            }).fail(() => {
                toast('error', 'No se pudieron seleccionar las ventas del filtro.');
            }).always(() => {
                $link.removeClass('disabled');
                actualizarBarraSeleccion();
            });
        });

        $('#barra-seleccion-cerrar').on('click', limpiarSeleccion);

        // ---- Envío masivo a ARCA ----
        // Estado del lote: vive sólo acá, mientras el modal está abierto (research.md §3). Si el
        // usuario cierra el navegador, las tandas que falten no se envían — deseable, no un defecto:
        // ante la duda, que no se emita. Igual se le avisa antes de salir con un envío en curso.
        const lote = {
            enviables: [], ids: [], datos: {}, pendientes: [], resultados: {},
            enCurso: false, tamanoTanda: 10, total: 0,
        };

        window.addEventListener('beforeunload', function (e) {
            if (lote.enCurso) { e.preventDefault(); e.returnValue = ''; }
        });

        const ESTADOS = {
            cola: '<span class="badge bg-light text-dark border">En cola</span>',
            enviando: '<span class="badge bg-info text-dark"><i class="fas fa-spinner fa-spin me-1"></i>Enviando…</span>',
            aprobado: '<span class="badge bg-success"><i class="fas fa-check me-1"></i>CAE obtenido</span>',
            rechazado: '<span class="badge bg-danger"><i class="fas fa-xmark me-1"></i>Rechazada por ARCA</span>',
            omitida: '<span class="badge bg-secondary">Omitida</span>',
            no_enviada: '<span class="badge bg-warning text-dark"><i class="fas fa-pause me-1"></i>No enviada</span>',
        };

        function filaVenta(v, columnaFinal) {
            return '<td>' + v.id + '</td><td class="text-nowrap">' + esc(v.comprobante || '-') + '</td>' +
                '<td>' + esc(v.fecha || '-') + '</td><td>' + esc(v.cliente) + '</td>' +
                '<td class="text-end text-nowrap">' + (v.total == null ? '-' : money(v.total)) + '</td>' + columnaFinal;
        }

        function pintarEstado(id, estado, detalleHtml) {
            const $fila = $('#masivo-arca-resultados tr[data-id="' + id + '"]');
            $fila.attr('data-estado', estado)
                .removeClass('table-success table-danger table-warning table-info')
                .addClass({ aprobado: 'table-success', rechazado: 'table-danger', no_enviada: 'table-warning', enviando: 'table-info' }[estado] || '');
            $fila.find('.js-estado').html(ESTADOS[estado] + (detalleHtml || ''));
        }

        function pintarResultado(r) {
            lote.resultados[r.id] = r;
            let detalle = '';
            if (r.estado === 'aprobado') {
                detalle = '<div class="small mt-1">Comprobante <strong>' + esc(r.numero || '-') + '</strong> · CAE ' + esc(r.cae || '-') + '</div>';
            } else if (r.mensaje) {
                // El texto de ARCA se muestra tal cual (FR-020): es el único dato con el que el
                // usuario puede corregir la Venta. Se escapa, no se reformula ni se trunca.
                detalle = '<div class="small mt-1 text-wrap">' + esc(r.mensaje) + '</div>';
            }
            pintarEstado(r.id, r.estado, detalle);
        }

        function contar() {
            const c = { aprobado: 0, rechazado: 0, no_enviada: 0, omitida: 0 };
            // Sólo las de la corrida actual: en un reintento, las ya aprobadas antes no se recuentan.
            lote.ids.forEach((id) => { const r = lote.resultados[id]; if (r) { c[r.estado] = (c[r.estado] || 0) + 1; } });
            return c;
        }

        function actualizarProgreso() {
            const c = contar();
            const procesadas = c.aprobado + c.rechazado + c.omitida + c.no_enviada;
            const pct = lote.total ? Math.round((procesadas / lote.total) * 100) : 0;
            $('#masivo-arca-progreso-barra').css('width', pct + '%').text(pct + '%');
            $('#masivo-arca-progreso-contador').text(procesadas + ' de ' + lote.total + ' procesadas');
            $('#masivo-arca-cont-aprobadas').text(c.aprobado);
            $('#masivo-arca-cont-rechazadas').text(c.rechazado);
            $('#masivo-arca-cont-no-enviadas').text(c.no_enviada + c.omitida);
            $('#masivo-arca-cont-cola').text(Math.max(lote.total - procesadas, 0));
        }

        function finalizarLote(cortado) {
            lote.enCurso = false;
            const c = contar();
            $('#masivo-arca-progreso-barra').removeClass('progress-bar-animated');
            $('#masivo-arca-progreso-texto').text(cortado ? 'Envío detenido.' : 'Envío finalizado.');
            $('#masivo-arca-resumen-final').removeClass('d-none alert-success alert-warning')
                .addClass(c.rechazado + c.no_enviada + c.omitida === 0 ? 'alert-success' : 'alert-warning')
                .html('<strong>' + c.aprobado + '</strong> comprobante(s) emitido(s) con CAE · <strong>' + c.rechazado +
                    '</strong> rechazada(s) por ARCA · <strong>' + (c.no_enviada + c.omitida) + '</strong> sin enviar.' +
                    (c.rechazado > 0 ? '<div class="small mt-1">Las rechazadas muestran el motivo que devolvió ARCA: corregí la venta y volvé a enviarla.</div>' : ''));
            $('#btn-cerrar-arca-masivo, #btn-cerrar-progreso-arca').removeClass('d-none');
            // FR-023a: reintentar sólo lo que quedó (rechazadas y no enviadas), nunca las aprobadas.
            const reintentables = lote.enviables.filter((id) => ['rechazado', 'no_enviada'].includes(lote.resultados[id]?.estado));
            $('#btn-reintentar-arca-masivo').toggleClass('d-none', reintentables.length === 0)
                .html('<i class="fas fa-rotate-right me-1"></i>' + (reintentables.length === 1 ? 'Reintentar la no emitida' : 'Reintentar las ' + reintentables.length + ' no emitidas'));
            $('#masivo-arca-filtros').removeClass('d-none');

            // Las que obtuvieron CAE salen de la selección: ya no hay nada más que hacer con ellas.
            lote.enviables.forEach((id) => { if (lote.resultados[id]?.estado === 'aprobado') { seleccion.delete(id); } });

            toast(c.aprobado > 0 && c.rechazado + c.no_enviada === 0 ? 'success' : 'warning',
                c.aprobado + ' emitida(s), ' + c.rechazado + ' rechazada(s), ' + (c.no_enviada + c.omitida) + ' sin enviar.',
                'Envío a ARCA ' + (cortado ? 'detenido' : 'terminado'));
        }

        function procesarSiguienteTanda() {
            if (lote.pendientes.length === 0) { finalizarLote(false); return; }

            const tanda = lote.pendientes.splice(0, lote.tamanoTanda);
            tanda.forEach((id) => pintarEstado(id, 'enviando'));
            $.ajax({
                url: rutas.arcaMasivoTanda, method: 'POST', contentType: 'application/json',
                data: JSON.stringify({ ids: tanda }),
            }).done((resp) => {
                (resp.resultados || []).forEach(pintarResultado);
                actualizarProgreso();

                if (resp.arca_no_disponible) {
                    // Las que seguían en cola tampoco se mandan: quedan como "no enviadas".
                    lote.pendientes.forEach((id) => pintarResultado({ id: id, estado: 'no_enviada', mensaje: 'No se envió: el lote se detuvo porque ARCA dejó de responder.' }));
                    lote.pendientes = [];
                    actualizarProgreso();
                    $('#masivo-arca-corte').removeClass('d-none')
                        .text(resp.mensaje || 'ARCA no está disponible. Se detuvo el envío.');
                    finalizarLote(true);
                    return;
                }
                procesarSiguienteTanda();
            }).fail((xhr) => {
                const mensaje = xhr.responseJSON?.mensaje || 'Se interrumpió el envío por un error de conexión.';
                tanda.concat(lote.pendientes).forEach((id) => pintarResultado({ id: id, estado: 'no_enviada', mensaje: 'No se envió: ' + mensaje }));
                lote.pendientes = [];
                actualizarProgreso();
                $('#masivo-arca-corte').removeClass('d-none').text(mensaje);
                finalizarLote(true);
            });
        }

        function arrancarLote(ids) {
            lote.pendientes = ids.slice();
            lote.ids = ids.slice();
            lote.total = ids.length;
            lote.enCurso = true;
            ids.forEach((id) => { delete lote.resultados[id]; });

            const $cuerpo = $('#masivo-arca-resultados').empty();
            ids.forEach((id) => {
                $cuerpo.append('<tr data-id="' + id + '" data-estado="cola">' + filaVenta(lote.datos[id], '<td class="js-estado">' + ESTADOS.cola + '</td>') + '</tr>');
            });
            $('#masivo-arca-corte').addClass('d-none').empty();
            $('#masivo-arca-resumen-final').addClass('d-none').empty();
            $('#masivo-arca-filtros').addClass('d-none');
            $('#masivo-arca-filtros [data-filtro="todas"]').trigger('click');
            $('#btn-cerrar-arca-masivo, #btn-cerrar-progreso-arca, #btn-reintentar-arca-masivo').addClass('d-none');
            $('#masivo-arca-progreso-barra').addClass('progress-bar-animated');
            $('#masivo-arca-progreso-texto').text('Enviando a ARCA… no cierres esta pestaña.');
            actualizarProgreso();

            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-progreso-arca-masivo')).show();
            procesarSiguienteTanda();
        }

        // Filtro de la tabla de resultados (al terminar): ver sólo las rechazadas, etc.
        $('#masivo-arca-filtros').on('click', '[data-filtro]', function () {
            const filtro = $(this).data('filtro');
            $('#masivo-arca-filtros [data-filtro]').removeClass('active');
            $(this).addClass('active');
            $('#masivo-arca-resultados tr').each(function () {
                const estado = $(this).attr('data-estado');
                const ver = filtro === 'todas' || estado === filtro || (filtro === 'no_enviada' && estado === 'omitida');
                $(this).toggleClass('d-none', !ver);
            });
        });

        $('#barra-seleccion-arca').on('click', function () {
            if (lote.enCurso) { toast('warning', 'Ya hay un envío a ARCA en curso.'); return; }
            if (seleccion.size === 0) { return; }

            const $btn = $(this);
            window.AppBtn ? window.AppBtn.loading($btn, true) : $btn.prop('disabled', true);
            $.ajax({
                url: rutas.arcaMasivoPrevisualizar, method: 'POST', contentType: 'application/json',
                data: JSON.stringify({ ids: Array.from(seleccion) }),
            }).done((resp) => {
                lote.enviables = resp.enviables.map((v) => v.id);
                lote.tamanoTanda = resp.tamano_tanda || 10;
                lote.datos = {};
                lote.resultados = {};
                resp.enviables.forEach((v) => { lote.datos[v.id] = v; });

                $('#masivo-arca-resumen').html(
                    resp.total_enviables > 0
                        ? 'Seleccionaste <strong>' + resp.total_seleccionadas + '</strong> venta(s). Se van a enviar a ARCA <strong>' +
                          resp.total_enviables + '</strong>, por un total de <strong>' + money(resp.importe_total) + '</strong>' +
                          (resp.total_omitidas > 0 ? ', y se omiten <strong>' + resp.total_omitidas + '</strong> (abajo, con el motivo).' : '.')
                        : '<span class="text-danger fw-semibold">Ninguna de las ' + resp.total_seleccionadas + ' ventas seleccionadas se puede enviar a ARCA.</span>'
                );

                const $enviables = $('#masivo-arca-enviables').empty();
                resp.enviables.forEach((v) => {
                    $enviables.append('<tr>' + filaVenta(v, '<td>' + esc(v.tipo ? 'Factura ' + v.tipo : '-') + '</td>') + '</tr>');
                });
                $('#masivo-arca-enviables-titulo').text('Se van a enviar estas ' + resp.total_enviables + ' venta(s), en este orden:');
                $('#masivo-arca-enviables-cont').toggleClass('d-none', resp.total_enviables === 0);

                const $omitidas = $('#masivo-arca-omitidas').empty();
                resp.omitidas.forEach((v) => {
                    $omitidas.append('<tr>' + filaVenta(v, '<td class="small text-wrap">' + esc(v.motivo) + '</td>') + '</tr>');
                });
                $('#masivo-arca-omitidas-titulo').text('No se van a enviar estas ' + resp.total_omitidas + ':');
                $('#masivo-arca-omitidas-cont').toggleClass('d-none', resp.total_omitidas === 0);

                // FR-014: sin nada que enviar no se ofrece confirmar, pero sí se muestran los motivos.
                $('#btn-confirmar-arca-masivo').toggleClass('d-none', resp.total_enviables === 0)
                    .html('<i class="fas fa-paper-plane me-1"></i>Emitir ' + resp.total_enviables + ' comprobante(s) en ARCA');
                $('#masivo-arca-advertencia').toggleClass('d-none', resp.total_enviables === 0);

                bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-confirmar-arca-masivo')).show();
            }).fail((xhr) => {
                // Precondición global (sin certificado) o selección inválida: ni se contactó a ARCA.
                const errores = xhr.responseJSON?.errors;
                const primero = errores ? Object.values(errores)[0] : null;
                toast('error', xhr.responseJSON?.mensaje || (primero && primero[0]) || 'No se pudo preparar el envío a ARCA.');
            }).always(() => {
                window.AppBtn ? window.AppBtn.loading($btn, false) : $btn.prop('disabled', false);
            });
        });

        $('#btn-confirmar-arca-masivo').on('click', function () {
            if (lote.enCurso || lote.enviables.length === 0) { return; }   // FR-024: guarda contra doble disparo.
            bootstrap.Modal.getInstance(document.getElementById('modal-confirmar-arca-masivo'))?.hide();
            arrancarLote(lote.enviables);
        });

        $('#btn-reintentar-arca-masivo').on('click', function () {
            if (lote.enCurso) { return; }
            const reintentables = lote.enviables.filter((id) => ['rechazado', 'no_enviada'].includes(lote.resultados[id]?.estado));
            if (reintentables.length === 0) { return; }
            arrancarLote(reintentables);
        });

        // FR-025: al cerrar, refrescar tabla y KPIs sin recargar la página (se mantiene la página).
        $('#modal-progreso-arca-masivo').on('hidden.bs.modal', function () {
            if (Object.values(lote.resultados).some((r) => r.estado === 'aprobado')) { tabla.ajax.reload(null, false); }
            actualizarBarraSeleccion();
        });

        $('#btn-aplicar-filtros').on('click', () => tabla.ajax.reload());
        // Excluye .select2-search__field: es el buscador inline de los filtros multi-select
        // (ej. filtro-cliente); ahí Enter tiene que elegir el ítem resaltado, no disparar la
        // búsqueda a mitad de selección.
        $('#panel-filtros').on('keydown', 'input:not(.select2-search__field), select', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); $('#btn-aplicar-filtros').trigger('click'); }
        });
        $('#btn-limpiar-filtros').on('click', () => {
            $('#filtro-id, #filtro-factura, #filtro-remito-buscar, #filtro-nota-cliente, #filtro-nota-interna, #filtro-servicio-desde, #filtro-servicio-hasta').val('');
            $('#filtro-cliente, #filtro-categoria, #filtro-etiqueta, #filtro-vendedor, #filtro-usuario').val(null).trigger('change');
            $('#filtro-estado-cobro, #filtro-estado-factura, #filtro-remitos, #filtro-medio-cobro, #filtro-deposito, #filtro-creada-desde').val('').trigger('change');
            emisionDesde = ''; emisionHasta = '';
            vencimientoDesde = ''; vencimientoHasta = '';
            $('#filtro-rango-emision, #filtro-rango-vencimiento').val('');
            tabla.ajax.reload();
        });

        // "Agregar Cobranza" desde el menú de fila: abre el mismo modal de la ficha sin salir del
        // listado. Los importes (Total / A Cobrar) y las cuentas se piden al server en el momento —
        // no se toman de la fila, que puede estar desactualizada respecto de NC/ND o de una
        // cobranza que alguien registró en paralelo.
        $(document).on('click', '.js-agregar-cobranza', function (e) {
            e.preventDefault();
            const id = $(this).data('id');
            const $item = $(this);
            $item.addClass('disabled');
            $.getJSON(rutas.show + '/' + id + '/cobranza-contexto')
                .done((resp) => {
                    if (resp.aCobrar <= 0) {
                        toast('info', 'Esta venta ya está cobrada.');
                        return;
                    }
                    ModalCobranza.abrir(
                        {
                            titulo: 'Cobranza — Venta ' + (resp.comprobante || '#' + id),
                            total: resp.total,
                            aCobrar: resp.aCobrar,
                            cuentas: resp.cuentas,
                            cuentaVueltoDefault: resp.cuentaVueltoDefault,
                            rutas: ModalCobranza.rutasDe(id),
                        },
                        () => { tabla.ajax.reload(null, false); }
                    );
                })
                .fail(() => toast('error', 'No se pudo abrir la cobranza de esta venta.'))
                .always(() => $item.removeClass('disabled'));
        });

        $(document).on('click', '.js-imprimir', function (e) {
            e.preventDefault();
            const url = rutas.pdf + '/' + $(this).data('id') + '/pdf';
            if (window.AppPdf) { window.AppPdf.abrir(url, 'Detalle de Venta'); } else { window.open(url, '_blank'); }
        });
        $(document).on('click', '.js-imprimir-ticket', function (e) {
            e.preventDefault();
            const url = rutas.ticket + '/' + $(this).data('id') + '/ticket';
            if (window.AppPdf) { window.AppPdf.abrir(url, 'Ticket'); } else { window.open(url, '_blank'); }
        });

        let idAEliminar = null;
        $(document).on('click', '.js-eliminar', function (e) {
            e.preventDefault();
            idAEliminar = $(this).data('id');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-eliminar-venta')).show();
        });
        $('#btn-confirmar-eliminar').on('click', function () {
            if (!idAEliminar) { return; }
            $.ajax({ url: rutas.show + '/' + idAEliminar, method: 'DELETE' })
                .done(() => {
                    toast('success', 'Venta eliminada.');
                    tabla.ajax.reload(null, false);
                    bootstrap.Modal.getInstance(document.getElementById('modal-eliminar-venta'))?.hide();
                })
                .fail((xhr) => toast('error', xhr.responseJSON?.mensaje || 'No se pudo eliminar.'));
        });

        inicializarArca(() => tabla.ajax.reload(null, false));
    }

    // ---------------------------------------------------------------------
    // Envío manual a ARCA (spec 040) — reemplaza el trigger automático que causó el incidente
    // del 04/08/2026. El resultado real de ARCA (aprobado o rechazado) va en un modal
    // persistente (FR-007); un rechazo de precondición (422, ni siquiera llegó a ARCA) va en
    // toast (FR-007a). Compartido por el listado y el detalle de la venta.
    // ---------------------------------------------------------------------
    // Modal persistente con el resultado real de ARCA (FR-007); lo usan el listado, el detalle
    // y el formulario de edición.
    function mostrarResultadoArca(resp) {
        const $body = $('#modal-resultado-arca-body');
        if (resp.ok) {
            const cf = resp.comprobante_fiscal || {};
            $body.html(
                '<p class="text-success fw-bold mb-2"><i class="fas fa-check-circle me-1"></i> CAE obtenido correctamente.</p>' +
                '<div><strong>CAE:</strong> ' + (cf.cae || '-') + '</div>' +
                '<div><strong>Vencimiento:</strong> ' + (cf.cae_vencimiento || '-') + '</div>' +
                '<div><strong>Número:</strong> ' + (cf.numero || '-') + '</div>'
            );
        } else {
            $body.html(
                '<p class="text-danger fw-bold mb-2"><i class="fas fa-times-circle me-1"></i> ARCA rechazó el envío.</p>' +
                '<div>' + (resp.mensaje || 'Motivo no informado.') + '</div>'
            );
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-resultado-arca')).show();
    }

    // Spec 126: gestión pedida por mensaje de Mercado Libre, resuelta desde el detalle de la venta.
    $(document).on('click', '.js-resolver-gestion-ml', function () {
        const $boton = $(this).prop('disabled', true);
        $.ajax({ url: $boton.data('url'), method: 'PATCH', data: { estado: 'resuelta' } })
            .done(function () {
                $boton.closest('.js-gestion-ml').remove();
                toast('success', 'Gestión resuelta.');
            })
            .fail(function (xhr) {
                $boton.prop('disabled', false);
                toast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo cambiar la gestión.');
            });
    });

    function inicializarArca(alEnviar) {
        if (!document.getElementById('modal-confirmar-arca')) { return; }

        let $btnArcaPendiente = null;

        $(document).on('click', '.js-enviar-arca', function (e) {
            e.preventDefault();
            const $btn = $(this);
            if ($btn.hasClass('disabled')) { return; }
            $btnArcaPendiente = $btn;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-confirmar-arca')).show();
        });
        $('#btn-confirmar-arca').on('click', function () {
            const $btn = $btnArcaPendiente;
            if (!$btn) { return; }
            bootstrap.Modal.getInstance(document.getElementById('modal-confirmar-arca'))?.hide();

            $btn.addClass('disabled');
            $.ajax({ url: $btn.data('url'), method: 'POST' })
                .done((resp) => {
                    mostrarResultadoArca(resp);
                    if (typeof alEnviar === 'function') { alEnviar(resp); }
                })
                .fail((xhr) => {
                    if (xhr.status === 422) {
                        toast('error', xhr.responseJSON?.mensaje || 'No se pudo enviar a ARCA.');
                    } else {
                        mostrarResultadoArca(xhr.responseJSON || { ok: false, mensaje: 'No se pudo enviar a ARCA.' });
                    }
                })
                .always(() => {
                    $btn.removeClass('disabled');
                    $btnArcaPendiente = null;
                });
        });
    }

    // ---------------------------------------------------------------------
    // Formulario (create/edit)
    // ---------------------------------------------------------------------
    function inicializarFormulario() {
        const $tablaItems = $('#tabla-items');
        if (!$tablaItems.length) { return; }

        const data = window.VentaFormData || {};
        let items = Array.isArray(data.items) && data.items.length ? data.items.slice() : [];
        let conceptos = Array.isArray(data.conceptos) && data.conceptos.length ? data.conceptos.slice() : [];

        // ---- Categoría de ventas (catálogo con Select2 + crear/renombrar/eliminar) ----
        let categoriasVenta = (cfg.categorias || []).slice();
        const $categoriaSel = $('#f-categoria');
        let categoriaPrevia = '';

        function actualizarBotonesCategoria() {
            const val = $categoriaSel.val();
            const cat = categoriasVenta.find((c) => String(c.id) === String(val));
            const real = !!val && val !== '__nuevo__' && !(cat && cat.es_sistema);
            $('#btn-renombrar-categoria, #btn-eliminar-categoria').toggleClass('d-none', !real);
        }

        function renderCategorias(selectedId) {
            const sel = selectedId ? String(selectedId) : '';
            $categoriaSel.empty();
            $categoriaSel.append(new Option('', '', false, !sel));
            $categoriaSel.append(new Option('＋ Crear Categoría de ventas', '__nuevo__', false, false));
            categoriasVenta.forEach((c) => $categoriaSel.append(new Option(c.nombre, c.id, false, String(c.id) === sel)));
            refreshSelect2($categoriaSel);
            categoriaPrevia = sel;
            actualizarBotonesCategoria();
        }

        initSelect2($categoriaSel, { placeholder: 'Seleccioná una Categoría', allowClear: true });
        renderCategorias('');

        $categoriaSel.on('change', function () {
            const val = $(this).val();
            if (val === '__nuevo__') {
                $(this).val(categoriaPrevia).trigger('change.select2');
                abrirModalCategoria('crear', '', '');
            } else {
                categoriaPrevia = val || '';
                actualizarBotonesCategoria();
            }
        });

        // ---- Vendedor (catálogo con Select2 + crear/renombrar/eliminar, spec 020) ----
        let vendedores = (cfg.vendedores || []).slice();
        const $vendedorSel = $('#f-vendedor');
        let vendedorPrevio = '';

        function actualizarBotonesVendedor() {
            const val = $vendedorSel.val();
            const real = !!val && val !== '__nuevo__';
            $('#btn-renombrar-vendedor, #btn-eliminar-vendedor').toggleClass('d-none', !real);
        }

        function renderVendedores(selectedId) {
            const sel = selectedId ? String(selectedId) : '';
            $vendedorSel.empty();
            $vendedorSel.append(new Option('', '', false, !sel));
            $vendedorSel.append(new Option('＋ Crear Vendedor', '__nuevo__', false, false));
            vendedores.forEach((v) => $vendedorSel.append(new Option(v.nombre, v.id, false, String(v.id) === sel)));
            refreshSelect2($vendedorSel);
            vendedorPrevio = sel;
            actualizarBotonesVendedor();
        }

        initSelect2($vendedorSel, { placeholder: 'Seleccioná un Vendedor', allowClear: true });
        renderVendedores(data.vendedorId || (data.defaults && data.defaults.vendedorId) || '');

        $vendedorSel.on('change', function () {
            const val = $(this).val();
            if (val === '__nuevo__') {
                $(this).val(vendedorPrevio).trigger('change.select2');
                abrirModalVendedor('crear', '', '');
            } else {
                vendedorPrevio = val || '';
                actualizarBotonesVendedor();
            }
        });

        initSelect2($('#f-lista-precio'));
        initSelect2($('#f-etiquetas'), { tags: true, tokenSeparators: [','], placeholder: 'Buscar o crear etiqueta...' });
        initSelect2($('#f-deposito'), { placeholder: 'Seleccioná un Depósito' });


        // ---- Cliente (catálogo editable inline: "Crear Cliente" + lápiz por fila, abren la
        // ficha COMPLETA de Cliente — mismo modal que en el módulo Clientes) ----
        if (window.ClienteModal) {
            window.ClienteModal.init({
                store: rutas.clientesStore,
                show: rutas.clientesUpdateBase,
                localidades: rutas.clientesLocalidades,
                verificarDocumento: rutas.clientesVerificarDocumento,
            });
        }

        // Domicilio del cliente elegido, para precargar la dirección del modal de planificación
        // (spec 107 US6, FR-035). Se actualiza al elegir/crear/editar el cliente.
        let domicilioClienteVenta = '';

        function aplicarClienteGuardado(cliente) {
            domicilioClienteVenta = cliente.domicilio || '';
            const $clienteSel = $('#f-cliente');
            $clienteSel.find('option[value="' + cliente.id + '"]').remove();
            $clienteSel.append(new Option(cliente.nombre, cliente.id, true, true));
            refreshSelect2($clienteSel);
            aplicarAutocompletadoCliente(cliente);
        }

        iniciarSelect2Catalogo($('#f-cliente'), {
            select2: {
                placeholder: 'Seleccionar Cliente',
                ajax: {
                    url: rutas.clientesOpciones,
                    data: (params) => ({ q: params.term }),
                    processResults: (resp) => ({ results: resp.data.map((c) => ({ id: c.id, text: etiquetaConSaldo(c.nombre, c.saldo), cliente: c })) }),
                },
            },
            textoCrear: 'Crear Cliente',
            onCrear: (termino) => window.ClienteModal && window.ClienteModal.crear(termino, aplicarClienteGuardado),
            onEditar: (id) => window.ClienteModal && window.ClienteModal.editar(id, aplicarClienteGuardado),
        });

        // Buscador de productos con foco persistente (spec 071): widget propio en vez de Select2,
        // porque el pedido del cliente (cargar varios productos seguidos sin tocar el mouse) es
        // imposible con Select2 por arquitectura del componente — ver research.md Decisión 1.
        window.BuscadorCatalogo && window.BuscadorCatalogo.montar('#f-producto', {
            placeholder: 'Buscar producto...',
            buscar: (termino) => $.get(rutas.productosOpciones, {
                q: termino,
                incluir_servicios: 1,
                lista_precio_id: $('#f-lista-precio').val() || null,
            }).then((resp) => resp.data),
            formatear: (p) => '(' + p.id + ') ' + p.nombre + (p.codigo ? ' (' + p.codigo + ')' : ''),
            onElegir: (producto) => {
                items.unshift({ producto_id: producto.id, descripcion: producto.nombre, cantidad: 1, precio_unitario: producto.precio || 0, descuento_pct: null, iva_pct: producto.iva_venta_pct || '21', _precioCatalogoOriginal: producto.precio || 0 });
                renderItems();
            },
        });

        if (data.cliente) {
            domicilioClienteVenta = data.cliente.domicilio || '';
            $('#f-cliente').append(new Option(data.cliente.nombre, data.cliente.id, true, true));
            refreshSelect2($('#f-cliente'));
        }
        // Defaults de Configuración & Ajustes → Ventas (spec 043): sólo vienen presentes cuando
        // es alta nueva (ni edición ni conversión desde Presupuesto, ver VentaController@create).
        const defaults = data.defaults || {};
        if (data.categoriaId) { renderCategorias(data.categoriaId); } else if (defaults.categoriaId) { renderCategorias(defaults.categoriaId); }
        if (data.listaPrecioId) { $('#f-lista-precio').val(data.listaPrecioId); } else if (defaults.listaPrecioId) { $('#f-lista-precio').val(defaults.listaPrecioId); }
        // Los campos de fecha son texto dd/mm/aaaa: se leen y escriben con `AppFecha`, nunca con
        // `.val()` crudo, que devolvería `05/08/2026` y lo mandaría así al backend.
        if (data.fechaEmision) { AppFecha.set($('#f-fecha-emision'), data.fechaEmision); }
        if (data.fechaVtoCobro) { AppFecha.set($('#f-fecha-vto-cobro'), data.fechaVtoCobro); }
        if (data.servicioDesde) { AppFecha.set($('#f-servicio-desde'), data.servicioDesde); }
        if (data.servicioHasta) { AppFecha.set($('#f-servicio-hasta'), data.servicioHasta); }
        // Casi todas las ventas son del día, así que Servicio Desde/Hasta arrancan en la Emisión y
        // la siguen mientras el vendedor no los toque. Sólo en edición manda la fecha que la venta
        // ya trae — la conversión desde Presupuesto se comporta igual que un alta nueva: la fecha
        // del presupuesto no se arrastra, porque la venta se genera ahora, no cuando se presupuestó.
        if (!data.venta) {
            AppFecha.seguir($('#f-fecha-emision'), [$('#f-servicio-desde'), $('#f-servicio-hasta')]);
        }
        refreshSelect2($('#f-lista-precio'));
        if (data.venta && data.venta.tipo_comprobante) {
            $('#f-tipo-comprobante').val(data.venta.tipo_comprobante);
        } else if (data.cliente && data.cliente.tipoComprobante) {
            // Conversión desde Presupuesto: el tipo que corresponde al cliente (A si es RI).
            $('#f-tipo-comprobante').val(data.cliente.tipoComprobante);
        } else if (defaults.tipoComprobante) {
            $('#f-tipo-comprobante').val(defaults.tipoComprobante);
        }
        if (defaults.fechaVtoCobro && !AppFecha.get($('#f-fecha-vto-cobro'))) { AppFecha.set($('#f-fecha-vto-cobro'), defaults.fechaVtoCobro); }
        $('#f-deposito').val(data.depositoId || defaults.depositoId || '').trigger('change.select2');
        if (!$('#f-deposito option').length) {
            $('#f-deposito').prop('disabled', true);
            $('#btn-guardar-venta').prop('disabled', true);
            toast('error', 'No hay Depósitos activos — creá uno en Configuración & Ajustes → Depósitos antes de cargar una Venta.');
        }
        setModoDescuentoGeneral(data.descuentoGeneralTipo || 'porcentaje', false);
        if (data.descuentoGeneralTipo === 'monto') {
            if (data.descuentoGeneralMonto !== undefined && data.descuentoGeneralMonto !== null) { $('#f-descuento-general').val(data.descuentoGeneralMonto); }
        } else if (data.descuentoGeneralPct !== undefined && data.descuentoGeneralPct !== null) {
            $('#f-descuento-general').val(data.descuentoGeneralPct);
        }
        if (data.notaCliente) { $('#f-nota-cliente').val(data.notaCliente); }
        if (data.notaInterna) { $('#f-nota-interna').val(data.notaInterna); }
        if (data.formasPago) { $('#f-formas-pago').val(data.formasPago); }
        if (data.metodosEnvio) { $('#f-metodos-envio').val(data.metodosEnvio); }
        if (Array.isArray(data.etiquetas)) {
            data.etiquetas.forEach((nombre) => $('#f-etiquetas').append(new Option(nombre, nombre, true, true)));
            refreshSelect2($('#f-etiquetas'));
        }

        // Autocompletado de Categoría/Descuento al elegir Cliente (FR-003). Lista de Precios
        // NO se autocompleta — el informe sólo confirma Categoría y Descuento General. Tipo de
        // Comprobante sí se autocompleta: el backend manda el tipo que corresponde por
        // condición de IVA —A para Responsable Inscripto— y no el default guardado, que
        // estaba vacío en la mayoría de los RI y dejaba el formulario en la B del HTML.
        function aplicarAutocompletadoCliente(cliente) {
            if (!cliente) { return; }
            if (cliente.categoria_id) { $('#f-categoria').val(cliente.categoria_id).trigger('change'); }
            if (cliente.descuento_general_pct !== null && cliente.descuento_general_pct !== undefined) {
                setModoDescuentoGeneral('porcentaje', false);
                $('#f-descuento-general').val(cliente.descuento_general_pct);
                recalcular();
            }
            if (cliente.tipo_comprobante_defecto) { $('#f-tipo-comprobante').val(cliente.tipo_comprobante_defecto).trigger('change'); }
        }

        $('#f-cliente').on('select2:select', function (e) {
            aplicarAutocompletadoCliente(e.params.data.cliente);
            domicilioClienteVenta = (e.params.data.cliente && e.params.data.cliente.domicilio) || '';
        });

        // ---- Spec 107 US6: planificación opcional desde la emisión ----
        // El modal de planificación (planificaciones.js, modo borrador) no graba nada: los datos
        // quedan acá y viajan en el bloque `planificacion` del alta de la venta, que los crea en la
        // misma transacción (FR-034/FR-036). Sin borrador, el payload es idéntico al de siempre (FR-037).
        let planificacionBorrador = null;
        const TIPO_PLANIF = { instalacion: 'Instalación', envio: 'Envío', otro: 'Otro' };

        function pintarResumenPlanificacion() {
            const $resumen = $('#planificacion-resumen');
            if (!$resumen.length) { return; }
            const d = planificacionBorrador;
            $('#btn-agendar-planificacion').toggleClass('d-none', !!d);
            $resumen.toggleClass('d-none', !d);
            if (!d) { return; }
            // Spec 120: rango, horario y trabajos (mismo formato que Planificacion::textoFecha/textoHorario).
            const aAr = (iso) => (iso ? iso.split('-').reverse().join('/') : '');
            const fecha = aAr(d.fecha) + (d.fecha_hasta && d.fecha_hasta !== d.fecha ? ' al ' + aAr(d.fecha_hasta) : '');
            const horario = !d.hora ? 'Todo el día' : (d.hora_hasta ? d.hora + ' a ' + d.hora_hasta : 'desde las ' + d.hora);
            const quien = d._tecnico || d._transportista || '';
            const trabajos = (d._trabajos || []).length ? ' · ' + d._trabajos.join(', ') : '';
            $('#planificacion-resumen-texto').html('<i class="fas fa-calendar-check me-1"></i>')
                .append(document.createTextNode(TIPO_PLANIF[d.tipo] + ' · ' + fecha + ' · ' + horario + (quien ? ' — ' + quien : '') + trabajos));
        }

        function abrirPlanificacion(errores) {
            if (!window.AppPlanificaciones || !window.AppPlanificaciones.abrirBorrador) { return; }
            window.AppPlanificaciones.abrirBorrador({
                datos: planificacionBorrador,
                direccionSugerida: domicilioClienteVenta,
                // Spec 122: los productos del detalle sugieren los trabajos a realizar.
                productoIds: items.filter((i) => i.producto_id).map((i) => i.producto_id),
                errores: errores || null,
                onConfirmar: (datos) => {
                    planificacionBorrador = datos;
                    pintarResumenPlanificacion();
                    toast('info', 'La planificación se va a agendar al guardar la venta.');
                },
            });
        }

        $('#btn-agendar-planificacion').on('click', () => abrirPlanificacion());
        $('#btn-editar-planificacion-venta').on('click', (e) => { e.preventDefault(); abrirPlanificacion(); });
        $('#btn-quitar-planificacion-venta').on('click', (e) => {
            e.preventDefault();
            planificacionBorrador = null;
            pintarResumenPlanificacion();
        });

        // Refresco de fila al editar el producto desde el desplegable ▾ del detalle
        // (spec 052): actualiza nombre siempre; precio sólo si no fue tipeado a mano
        // (coincide con el precio de catálogo que tenía la fila).
        document.addEventListener('producto:actualizado', function (e) {
            const producto = e.detail && e.detail.producto;
            if (!producto) { return; }
            let cambio = false;
            items.forEach(function (item) {
                if (String(item.producto_id) !== String(producto.id)) { return; }
                item.descripcion = producto.nombre;
                if (Number(item.precio_unitario) === Number(item._precioCatalogoOriginal)) {
                    item.precio_unitario = producto.precio_venta;
                }
                item._precioCatalogoOriginal = producto.precio_venta;
                cambio = true;
            });
            if (cambio) { renderItems(); }
        });

        // Al cambiar la Lista de Precios, recotiza los ítems ya cargados que tengan producto asociado.
        $('#f-lista-precio').on('change', function () {
            const listaPrecioId = $(this).val();
            const idsConProducto = items.filter((i) => i.producto_id).map((i) => i.producto_id);
            if (!idsConProducto.length) { return; }

            $.get(rutas.productosOpciones, { ids: idsConProducto, incluir_servicios: 1, lista_precio_id: listaPrecioId || null })
                .done((resp) => {
                    const precios = {};
                    (resp.data || []).forEach((p) => { precios[p.id] = p.precio; });
                    items.forEach((item) => {
                        if (item.producto_id && precios[item.producto_id] !== undefined) {
                            item.precio_unitario = precios[item.producto_id];
                            item._precioCatalogoOriginal = precios[item.producto_id];
                        }
                    });
                    renderItems();
                });
        });

        function renderItems() {
            const foco = capturarFoco('#items-body');
            const $body = $('#items-body').empty();
            // El Subtotal/Total de cada fila tienen que reflejar también el Descuento General,
            // no sólo el de línea — si no, dos productos sin bonificación por línea muestran el
            // mismo importe con o sin descuento general cargado, aunque el total de abajo sí
            // cambie (spec 098). Mismo factor que aplica el backend en CalculoComprobante.
            const factorGeneral = factorDescuentoGeneral();
            items.forEach((item, idx) => {
                const cant = Number(item.cantidad) || 0;
                const precio = Number(item.precio_unitario) || 0;
                const descPct = Number(item.descuento_pct) || 0;
                const ivaPct = { '5': 5, '10.5': 10.5, '21': 21, '27': 27 }[item.iva_pct] || 0;
                const bruto = cant * precio;
                const subtotal = (bruto - (bruto * descPct / 100)) * factorGeneral;
                const subtotalConIva = subtotal + (subtotal * ivaPct / 100);

                const $tr = $('<tr>');
                if (item.producto_id) {
                    $tr.append(
                        // title: la columna trunca con ellipsis (contagram-custom.css, #tabla-items)
                        // cuando el nombre es largo — el nombre completo queda accesible al pasar el
                        // mouse, en vez de perderse.
                        $('<td>').attr('title', '(' + item.producto_id + ') ' + item.descripcion).append(
                            $('<div class="dropdown d-inline-block me-1">').append(
                                $('<button type="button" class="btn btn-sm btn-link p-0 text-body" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">').html('<i class="fas fa-caret-down"></i>'),
                                $('<ul class="dropdown-menu">').append(
                                    $('<li>').append($('<a class="dropdown-item js-item-producto-ver" href="#">').text('Ver').on('click', function (e) { e.preventDefault(); if (window.ProductoModales) { window.ProductoModales.abrirVer(item.producto_id); } })),
                                    $('<li>').append($('<a class="dropdown-item js-item-producto-editar" href="#">').text('Editar').on('click', function (e) { e.preventDefault(); if (window.ProductoModales) { window.ProductoModales.abrirEditar(item.producto_id); } }))
                                )
                            ),
                            $('<span>').text('(' + item.producto_id + ') ' + item.descripcion)
                        )
                    );
                } else {
                    $tr.append($('<td>').attr('title', item.descripcion).text(item.descripcion));
                }
                $tr.append($('<td style="width:90px">').append($('<input type="text" inputmode="decimal" class="form-control form-control-sm">').attr('data-idx', idx).attr('data-field', 'cantidad').val(item.cantidad === undefined ? cant : item.cantidad).on('input', function () { items[idx].cantidad = normalizarDecimal($(this).val()); renderItems(); })));
                $tr.append($('<td style="width:110px">').append($('<input type="text" inputmode="decimal" class="form-control form-control-sm">').attr('data-idx', idx).attr('data-field', 'precio_unitario').val(item.precio_unitario === undefined ? precio : item.precio_unitario).on('input', function () { items[idx].precio_unitario = normalizarDecimal($(this).val()); renderItems(); })));
                $tr.append($('<td style="width:90px">').append($('<input type="text" inputmode="decimal" class="form-control form-control-sm">').attr('data-idx', idx).attr('data-field', 'descuento_pct').val(item.descuento_pct || '').on('input', function () { items[idx].descuento_pct = normalizarDecimal($(this).val()); renderItems(); })));
                $tr.append($('<td>').text(money(subtotal)));
                $tr.append($('<td style="width:90px">').append($('<select class="form-select form-select-sm">' + ['5', '10.5', '21', '27', 'exento', 'no_gravado'].map((v) => '<option value="' + v + '"' + (v === item.iva_pct ? ' selected' : '') + '>' + v + '</option>').join('') + '</select>').on('change', function () { items[idx].iva_pct = $(this).val(); renderItems(); })));
                $tr.append($('<td>').text(money(subtotalConIva)));
                $tr.append($('<td>').append($('<button type="button" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>').on('click', () => { items.splice(idx, 1); renderItems(); })));
                $body.append($tr);
            });
            recalcular();
            restaurarFoco('#items-body', foco);
        }

        const PERCEPCIONES = ['IVA (Percepción)', 'Ganancias', 'Sellos', 'IIBB Buenos Aires', 'IIBB CABA', 'IIBB Catamarca', 'IIBB Chaco', 'IIBB Chubut', 'IIBB Córdoba', 'IIBB Corrientes', 'IIBB Entre Ríos', 'IIBB Formosa', 'IIBB Jujuy', 'IIBB La Pampa', 'IIBB La Rioja', 'IIBB Mendoza', 'IIBB Misiones', 'IIBB Neuquén', 'IIBB Río Negro', 'IIBB Salta', 'IIBB San Juan', 'IIBB San Luis', 'IIBB Santa Cruz', 'IIBB Santa Fe', 'IIBB Santiago del Estero', 'IIBB Tierra del Fuego', 'IIBB Tucumán'];

        function renderConceptos() {
            const $body = $('#conceptos-body').empty();
            const etiquetas = { percepcion: 'Percepción', impuesto_interno: 'Impuesto Interno', interes: 'Interés' };
            conceptos.forEach((c, idx) => {
                const $row = $('<div class="input-group input-group-sm mb-2">');
                $row.append($('<span class="input-group-text">').text(etiquetas[c.tipo] || c.tipo));
                if (c.tipo === 'percepcion') {
                    const $select = $('<select class="form-select"><option value="">Seleccionar...</option></select>');
                    PERCEPCIONES.forEach((p) => { $select.append($('<option>').val(p).text(p)); });
                    $select.val(c.concepto || '').on('change', function () { conceptos[idx].concepto = $(this).val(); });
                    $row.append($select);
                } else {
                    $row.append($('<input type="text" class="form-control" placeholder="Concepto">').val(c.concepto || '').on('input', function () { conceptos[idx].concepto = $(this).val(); }));
                }
                $row.append($('<input type="text" inputmode="decimal" class="form-control" placeholder="Monto">').val(c.monto || '').on('input', function () { conceptos[idx].monto = normalizarDecimal($(this).val()); recalcular(); }));
                $row.append($('<button type="button" class="btn btn-outline-danger"><i class="fas fa-trash"></i></button>').on('click', () => { conceptos.splice(idx, 1); renderConceptos(); recalcular(); }));
                $body.append($row);
            });
        }

        $('.js-add-concepto').on('click', function (e) { e.preventDefault(); conceptos.push({ tipo: $(this).data('tipo'), concepto: '', monto: 0 }); renderConceptos(); });
        // renderItems() (no recalcular() directo): el Descuento General también cambia el
        // Subtotal/Total de CADA FILA (spec 098), no sólo el total de pie de página que arma
        // recalcular() — sin pasar por renderItems() las filas quedaban con el factor viejo
        // hasta que el usuario tocara cualquier campo de un ítem.
        $('#f-descuento-general').on('input', renderItems);

        // Toggle %/$ inline del Descuento General (spec 060). El backend recalcula siempre —
        // este preview client-side sólo replica el mismo criterio de conversión monto→% efectivo.
        function setModoDescuentoGeneral(modo, limpiarValor) {
            const $btn = $('#f-descuento-general-toggle');
            const $label = $('#f-descuento-general-label');
            const $input = $('#f-descuento-general');
            $btn.data('modo', modo);
            if (modo === 'monto') {
                $btn.text('$');
                $label.text('Descuento General ($)');
                $input.removeAttr('max').attr('step', '0.01');
            } else {
                $btn.text('%');
                $label.text('Descuento General (%)');
                $input.attr('max', '100').attr('step', '0.01');
            }
            if (limpiarValor) {
                $input.val('');
                renderItems();
            }
        }

        $('#f-descuento-general-toggle').on('click', function () {
            const modoActual = $(this).data('modo') || 'porcentaje';
            setModoDescuentoGeneral(modoActual === 'porcentaje' ? 'monto' : 'porcentaje', true);
        });

        // Descuento General % se aplica sobre la base imponible de cada linea (subtotal
        // post-descuento de linea) y por lo tanto tambien reduce el IVA proporcionalmente
        // -- igual que App\Services\Ingresos\CalculoComprobante (backend, fuente de verdad
        // real al guardar). Antes este preview calculaba el IVA completo sin descontar y
        // solo restaba el descuento del subtotal, mostrando un Total mas alto del que
        // terminaba quedando guardado.
        //
        // Compartida entre renderItems() (Subtotal/Total por fila) y recalcular() (totales de
        // pie): las dos tienen que partir del mismo factor o la fila y el total quedan
        // inconsistentes entre sí (spec 098).
        function factorDescuentoGeneral() {
            const modoDescuentoGeneral = $('#f-descuento-general-toggle').data('modo') || 'porcentaje';
            const valorDescuentoGeneral = Number($('#f-descuento-general').val()) || 0;

            let subtotalBruto = 0;
            items.forEach((item) => {
                const cant = Number(item.cantidad) || 0;
                const precio = Number(item.precio_unitario) || 0;
                const descPct = Number(item.descuento_pct) || 0;
                const bruto = cant * precio;
                subtotalBruto += bruto - (bruto * descPct / 100);
            });

            const descuentoGeneralPct = modoDescuentoGeneral === 'monto'
                ? (subtotalBruto > 0 ? Math.min(100, (valorDescuentoGeneral / subtotalBruto) * 100) : 0)
                : valorDescuentoGeneral;

            return 1 - (descuentoGeneralPct / 100);
        }

        function recalcular() {
            const factor = factorDescuentoGeneral();

            let subtotalSinDescuento = 0;
            let subtotalConDescuento = 0;
            let totalConIva = 0;
            items.forEach((item) => {
                const cant = Number(item.cantidad) || 0;
                const precio = Number(item.precio_unitario) || 0;
                const descPct = Number(item.descuento_pct) || 0;
                const ivaPct = { '5': 5, '10.5': 10.5, '21': 21, '27': 27 }[item.iva_pct] || 0;
                const bruto = cant * precio;
                const subtotal = bruto - (bruto * descPct / 100);
                const subtotalConIva = subtotal + (subtotal * ivaPct / 100);
                subtotalSinDescuento += subtotal;
                subtotalConDescuento += subtotal * factor;
                totalConIva += subtotalConIva * factor;
            });
            const descuento = subtotalSinDescuento - subtotalConDescuento;
            const totalConceptos = conceptos.reduce((acc, c) => acc + (Number(c.monto) || 0), 0);
            const total = totalConIva + totalConceptos;

            $('#tot-subtotal-sin-descuento').text(money(subtotalSinDescuento));
            $('#tot-descuento').text(money(descuento));
            $('#tot-subtotal-con-descuento').text(money(subtotalConDescuento));
            $('#tot-total').text(money(total));
        }

        renderItems();
        renderConceptos();

        // Modal crear/renombrar Categoría de ventas.
        let modoCategoria = 'crear';
        let idCategoriaEditar = null;

        function abrirModalCategoria(modo, id, nombreActual) {
            modoCategoria = modo;
            idCategoriaEditar = id || null;
            $('#nueva-categoria-nombre').val(nombreActual || '').removeClass('is-invalid');
            $('#nueva-categoria-error').text('');
            $('#modal-nueva-categoria-titulo').text(modo === 'renombrar' ? 'Renombrar Categoría de ventas' : 'Crear Categoría de ventas');
            $('#btn-crear-categoria').text(modo === 'renombrar' ? 'Guardar' : 'Crear');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-nueva-categoria')).show();
            setTimeout(() => $('#nueva-categoria-nombre').trigger('focus'), 300);
        }

        $('#btn-renombrar-categoria').on('click', function (e) {
            e.preventDefault();
            const id = $categoriaSel.val();
            if (!id || id === '__nuevo__') { return; }
            const c = categoriasVenta.find((x) => String(x.id) === String(id));
            abrirModalCategoria('renombrar', id, c ? c.nombre : '');
        });

        $('#btn-crear-categoria').on('click', function () {
            const nombre = $('#nueva-categoria-nombre').val().trim();
            $('#nueva-categoria-nombre').removeClass('is-invalid');
            $('#nueva-categoria-error').text('');
            if (!nombre) {
                $('#nueva-categoria-nombre').addClass('is-invalid');
                $('#nueva-categoria-error').text('Ingresá un nombre.');
                return;
            }

            const esRenombrar = modoCategoria === 'renombrar';
            const url = esRenombrar ? rutas.categoriaUpdateBase + '/' + idCategoriaEditar : rutas.categoriaVentaStore;
            const datos = esRenombrar ? { _method: 'PATCH', nombre } : { nombre };

            $.post(url, datos)
                .done((resp) => {
                    if (esRenombrar) {
                        const c = categoriasVenta.find((x) => String(x.id) === String(idCategoriaEditar));
                        if (c) { c.nombre = resp.categoria.nombre; }
                        categoriasVenta.sort((a, b) => a.nombre.localeCompare(b.nombre));
                        renderCategorias(idCategoriaEditar);
                    } else {
                        categoriasVenta.push({ id: resp.categoria.id, nombre: resp.categoria.nombre, es_sistema: false });
                        categoriasVenta.sort((a, b) => a.nombre.localeCompare(b.nombre));
                        renderCategorias(resp.categoria.id);
                    }
                    bootstrap.Modal.getInstance(document.getElementById('modal-nueva-categoria'))?.hide();
                    toast('success', resp.mensaje || 'Categoría guardada.');
                })
                .fail((xhr) => {
                    const msg = xhr.responseJSON?.mensaje || xhr.responseJSON?.errors?.nombre?.[0] || 'No se pudo guardar la categoría.';
                    $('#nueva-categoria-nombre').addClass('is-invalid');
                    $('#nueva-categoria-error').text(msg);
                });
        });

        // Eliminar Categoría de ventas (modal de confirmación).
        let idCategoriaAEliminar = null;
        $('#btn-eliminar-categoria').on('click', function (e) {
            e.preventDefault();
            const id = $categoriaSel.val();
            if (!id || id === '__nuevo__') { return; }
            const c = categoriasVenta.find((x) => String(x.id) === String(id));
            idCategoriaAEliminar = id;
            $('#categoria-eliminar-nombre').text(c ? c.nombre : '');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-categoria-eliminar')).show();
        });
        $('#btn-confirmar-eliminar-categoria').on('click', function () {
            if (!idCategoriaAEliminar) { return; }
            const id = idCategoriaAEliminar;
            $.post(rutas.categoriaDestroyBase + '/' + id, { _method: 'DELETE' })
                .done((resp) => {
                    categoriasVenta = categoriasVenta.filter((x) => String(x.id) !== String(id));
                    renderCategorias('');
                    toast('success', resp.mensaje || 'Categoría eliminada.');
                })
                .fail((xhr) => toast('error', xhr.responseJSON?.mensaje || 'No se pudo eliminar la categoría.'))
                .always(() => {
                    bootstrap.Modal.getInstance(document.getElementById('modal-categoria-eliminar'))?.hide();
                    idCategoriaAEliminar = null;
                });
        });

        // Modal crear/renombrar Vendedor.
        let modoVendedor = 'crear';
        let idVendedorEditar = null;

        function abrirModalVendedor(modo, id, nombreActual) {
            modoVendedor = modo;
            idVendedorEditar = id || null;
            $('#nuevo-vendedor-nombre').val(nombreActual || '').removeClass('is-invalid');
            $('#nuevo-vendedor-error').text('');
            $('#modal-nuevo-vendedor-titulo').text(modo === 'renombrar' ? 'Renombrar Vendedor' : 'Crear Vendedor');
            $('#btn-crear-vendedor').text(modo === 'renombrar' ? 'Guardar' : 'Crear');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-nuevo-vendedor')).show();
            setTimeout(() => $('#nuevo-vendedor-nombre').trigger('focus'), 300);
        }

        $('#btn-renombrar-vendedor').on('click', function (e) {
            e.preventDefault();
            const id = $vendedorSel.val();
            if (!id || id === '__nuevo__') { return; }
            const v = vendedores.find((x) => String(x.id) === String(id));
            abrirModalVendedor('renombrar', id, v ? v.nombre : '');
        });

        $('#btn-crear-vendedor').on('click', function () {
            const nombre = $('#nuevo-vendedor-nombre').val().trim();
            $('#nuevo-vendedor-nombre').removeClass('is-invalid');
            $('#nuevo-vendedor-error').text('');
            if (!nombre) {
                $('#nuevo-vendedor-nombre').addClass('is-invalid');
                $('#nuevo-vendedor-error').text('Ingresá un nombre.');
                return;
            }

            const esRenombrar = modoVendedor === 'renombrar';
            const url = esRenombrar ? rutas.vendedorUpdateBase + '/' + idVendedorEditar : rutas.vendedorStore;
            const datos = esRenombrar ? { _method: 'PATCH', nombre } : { nombre };

            $.post(url, datos)
                .done((resp) => {
                    if (esRenombrar) {
                        const v = vendedores.find((x) => String(x.id) === String(idVendedorEditar));
                        if (v) { v.nombre = resp.vendedor.nombre; }
                        vendedores.sort((a, b) => a.nombre.localeCompare(b.nombre));
                        renderVendedores(idVendedorEditar);
                    } else {
                        vendedores.push({ id: resp.vendedor.id, nombre: resp.vendedor.nombre });
                        vendedores.sort((a, b) => a.nombre.localeCompare(b.nombre));
                        renderVendedores(resp.vendedor.id);
                    }
                    bootstrap.Modal.getInstance(document.getElementById('modal-nuevo-vendedor'))?.hide();
                    toast('success', resp.mensaje || 'Vendedor guardado.');
                })
                .fail((xhr) => {
                    const msg = xhr.responseJSON?.mensaje || xhr.responseJSON?.errors?.nombre?.[0] || 'No se pudo guardar el vendedor.';
                    $('#nuevo-vendedor-nombre').addClass('is-invalid');
                    $('#nuevo-vendedor-error').text(msg);
                });
        });

        // Eliminar Vendedor (modal de confirmación).
        let idVendedorAEliminar = null;
        $('#btn-eliminar-vendedor').on('click', function (e) {
            e.preventDefault();
            const id = $vendedorSel.val();
            if (!id || id === '__nuevo__') { return; }
            const v = vendedores.find((x) => String(x.id) === String(id));
            idVendedorAEliminar = id;
            $('#vendedor-eliminar-nombre').text(v ? v.nombre : '');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-vendedor-eliminar')).show();
        });
        $('#btn-confirmar-eliminar-vendedor').on('click', function () {
            if (!idVendedorAEliminar) { return; }
            const id = idVendedorAEliminar;
            $.post(rutas.vendedorDestroyBase + '/' + id, { _method: 'DELETE' })
                .done((resp) => {
                    vendedores = vendedores.filter((x) => String(x.id) !== String(id));
                    renderVendedores('');
                    toast('success', resp.mensaje || 'Vendedor eliminado.');
                })
                .fail((xhr) => toast('error', xhr.responseJSON?.mensaje || 'No se pudo eliminar el vendedor.'))
                .always(() => {
                    bootstrap.Modal.getInstance(document.getElementById('modal-vendedor-eliminar'))?.hide();
                    idVendedorAEliminar = null;
                });
        });

        function payload() {
            return {
                submit_token: cfg.submitToken,
                presupuesto_id: data.presupuestoId || null,
                cliente_id: $('#f-cliente').val(),
                categoria_id: $('#f-categoria').val() || null,
                lista_precio_id: $('#f-lista-precio').val() || null,
                vendedor_id: $('#f-vendedor').val() || null,
                deposito_id: $('#f-deposito').val(),
                fecha_emision: AppFecha.get($('#f-fecha-emision')),
                servicio_desde: AppFecha.get($('#f-servicio-desde')),
                servicio_hasta: AppFecha.get($('#f-servicio-hasta')),
                tipo_comprobante: $('#f-tipo-comprobante').val(),
                fecha_vto_cobro: AppFecha.get($('#f-fecha-vto-cobro')),
                descuento_general_tipo: $('#f-descuento-general-toggle').data('modo') || 'porcentaje',
                descuento_general_pct: ($('#f-descuento-general-toggle').data('modo') || 'porcentaje') === 'porcentaje' ? ($('#f-descuento-general').val() || null) : null,
                descuento_general_monto: ($('#f-descuento-general-toggle').data('modo') || 'porcentaje') === 'monto' ? ($('#f-descuento-general').val() || null) : null,
                nota_cliente: $('#f-nota-cliente').val(),
                nota_interna: $('#f-nota-interna').val(),
                formas_pago: $('#f-formas-pago').val(),
                metodos_envio: $('#f-metodos-envio').val(),
                etiquetas: $('#f-etiquetas').val() || [],
                items: items,
                conceptos: conceptos.filter((c) => c.concepto),
                ...(planificacionBorrador ? { planificacion: soloCamposPlanificacion(planificacionBorrador) } : {}),
            };
        }

        /** Saca los campos internos del resumen (`_tecnico`, `_transportista`) y los vacíos. */
        function soloCamposPlanificacion(d) {
            const out = {};
            Object.keys(d).forEach((k) => {
                if (k.charAt(0) !== '_' && d[k] !== null && d[k] !== undefined && d[k] !== '') { out[k] = d[k]; }
            });
            return out;
        }

        /**
         * Espeja los campos `required` de StoreVentaRequest/UpdateVentaRequest, para avisar acá lo
         * que si no rebota del backend con un 422. Faltaban Emisión y Tipo de Comprobante: al
         * quedar vacíos el submit fallaba con el mensaje genérico y sin decir cuál era el campo.
         */
        function validar() {
            if (!$('#f-cliente').val()) { toast('error', 'Seleccioná un cliente.'); return false; }
            if (!$('#f-deposito').val()) { toast('error', 'Seleccioná un Depósito.'); return false; }
            // El movimiento de stock necesita un depósito y la venta necesita un responsable: los
            // dos son obligatorios aunque la columna sea nullable (lo es por los datos migrados).
            if (!$('#f-vendedor').val()) { toast('error', 'Seleccioná un Vendedor.'); return false; }
            if (!$('#f-tipo-comprobante').val()) { toast('error', 'Elegí el Tipo de Comprobante.'); return false; }
            if (!window.AppFecha.get($('#f-fecha-emision'))) { toast('error', 'Ingresá la Fecha de Emisión.'); return false; }
            if (!items.length) { toast('error', 'Agregá al menos un ítem.'); return false; }
            return true;
        }

        let enviando = false;
        function guardar(onDone) {
            if (enviando || !validar()) { return; }
            enviando = true;
            window.AppBtn.loading('#btn-guardar-venta, #btn-cobrar-venta, #btn-enviar-arca-venta', true);

            const url = rutas.update || rutas.store;
            const method = rutas.update ? 'PUT' : 'POST';

            $.ajax({ url, method, data: payload() })
                .done((resp) => { toast('success', resp.mensaje || 'Venta guardada.'); onDone(resp); })
                .fail((xhr) => {
                    window.AppErrores.toast(xhr, 'No se salvó la Venta, revise el formulario.');
                    enviando = false;
                    window.AppBtn.loading('#btn-guardar-venta, #btn-cobrar-venta, #btn-enviar-arca-venta', false);
                    // Spec 107 US6 (FR-036): si lo que no validó es la planificación, se reabre su
                    // modal con los errores junto a cada campo (sin el prefijo `planificacion.`).
                    const errores = (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) || {};
                    const dePlanificacion = {};
                    Object.keys(errores).forEach((k) => {
                        if (k.indexOf('planificacion.') === 0) { dePlanificacion[k.slice('planificacion.'.length)] = errores[k]; }
                    });
                    if (planificacionBorrador && Object.keys(dePlanificacion).length) { abrirPlanificacion(dePlanificacion); }
                });
        }

        $('#btn-guardar-venta').on('click', () => guardar((resp) => { window.location.href = resp.redirect || rutas.index; }));

        // Botón "Enviar a ARCA" en la edición (pedido de la clienta 03/12/2026): guarda primero los
        // cambios del formulario y recién después pide el CAE, para que ARCA reciba la venta tal como
        // se ve en pantalla. Al cerrar el resultado se va al detalle de la venta.
        const $btnArca = $('#btn-enviar-arca-venta');
        if ($btnArca.length) {
            $btnArca.on('click', () => {
                if (!validar()) { return; }
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-confirmar-arca')).show();
            });
            $('#btn-confirmar-arca').on('click', function () {
                bootstrap.Modal.getInstance(document.getElementById('modal-confirmar-arca'))?.hide();
                guardar((resp) => {
                    const destino = resp.redirect || rutas.index;
                    $('#modal-resultado-arca').one('hidden.bs.modal', () => { window.location.href = destino; });
                    $.ajax({ url: $btnArca.data('url'), method: 'POST' })
                        .done((r) => mostrarResultadoArca(r))
                        .fail((xhr) => {
                            if (xhr.status === 422) {
                                // Precondición (ni llegó a ARCA): la venta ya quedó guardada.
                                toast('error', xhr.responseJSON?.mensaje || 'No se pudo enviar a ARCA.');
                                setTimeout(() => { window.location.href = destino; }, 1500);
                            } else {
                                mostrarResultadoArca(xhr.responseJSON || { ok: false, mensaje: 'No se pudo enviar a ARCA.' });
                            }
                        });
                });
            });
        }
        $('#btn-cobrar-venta').on('click', () => guardar((resp) => {
            window.location.href = (resp.redirect || rutas.index) + '?cobrar=1';
        }));
    }

    // ---------------------------------------------------------------------
    // Detalle (barra de ecuación + Cobranza)
    // ---------------------------------------------------------------------
    // ---------------------------------------------------------------------
    // Modal de Cobranza (compartido: ficha de Venta y menú de fila del listado)
    // ---------------------------------------------------------------------
    /**
     * Igual que `ModalPago` en compras.js: el modal se abre desde la ficha y desde el listado, así
     * que no puede depender de `window.VentaDetalleData`. Recibe el contexto de la venta y un
     * `onHecho` (la ficha recarga; el listado refresca la tabla sin cambiar de vista).
     *
     * La **edición** de una cobranza existente sigue viviendo en la ficha (`guardarEdicionCobranza`):
     * toca el DOM del detalle —la fila del cobro, el "A Cobrar" de la barra— que en el listado no
     * existe. Acá se comparte el alta, que es lo que se pedía desde la tabla.
     */
    const ModalCobranza = (function () {
        let ctx = null;
        let onHecho = null;
        let creditoAplicable = 0;
        let cuentaSeleccionadaEdicion = null;
        let listo = false;

        function el() { return document.getElementById('modal-cobranza'); }

        function prepararSaldoAFavor(editando) {
            const $bloque = $('#cobranza-credito').hide();

            creditoAplicable = 0;

            if (editando || !ctx.rutas.creditoDisponible) { return; }

            $.getJSON(ctx.rutas.creditoDisponible)
                .done((resp) => {
                    if (!resp || !(resp.aplicable > 0)) { return; }

                    creditoAplicable = resp.aplicable;
                    $('#cobranza-credito-total').text(money(resp.disponible_total));
                    $('#cobranza-credito-detalle').text(
                        (resp.origenes || []).map((o) => o.comprobante_label + ': ' + money(o.disponible)).join(' · ')
                    );
                    // El campo Cobrar NO se toca: es lo que entra en plata y tiene que seguir
                    // proponiendo el saldo pendiente. Antes se lo pisaba con `min(pendiente,
                    // aplicable)`, así que un cliente con saldo a favor hacía que el modal
                    // ofreciera cobrar el crédito disponible en vez de la deuda.
                    $bloque.show();
                })
                .fail(() => { /* sin crédito el modal queda igual que siempre */ });
        }

        function aplicarSaldoAFavor() {
            // Acá sí se acota: no se puede aplicar más crédito del disponible (el backend igual lo
            // valida). Con el campo en el pendiente, esto propone lo mismo que proponía antes.
            const montoCredito = Math.min(Number($('#cobranza-monto').val()) || 0, creditoAplicable) || creditoAplicable;

            $.post(ctx.rutas.creditoStore, {
                monto: montoCredito,
                fecha: AppFecha.get($('#cobranza-fecha')),
                nota: $('#cobranza-nota').val(),
            })
                .done((resp) => {
                    toast('success', resp.mensaje || 'Saldo a favor aplicado.');
                    bootstrap.Modal.getInstance(el())?.hide();
                    onHecho();
                })
                .fail((xhr) => toast('error', xhr.responseJSON?.errors?.monto?.[0] || xhr.responseJSON?.mensaje || 'No se pudo aplicar el saldo a favor.'));
        }

        /**
         * Carga el select de cuenta de vuelto (spec 110) con las mismas cuentas del medio de cobro
         * y preselecciona `seleccionada` — el default global de Configuración → Ventas, o la cuenta
         * que ya tenía el cobro si se está editando.
         *
         * Select2 con `dropdownParent` al modal: sin eso el desplegable queda detrás del backdrop.
         */
        function prepararCuentaVuelto(seleccionada) {
            const $sel = $('#cobranza-vuelto-cuenta');

            if ($sel.data('select2')) {
                $sel.select2('destroy');
            }
            $sel.empty().append('<option value="">Elegí una cuenta…</option>');

            (ctx.cuentas || []).forEach((cuenta) => {
                $sel.append($('<option>').val(cuenta.id).text(cuenta.nombre));
            });

            if (seleccionada) {
                $sel.val(String(seleccionada));
            }

            $sel.select2({
                width: '100%',
                dropdownParent: $(el()),
                placeholder: 'Elegí una cuenta…',
            }).trigger('change.select2');
        }

        /** Vuelto cargado en el modal (spec 110). 0 = sin vuelto. */
        function vueltoActual() {
            return Number($('#cobranza-vuelto').val()) || 0;
        }

        /**
         * Muestra el desglose recibido/vuelto/neto y la cuenta de vuelto sólo cuando hay vuelto.
         * El neto es lo que se imputa a la venta, así que conviene que el operador lo vea antes de
         * elegir el medio de cobro (ese clic guarda directo).
         */
        function refrescarVuelto() {
            const vuelto = vueltoActual();
            const recibido = Number($('#cobranza-monto').val()) || 0;

            $('#cobranza-vuelto-cuenta-wrap').toggle(vuelto > 0);
            $('#cobranza-neto-aviso').toggle(vuelto > 0);

            if (vuelto > 0) {
                $('#cobranza-neto-recibido').text(money(recibido));
                $('#cobranza-neto-vuelto').text(money(vuelto));
                $('#cobranza-neto-valor').text(money(Math.round((recibido - vuelto) * 100) / 100));
            }
        }

        /** Primer error de validación del backend, mirando también los campos del vuelto. */
        function primerError(xhr) {
            const errores = xhr.responseJSON?.errors || {};
            return errores.monto?.[0] || errores.vuelto?.[0] || errores.cuenta_vuelto_id?.[0]
                || xhr.responseJSON?.message || xhr.responseJSON?.mensaje;
        }

        function cobrar(cuentaId) {
            const vuelto = vueltoActual();
            const payload = {
                cuenta_tesoreria_id: cuentaId,
                monto: $('#cobranza-monto').val(),
                fecha: AppFecha.get($('#cobranza-fecha')),
                nota: $('#cobranza-nota').val(),
            };

            if (vuelto > 0) {
                payload.vuelto = vuelto;
                payload.cuenta_vuelto_id = $('#cobranza-vuelto-cuenta').val();
            }

            $.post(ctx.rutas.cobranzaStore, payload)
                .done((resp) => {
                    toast('success', resp.mensaje || 'Venta actualizada con éxito.');
                    bootstrap.Modal.getInstance(el())?.hide();
                    onHecho();
                })
                .fail((xhr) => toast('error', primerError(xhr) || 'No se pudo registrar la cobranza.'));
        }

        function abrir(contexto, alTerminar) {
            ctx = contexto;
            onHecho = alTerminar || function () { window.location.reload(); };

            if (!listo) {
                $('#btn-usar-saldo-favor').on('click', aplicarSaldoAFavor);
                // Spec 110: el desglose se recalcula con cualquiera de los dos importes.
                $('#cobranza-vuelto, #cobranza-monto').on('input', refrescarVuelto);
                listo = true;
            }

            const cobro = ctx.cobro || null;
            const editando = !!cobro;
            $('#cobranza-id').val(editando ? cobro.id : '');
            // Desde el listado el título tiene que decir de qué venta se trata: en la ficha el
            // contexto ya es obvio, en la tabla no.
            $('#cobranza-modal-titulo').text(editando ? 'Editar cobranza' : (ctx.titulo || 'Cobranza'));
            $('#cobranza-modal-footer-edicion').toggle(editando);
            $('#cobranza-total').text(money(ctx.total));
            $('#cobranza-a-cobrar').text(money(ctx.aCobrar));
            $('#cobranza-monto').val(editando ? cobro.monto : ctx.aCobrar);
            AppFecha.set($('#cobranza-fecha'), editando ? cobro.fecha : AppFecha.hoy());
            $('#cobranza-nota').val(editando ? (cobro.nota || '') : '');
            cuentaSeleccionadaEdicion = editando ? cobro.cuentaId : null;

            // Spec 110: en edición el monto que se muestra es lo RECIBIDO (monto + vuelto), no el
            // neto guardado, para que el operador vea y corrija lo que realmente pasó por la caja.
            const vueltoCobro = editando ? (Number(cobro.vuelto) || 0) : 0;
            if (editando && vueltoCobro > 0) {
                $('#cobranza-monto').val(Math.round((Number(cobro.monto) + vueltoCobro) * 100) / 100);
            }
            $('#cobranza-vuelto').val(vueltoCobro > 0 ? vueltoCobro : '');
            prepararCuentaVuelto(editando ? cobro.cuentaVueltoId : ctx.cuentaVueltoDefault);
            refrescarVuelto();

            /**
             * Pinta un botón de medio de pago (spec 111). Elegido = `active` (más oscuro) + tilde.
             * El nombre se escribe con `.text()`, nunca interpolado en HTML: viene de la base.
             */
            const pintarCuenta = ($btn, elegida) => {
                $btn.toggleClass('active', !!elegida).empty();

                if (elegida) {
                    $btn.append($('<i class="fas fa-check me-1">'));
                }

                $btn.append(document.createTextNode($btn.data('nombre')));
            };

            const $cuentas = $('#cobranza-cuentas').empty();
            (ctx.cuentas || []).forEach((cuenta) => {
                const $col = $('<div class="col-6">');
                const activa = editando && Number(cuenta.id) === Number(cuentaSeleccionadaEdicion);
                // Spec 111: botones RELLENOS (`btn-primary`), no outline. Como todos quedan del
                // mismo color, el elegido se marca con `active` —que Bootstrap dibuja más
                // oscuro— **y** con un tilde: así la distinción no depende sólo de notar la
                // diferencia de tono.
                const $btn = $('<button type="button" class="btn btn-primary w-100">')
                    .on('click', function () {
                        if (editando) {
                            cuentaSeleccionadaEdicion = cuenta.id;
                            $cuentas.find('button').each(function () { pintarCuenta($(this), false); });
                            pintarCuenta($(this), true);
                        } else {
                            cobrar(cuenta.id);
                        }
                    });

                $btn.data('nombre', cuenta.nombre);
                pintarCuenta($btn, activa);
                $col.append($btn);
                $cuentas.append($col);
            });
            prepararSaldoAFavor(editando);
            bootstrap.Modal.getOrCreateInstance(el()).show();
        }

        /** Rutas de cobranza/crédito de una venta: el patrón es fijo, no hace falta pedirlas al server. */
        function rutasDe(ventaId) {
            const base = (rutas.show || '/ventas') + '/' + ventaId;
            return {
                cobranzaStore: base + '/cobranzas',
                creditoDisponible: base + '/credito-disponible',
                creditoStore: base + '/aplicaciones-credito',
            };
        }

        return { abrir, rutasDe, cuentaSeleccionada: () => cuentaSeleccionadaEdicion };
    })();

    // ---------------------------------------------------------------------
    // Detalle (barra de ecuación + Cobranza)
    // ---------------------------------------------------------------------
    function inicializarDetalle() {
        const data = window.VentaDetalleData;
        if (!data) { return; }

        // Tras un envío exitoso a ARCA se recarga el detalle: el botón queda deshabilitado y
        // aparecen el CAE y los datos fiscales ya declarados.
        inicializarArca((resp) => { if (resp && resp.ok) { window.location.reload(); } });

        function recargarSinAutoAbrirCobranza() {
            const url = new URL(window.location.href);
            url.searchParams.delete('cobrar');
            window.location.href = url.toString();
        }

        function abrirCobranza(cobro) {
            ModalCobranza.abrir({
                total: data.total,
                aCobrar: data.aCobrar,
                cuentas: data.cuentas,
                cuentaVueltoDefault: data.cuentaVueltoDefault,
                cobro: cobro || null,
                rutas: rutas,
            }, recargarSinAutoAbrirCobranza);
        }

        /** Payload de edición, con los campos de vuelto si corresponde (spec 110). */
        function payloadEdicion(cuentaId) {
            const vuelto = Number($('#cobranza-vuelto').val()) || 0;
            const payload = {
                cuenta_tesoreria_id: cuentaId,
                monto: $('#cobranza-monto').val(),
                fecha: AppFecha.get($('#cobranza-fecha')),
                nota: $('#cobranza-nota').val(),
            };

            if (vuelto > 0) {
                payload.vuelto = vuelto;
                payload.cuenta_vuelto_id = $('#cobranza-vuelto-cuenta').val();
            }

            return payload;
        }

        function guardarEdicionCobranza() {
            const id = $('#cobranza-id').val();
            if (!id) { return; }
            const cuentaId = ModalCobranza.cuentaSeleccionada();
            if (!cuentaId) { toast('error', 'Seleccioná un medio de cobro.'); return; }

            $.ajax({
                url: rutas.cobranzaUpdateBase + '/' + id,
                method: 'PUT',
                data: payloadEdicion(cuentaId),
            })
                .done((resp) => {
                    toast('success', resp.mensaje || 'Cobranza actualizada.');
                    bootstrap.Modal.getInstance(document.getElementById('modal-cobranza'))?.hide();

                    // Spec 110: si hay vuelto (antes o después de la edición) la fila cambia de
                    // estructura —suma la línea "Recibido … · vuelto …"—, así que refrescar sólo
                    // las celdas dejaría el detalle desactualizado. Se recarga.
                    if (resp.cobro.vuelto || $('tr[data-cobro-id="' + id + '"]').data('cobro-vuelto')) {
                        window.location.reload();

                        return;
                    }

                    const fechaIso = String(resp.cobro.fecha).slice(0, 10);
                    const $fila = $('tr[data-cobro-id="' + id + '"]');
                    $fila.attr('data-cobro-monto', resp.cobro.monto);
                    $fila.attr('data-cobro-fecha', fechaIso);
                    $fila.attr('data-cobro-cuenta-id', resp.cobro.cuenta_tesoreria?.id ?? '');
                    $fila.attr('data-cobro-nota', resp.cobro.nota ?? '');
                    $fila.find('td').eq(2).text(new Date(fechaIso + 'T00:00:00Z').toLocaleDateString('es-AR', { timeZone: 'UTC' }));
                    $fila.find('td').eq(3).text(resp.cobro.cuenta_tesoreria?.nombre ?? '');
                    $fila.find('td').eq(4).text(resp.cobro.nota ?? '');
                    $fila.find('td').eq(5).text(money(resp.cobro.monto));

                    data.aCobrar = resp.a_cobrar;
                    $('#detalle-a-cobrar').text(money(resp.a_cobrar));
                    $('#detalle-cobrado').text(money(resp.cobrado));
                })
                .fail((xhr) => {
                    toast('error', xhr.responseJSON?.errors?.monto?.[0] || xhr.responseJSON?.mensaje || 'No se pudo actualizar la cobranza.');
                });
        }

        $('#btn-guardar-cobranza').on('click', guardarEdicionCobranza);

        $(document).on('click', '.js-anular-aplicacion-credito', function (e) {
            e.preventDefault();
            const id = $(this).data('id');
            if (!confirm('¿Anular esta aplicación de saldo a favor? El crédito vuelve a quedar disponible.')) { return; }
            $.ajax({ url: rutas.creditoDestroyBase + '/' + id, method: 'DELETE' })
                .done((resp) => { toast('success', resp.mensaje); window.location.reload(); })
                .fail((xhr) => toast('error', xhr.responseJSON?.mensaje || 'No se pudo anular.'));
        });

        $('#btn-agregar-cobranza, .js-agregar-cobranza').on('click', function (e) {
            e.preventDefault();
            abrirCobranza();
        });

        $(document).on('click', '.js-editar-cobro', function (e) {
            e.preventDefault();
            const $fila = $(this).closest('tr[data-cobro-id]');
            abrirCobranza({
                id: $fila.data('cobro-id'),
                monto: $fila.data('cobro-monto'),
                fecha: $fila.data('cobro-fecha'),
                cuentaId: $fila.data('cobro-cuenta-id'),
                nota: $fila.data('cobro-nota'),
                vuelto: $fila.data('cobro-vuelto'),
                cuentaVueltoId: $fila.data('cobro-cuenta-vuelto-id'),
            });
        });

        $(document).on('click', '.js-eliminar-cobro', function (e) {
            e.preventDefault();
            const id = $(this).data('id');
            if (!confirm('¿Anular esta cobranza?')) { return; }
            $.ajax({ url: rutas.cobranzaDestroyBase + '/' + id, method: 'DELETE' })
                .done((resp) => { toast('success', resp.mensaje); window.location.reload(); })
                .fail((xhr) => toast('error', xhr.responseJSON?.mensaje || 'No se pudo anular.'));
        });

        $('.js-ver-remito').on('click', function (e) {
            e.preventDefault();
            const url = $(this).data('url');
            if (window.AppPdf) { window.AppPdf.abrir(url, 'Remito'); } else { window.open(url, '_blank'); }
        });

        $('.js-imprimir').on('click', function (e) {
            e.preventDefault();
            if (window.AppPdf) { window.AppPdf.abrir(rutas.pdf, 'Detalle de Venta'); } else { window.open(rutas.pdf, '_blank'); }
        });
        $('.js-imprimir-ticket').on('click', function (e) {
            e.preventDefault();
            if (window.AppPdf) { window.AppPdf.abrir(rutas.ticket, 'Ticket'); } else { window.open(rutas.ticket, '_blank'); }
        });

        $(document).on('click', '.js-ver-detalle-nota', function (e) {
            e.preventDefault();
            const url = $(this).data('url');
            if (window.AppPdf) { window.AppPdf.abrir(url, 'Nota de Crédito/Débito'); } else { window.open(url, '_blank'); }
        });

        $(document).on('click', '.js-ver-recibo-cobranza', function (e) {
            e.preventDefault();
            const url = $(this).data('url');
            fetch(url, { method: 'HEAD' })
                .then((r) => {
                    if (!r.ok) { throw new Error(); }
                    if (window.AppPdf) { window.AppPdf.abrir(url, 'Recibo'); } else { window.open(url, '_blank'); }
                })
                .catch(() => toast('error', 'No se pudo abrir el Recibo — la cobranza pudo haber sido eliminada.'));
        });

        if (data.autoAbrirCobranza) {
            abrirCobranza();
        }

        inicializarNcNd(data);
    }

    // ---------------------------------------------------------------------
    // Modal NC/ND paso 1 (spec 059): sólo Tipo/Documento que Ajusta/Stock/Mes —
    // "Siguiente" navega a la página completa (ventas.notas.create/edit).
    // ---------------------------------------------------------------------
    function inicializarNcNd(data) {
        const $modal = $('#modal-ncnd');
        if (!$modal.length) { return; }

        let mesImputacionTocado = false;
        let notaEnEdicion = null;
        let notaAEliminarId = null;

        // La página completa (notas-credito-debito.js) precarga TODOS los ítems
        // pendientes del comprobante cuando Stock=Sí — el modal ya no necesita
        // elegir productos/depósito, sólo saber si el comprobante tiene productos
        // (para deshabilitar "Sí" si no los tiene).
        function chequearSinProductos() {
            $.getJSON(window.VentasConfig.rutas.notasItemsDisponibles)
                .done((resp) => {
                    const sinProductos = (resp.data || []).length === 0;
                    $('#ncnd-afecta-si').prop('disabled', sinProductos);
                    $('#ncnd-sin-productos').toggleClass('d-none', !sinProductos);
                })
                .fail(() => {});
        }

        $('#btn-agregar-nota').on('click', function () {
            notaEnEdicion = null;
            $('#ncnd-titulo').text('Crear NC/ND');
            $('#ncnd-tipo').val('credito').prop('disabled', false);
            const $doc = $('#ncnd-documento').empty();
            $doc.append(new Option(data.nroComprobante || 'Sin comprobante', data.ventaId, true, true));
            const hoy = new Date();
            $('#ncnd-mes-imputacion').val(hoy.toISOString().slice(0, 7));
            mesImputacionTocado = false;
            $('input[name="ncnd-afecta-stock"][value="0"]').prop('checked', true).prop('disabled', false);
            $('#ncnd-afecta-si').prop('disabled', false);

            chequearSinProductos();

            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-ncnd')).show();
        });

        // ---------------------------------------------------------------------
        // Editar NC/ND (spec 057) — Tipo Y Stock quedan deshabilitados (spec 059, FR-008)
        // ---------------------------------------------------------------------
        function abrirEdicionNota(id) {
            const nota = (data.notas || []).find((n) => String(n.id) === String(id));
            if (!nota) { return; }
            notaEnEdicion = nota;

            $('#ncnd-titulo').text('Editar NC/ND');
            $('#ncnd-tipo').val(nota.tipo).prop('disabled', true);
            const $doc = $('#ncnd-documento').empty();
            $doc.append(new Option(data.nroComprobante || 'Sin comprobante', data.ventaId, true, true));
            $('input[name="ncnd-afecta-stock"][value="' + (nota.afecta_stock ? '1' : '0') + '"]').prop('checked', true);
            $('#ncnd-afecta-si, #ncnd-afecta-no').prop('disabled', true);
            $('#ncnd-mes-imputacion').val(nota.mes_imputacion);
            mesImputacionTocado = true;

            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-ncnd')).show();
        }

        $(document).on('click', '.js-editar-nota', function (e) {
            e.preventDefault();
            abrirEdicionNota($(this).data('id'));
        });

        $(document).on('click', '.js-eliminar-nota', function (e) {
            e.preventDefault();
            notaAEliminarId = $(this).data('id');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-eliminar-nota')).show();
        });

        $('#btn-confirmar-eliminar-nota').on('click', function () {
            if (!notaAEliminarId) { return; }
            $.ajax({ url: window.VentasConfig.rutas.notasDestroyBase + '/' + notaAEliminarId, method: 'DELETE' })
                .done((resp) => {
                    toast('success', resp.mensaje || 'Nota eliminada.');
                    bootstrap.Modal.getInstance(document.getElementById('modal-eliminar-nota'))?.hide();
                    window.location.reload();
                })
                .fail((xhr) => toast('error', xhr.responseJSON?.mensaje || 'No se pudo eliminar la nota.'));
        });

        // ---------------------------------------------------------------------
        // Envío manual a ARCA de una NC/ND (spec 097) — mismo patrón que
        // inicializarArca() de Venta (spec 040), pero con modales propios: la
        // confirmación es modal-confirmar-arca-nota y el resultado real de ARCA
        // (aprobado/rechazado) va en modal-resultado-arca-nota, persistente hasta
        // que el usuario lo cierra. Un rechazo de precondición (422) va por toast.
        // ---------------------------------------------------------------------
        let $btnArcaNotaPendiente = null;
        $(document).on('click', '.js-enviar-arca-nota', function (e) {
            e.preventDefault();
            $btnArcaNotaPendiente = $(this);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-confirmar-arca-nota')).show();
        });

        $('#btn-confirmar-arca-nota').on('click', function () {
            const $btn = $btnArcaNotaPendiente;
            if (!$btn) { return; }
            bootstrap.Modal.getInstance(document.getElementById('modal-confirmar-arca-nota'))?.hide();

            $btn.addClass('disabled');
            $.ajax({ url: $btn.data('url'), method: 'POST' })
                .done((resp) => mostrarResultadoArcaNota(resp))
                .fail((xhr) => {
                    if (xhr.status === 422) {
                        toast('error', xhr.responseJSON?.motivo || 'No se pudo enviar a ARCA.');
                    } else {
                        mostrarResultadoArcaNota(xhr.responseJSON || { ok: false, motivo: 'No se pudo enviar a ARCA.' });
                    }
                })
                .always(() => {
                    $btn.removeClass('disabled');
                    $btnArcaNotaPendiente = null;
                });
        });

        function mostrarResultadoArcaNota(resp) {
            const $body = $('#modal-resultado-arca-nota-body');
            if (resp.ok) {
                $body.html(
                    '<p class="text-success fw-bold mb-2"><i class="fas fa-check-circle me-1"></i> CAE obtenido correctamente.</p>' +
                    '<div><strong>CAE:</strong> ' + (resp.cae || '-') + '</div>' +
                    '<div><strong>Vencimiento:</strong> ' + (resp.cae_vencimiento || '-') + '</div>'
                );
            } else {
                $body.html(
                    '<p class="text-danger fw-bold mb-2"><i class="fas fa-times-circle me-1"></i> ARCA rechazó el envío.</p>' +
                    '<div>' + (resp.motivo || 'Motivo no informado.') + '</div>'
                );
            }
            const $modal = $('#modal-resultado-arca-nota');
            // Al cerrar, refresca la fila sin recargar la página completa (FR-006) — la NC/ND no
            // tiene un DataTable AJAX propio (vive embebida en el Detalle), así que el refresh más
            // simple y consistente con el resto de la pantalla (editar/eliminar nota) es recargar.
            $modal.one('hidden.bs.modal', () => window.location.reload());
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-resultado-arca-nota')).show();
        }

        // ---------------------------------------------------------------------
        // Siguiente (spec 059): ya no muestra un 2do paso — navega a la página
        // completa (ventas.notas.create/edit) pasando el paso 1 por query string.
        // ---------------------------------------------------------------------
        $('#btn-ncnd-siguiente').on('click', function () {
            const afectaStock = $('input[name="ncnd-afecta-stock"]:checked').val() === '1';
            const qs = new URLSearchParams({
                tipo: $('#ncnd-tipo').val() || 'credito',
                afecta_stock: afectaStock ? '1' : '0',
                mes_imputacion: $('#ncnd-mes-imputacion').val() || '',
            });

            const url = notaEnEdicion
                ? window.VentasConfig.rutas.notasEditPaginaBase + '/' + notaEnEdicion.id + '/editar'
                : window.VentasConfig.rutas.notasCreatePagina;

            window.location.href = url + '?' + qs.toString();
        });
    }
})();
