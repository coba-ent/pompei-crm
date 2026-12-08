/**
 * Spec 118 — pantalla Ingresos → Seguimientos: tabla server-side con KPIs y acciones (pestaña
 * Seguimientos), productos con recambio y su lista de clientes (pestaña Recambio, Admin) y la
 * configuración del módulo (pestaña Configuración, Admin). Todo por AJAX, sin recargar
 * (CLAUDE.md reglas 1–3); fechas con `data-fecha-ar` + `AppFecha` (regla 6); Select2 con `ajax` y
 * `dropdownParent` para clientes y productos (regla 5).
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    const cfg = window.SeguimientosConfig;
    if (!$ || !cfg) {
        return;
    }
    const rutas = cfg.rutas;

    // POST/PUT/DELETE del CRM exigen el token CSRF (sin esto, 419).
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

    if (window.toastr) {
        window.toastr.options = {
            closeButton: true, progressBar: true, positionClass: 'toast-top-right',
            preventDuplicates: true, newestOnTop: true, timeOut: 4000, extendedTimeOut: 1500,
        };
    }

    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) {
            window.toastr[tipo](mensaje);
        }
    }

    function falla(xhr, porDefecto) {
        if (xhr.responseJSON && xhr.responseJSON.mensaje && xhr.status !== 422) {
            toast('error', xhr.responseJSON.mensaje);
        } else if (window.AppErrores) {
            window.AppErrores.toast(xhr, porDefecto);
        } else {
            toast('error', porDefecto);
        }
    }

    function esc(texto) {
        return $('<div>').text(texto == null ? '' : String(texto)).html();
    }

    function modal(id) {
        return window.bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
    }

    function hoyMas(dias) {
        const hoy = window.AppFecha ? window.AppFecha.hoy() : new Date().toISOString().slice(0, 10);
        const d = new Date(hoy + 'T12:00:00');
        d.setDate(d.getDate() + dias);
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    function getFecha($el) {
        return window.AppFecha ? window.AppFecha.get($el) : $el.val();
    }

    function setFecha($el, iso) {
        if (window.AppFecha) {
            window.AppFecha.set($el, iso);
        } else {
            $el.val(iso);
        }
    }

    const LANG = {
        search: 'Buscar:', lengthMenu: 'Mostrar _MENU_ registros',
        info: 'Mostrando _START_ a _END_ de _TOTAL_', infoEmpty: 'Sin registros',
        infoFiltered: '(filtrado de _MAX_ en total)', zeroRecords: 'No hay seguimientos',
        paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' },
        processing: 'Cargando...',
    };

    function select2Ajax($el, url, $parent, placeholder, texto) {
        if (!$.fn.select2) {
            return;
        }
        $el.select2({
            width: '100%',
            allowClear: true,
            placeholder: placeholder,
            dropdownParent: $parent,
            minimumInputLength: 1,
            ajax: {
                url: url,
                delay: 250,
                data: function (params) { return { q: params.term || '' }; },
                processResults: function (data) {
                    return { results: (data.data || []).map(function (x) { return { id: x.id, text: texto(x) }; }) };
                },
            },
        });
    }

    // ================================================================ pestaña Seguimientos

    let tabla = null;
    let fila = null; // fila sobre la que se abrió un modal

    function filtros() {
        const f = {};
        ['estado', 'tipo', 'origen'].forEach(function (campo) {
            const v = $('#seg-f-' + campo).val();
            if (v) {
                f[campo] = [v];
            }
        });
        const cliente = $('#seg-f-cliente').val();
        if (cliente) {
            f.cliente_id = cliente;
        }
        const desde = getFecha($('#seg-f-desde'));
        const hasta = getFecha($('#seg-f-hasta'));
        if (desde) { f.desde = desde; }
        if (hasta) { f.hasta = hasta; }
        return f;
    }

    function cargarKpis() {
        const f = filtros();
        delete f.estado;
        $.get(rutas.kpis, f).done(function (k) {
            Object.keys(k).forEach(function (clave) {
                $('[data-kpi="' + clave + '"]').text(k[clave]);
            });
        });
    }

    function acciones(s) {
        const items = [];
        if (s.referencia_url) {
            items.push('<li><a class="dropdown-item" href="' + esc(s.referencia_url) + '">Ver presupuesto</a></li>');
        }
        if (cfg.puedeGestionar) {
            if (s.puede_cancelar) {
                items.push('<li><a class="dropdown-item js-seg-reprogramar" href="#">Cambiar fecha</a></li>');
                items.push('<li><a class="dropdown-item js-seg-ahora" href="#">Enviar ahora</a></li>');
                items.push('<li><a class="dropdown-item text-danger js-seg-cancelar" href="#">Cancelar</a></li>');
            }
            if (s.puede_reintentar) {
                items.push('<li><a class="dropdown-item js-seg-reintentar" href="#">Reintentar</a></li>');
            }
            items.push('<li><hr class="dropdown-divider"></li>');
            items.push('<li><a class="dropdown-item js-seg-no-enviar" href="#" data-valor="' + (s.cliente_no_enviar ? 0 : 1) + '">' +
                (s.cliente_no_enviar ? 'Volver a enviarle seguimientos al cliente' : 'No enviar más seguimientos a este cliente') + '</a></li>');
        }
        if (!items.length) {
            return '';
        }
        return '<div class="dropdown"><button class="btn btn-sm btn-light py-0 px-2" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport">' +
            '<i class="fas fa-ellipsis-v"></i></button><ul class="dropdown-menu">' + items.join('') + '</ul></div>';
    }

    function initTabla() {
        const $t = $('#tabla-seguimientos');
        if (!$t.length) {
            return;
        }

        tabla = $t.DataTable({
            processing: true,
            serverSide: true,
            language: LANG,
            ajax: {
                url: rutas.data,
                type: 'POST',
                data: function (d) { return $.extend(d, filtros()); },
            },
            columns: [
                { data: 'id', name: 'acciones', orderable: false, searchable: false, className: 'no-colvis', render: function (v, t, r) { return acciones(r.fila); } },
                { data: 'id', name: 'id', searchable: false },
                { data: 'tipo', name: 'tipo', searchable: false, render: function (v, t, r) { return esc(r.fila.tipo_etiqueta); } },
                {
                    data: 'cliente_id', name: 'cliente', orderable: false, render: function (v, t, r) {
                        return esc(r.fila.cliente || '—') + (r.fila.cliente_no_enviar ? ' <span class="badge bg-danger-light text-danger" title="No enviar seguimientos">no enviar</span>' : '');
                    },
                },
                {
                    data: 'presupuesto_id', name: 'presupuesto_id', orderable: false, searchable: false, render: function (v, t, r) {
                        return r.fila.referencia_url ? '<a href="' + esc(r.fila.referencia_url) + '">' + esc(r.fila.referencia) + '</a>' : esc(r.fila.referencia);
                    },
                },
                { data: 'telefono', name: 'telefono', orderable: false, searchable: false, render: function (v) { return esc(v || 'del cliente'); } },
                {
                    data: 'programado_para', name: 'programado_para', searchable: false, render: function (v, t, r) {
                        return esc(r.fila.programado_para) + (r.fila.sale_el ? '<div class="small text-muted">sale el ' + esc(r.fila.sale_el) + '</div>' : '') +
                            (r.fila.enviado_en ? '<div class="small text-muted">enviado ' + esc(r.fila.enviado_en) + '</div>' : '');
                    },
                },
                { data: 'origen', name: 'origen', searchable: false, render: function (v, t, r) { return esc(r.fila.origen_etiqueta); } },
                {
                    data: 'estado', name: 'estado', searchable: false, render: function (v, t, r) {
                        return '<span class="badge bg-' + esc(r.fila.estado_badge) + '">' + esc(r.fila.estado_etiqueta) + '</span>' +
                            (r.fila.reintento_de_id ? '<div class="small text-muted">reintento de #' + esc(r.fila.reintento_de_id) + '</div>' : '');
                    },
                },
                {
                    data: 'motivo', name: 'motivo', orderable: false, searchable: false, render: function (v, t, r) {
                        const s = r.fila;
                        const partes = [];
                        if (s.respuesta) { partes.push('<div class="small"><i class="far fa-comment text-success me-1"></i>' + esc(s.respuesta) + '</div>'); }
                        if (s.motivo) { partes.push('<div class="small text-muted">' + esc(s.motivo) + '</div>'); }
                        if (s.error_meta) { partes.push('<div class="small text-danger">' + esc(s.error_meta) + '</div>'); }
                        if (s.motivo_detalle && !s.error_meta) { partes.push('<div class="small text-muted">' + esc(s.motivo_detalle) + '</div>'); }
                        return '<div style="white-space:normal; max-width:320px">' + partes.join('') + '</div>';
                    },
                },
                { data: 'creado_por_id', name: 'creado_por_id', orderable: false, searchable: false, render: function (v, t, r) { return esc(r.fila.creado_por); } },
            ],
            order: [[6, 'desc']],
            stateSave: true,
            colReorder: { fixedColumnsLeft: 1 },
            buttons: [{ extend: 'colvis', text: '<i class="fas fa-table-columns"></i>', className: 'btn btn-sm btn-outline-secondary', columns: ':not(.no-colvis)' }],
        });

        $t.one('init.dt', function () {
            tabla.buttons().container().appendTo('#dt-buttons-seguimientos');
        });
        $t.on('draw.dt', cargarKpis);

        $('#seg-f-estado, #seg-f-tipo, #seg-f-origen, #seg-f-cliente, #seg-f-desde, #seg-f-hasta').on('change', function () {
            tabla.ajax.reload();
        });
        $('#seg-f-limpiar').on('click', function () {
            $('#seg-f-estado, #seg-f-tipo, #seg-f-origen').val('');
            $('#seg-f-cliente').val(null).trigger('change.select2');
            setFecha($('#seg-f-desde'), '');
            setFecha($('#seg-f-hasta'), '');
            tabla.ajax.reload();
        });
        $(document).on('click', '.js-seg-kpi', function () {
            $('#seg-f-estado').val($(this).data('estado'));
            tabla.ajax.reload();
        });

        select2Ajax($('#seg-f-cliente'), rutas.clientesOpciones, $(document.body), 'Todos', function (c) { return c.nombre; });

        function filaDe(el) {
            return tabla.row($(el).closest('tr')).data().fila;
        }

        function recargar() {
            tabla.ajax.reload(null, false);
        }

        $(document).on('click', '.js-seg-cancelar', function (e) {
            e.preventDefault();
            const s = filaDe(this);
            $.post(rutas.base + '/' + s.id + '/cancelar').done(function (r) { toast('success', r.mensaje); recargar(); }).fail(function (x) { falla(x, 'No se pudo cancelar.'); });
        });

        $(document).on('click', '.js-seg-ahora', function (e) {
            e.preventDefault();
            const s = filaDe(this);
            const $a = $(this);
            if ($a.data('enviando')) { return; }
            $a.data('enviando', true);
            $.post(rutas.base + '/' + s.id + '/enviar-ahora')
                .done(function (r) { toast(r.ok ? 'success' : 'warning', r.mensaje); recargar(); })
                .fail(function (x) { falla(x, 'No se pudo enviar.'); recargar(); })
                .always(function () { $a.data('enviando', false); });
        });

        $(document).on('click', '.js-seg-no-enviar', function (e) {
            e.preventDefault();
            const s = filaDe(this);
            $.post(rutas.base + '/clientes/' + s.cliente_id + '/no-enviar', { valor: $(this).data('valor') })
                .done(function (r) { toast('success', r.mensaje); recargar(); })
                .fail(function (x) { falla(x, 'No se pudo actualizar el cliente.'); });
        });

        $(document).on('click', '.js-seg-reprogramar', function (e) {
            e.preventDefault();
            fila = { s: filaDe(this), accion: 'reprogramar' };
            const iso = (fila.s.programado_para_iso || '').split('T');
            $('#modal-seg-fecha-titulo').text('Cambiar fecha');
            $('#modal-seg-fecha-ayuda').text(fila.s.referencia + ' — ' + (fila.s.cliente || ''));
            $('#modal-seg-tel-cont').addClass('d-none');
            setFecha($('#modal-seg-dia'), iso[0] || hoyMas(1));
            $('#modal-seg-hora').val(iso[1] || '10:00');
            modal('modal-seg-fecha').show();
        });

        $(document).on('click', '.js-seg-reintentar', function (e) {
            e.preventDefault();
            fila = { s: filaDe(this), accion: 'reintentar' };
            // Tope de marketing de Meta: reintentar antes de 24 h extiende el bloqueo.
            const esperar = /24 h/.test(fila.s.motivo || '');
            $('#modal-seg-fecha-titulo').text('Reintentar');
            $('#modal-seg-fecha-ayuda').text(esperar
                ? 'Meta limitó los mensajes de marketing a este cliente: se propone reintentar mañana.'
                : 'Se crea un seguimiento nuevo; el fallido queda como registro.');
            $('#modal-seg-tel-cont').removeClass('d-none');
            $('#modal-seg-tel').val('');
            setFecha($('#modal-seg-dia'), hoyMas(esperar ? 1 : 0));
            const ahora = new Date();
            $('#modal-seg-hora').val(esperar ? '10:00' : String(ahora.getHours()).padStart(2, '0') + ':' + String(Math.min(59, ahora.getMinutes() + 2)).padStart(2, '0'));
            modal('modal-seg-fecha').show();
        });

        $('#modal-seg-fecha-ok').on('click', function () {
            if (!fila) { return; }
            const dia = getFecha($('#modal-seg-dia'));
            if (!dia) { toast('warning', 'Elegí la fecha.'); return; }
            const datos = { fecha_hora: dia + 'T' + ($('#modal-seg-hora').val() || '10:00') };
            if (fila.accion === 'reintentar' && $.trim($('#modal-seg-tel').val())) {
                datos.telefono = $.trim($('#modal-seg-tel').val());
            }
            const $btn = $(this).prop('disabled', true);
            $.post(rutas.base + '/' + fila.s.id + '/' + fila.accion, datos)
                .done(function (r) { toast('success', r.mensaje); modal('modal-seg-fecha').hide(); recargar(); })
                .fail(function (x) { falla(x, 'No se pudo guardar.'); })
                .always(function () { $btn.prop('disabled', false); });
        });
    }

    // ================================================================ pestaña Recambio

    let tablaRec = null;
    let productoActual = null;
    let productos = [];

    function cargarProductos() {
        $.get(rutas.recambioBase).done(function (r) {
            productos = r.productos || [];
            const $tb = $('#rec-productos').empty();
            if (!productos.length) {
                $tb.append('<tr><td colspan="8" class="text-muted small">Todavía no hay productos con recambio.</td></tr>');
                return;
            }
            productos.forEach(function (p) {
                $tb.append('<tr data-id="' + p.id + '">' +
                    '<td>' + esc(p.producto.nombre) + '<div class="small text-muted">' + esc(p.producto.codigo || '') + '</div></td>' +
                    '<td class="small">' + esc(p.nombre_mensaje || '(nombre del producto)') + '</td>' +
                    '<td>' + p.intervalo_meses + ' meses</td>' +
                    '<td>' + p.integrantes + (p.excluidos ? ' <span class="small text-muted">(' + p.excluidos + ' quitados)</span>' : '') + '</td>' +
                    '<td>' + p.programados + '</td>' +
                    '<td>' + (p.vencidos_pendientes ? '<span class="badge bg-warning text-dark">' + p.vencidos_pendientes + '</span>' : '0') + '</td>' +
                    '<td>' + (p.activo ? '<span class="badge bg-success">Con recambio</span>' : '<span class="badge bg-light text-muted border">Sin recambio</span>') + '</td>' +
                    '<td class="text-end text-nowrap"><button type="button" class="btn btn-sm btn-outline-primary js-rec-ver">Ver clientes</button> ' +
                    '<button type="button" class="btn btn-sm btn-light js-rec-editar" title="Editar"><i class="fas fa-pen"></i></button></td></tr>');
            });
            if (productoActual) {
                const p = productos.find(function (x) { return x.id === productoActual.id; });
                if (p) { verClientes(p); }
            }
        }).fail(function (x) { falla(x, 'No se pudieron cargar los productos con recambio.'); });
    }

    function verClientes(p) {
        productoActual = p;
        $('#rec-clientes-producto').text(p.producto.nombre);
        $('#rec-clientes-card').removeClass('d-none');
        $('#rec-aceptar-vencidos').toggleClass('d-none', !p.vencidos_pendientes);
        if (tablaRec) {
            tablaRec.ajax.url(rutas.recambioBase + '/' + p.id + '/clientes/data').load();
            return;
        }
        const $t = $('#tabla-recambio');
        tablaRec = $t.DataTable({
            processing: true,
            serverSide: true,
            language: $.extend({}, LANG, { zeroRecords: 'Sin clientes en esta vista' }),
            ajax: {
                url: rutas.recambioBase + '/' + p.id + '/clientes/data',
                type: 'POST',
                data: function (d) { return $.extend(d, { filtro: $('#rec-filtro').val() }); },
            },
            columns: [
                {
                    data: 'id', name: 'acciones', orderable: false, searchable: false, className: 'no-colvis', render: function (v, t, r) {
                        return r.excluido
                            ? '<button type="button" class="btn btn-sm btn-light py-0 js-rec-restaurar" title="Volver a la lista"><i class="fas fa-undo"></i></button>'
                            : '<button type="button" class="btn btn-sm btn-light py-0 text-danger js-rec-quitar" title="Quitar de la lista"><i class="fas fa-user-minus"></i></button>';
                    },
                },
                { data: 'cliente_nombre', name: 'cliente_nombre', orderable: false, render: function (v) { return esc(v); } },
                { data: 'origen', name: 'origen', searchable: false, render: function (v, t, r) { return esc(r.origen_etiqueta); } },
                {
                    data: 'ultima_compra_en', name: 'ultima_compra_en', searchable: false, render: function (v, t, r) {
                        return r.ultima_compra ? (r.ultima_venta_url ? '<a href="' + esc(r.ultima_venta_url) + '">' + esc(r.ultima_compra) + '</a>' : esc(r.ultima_compra)) : '—';
                    },
                },
                {
                    data: 'proxima_fecha', name: 'proxima_fecha', searchable: false, render: function (v, t, r) {
                        return r.proximo ? esc(r.proximo) : (r.vencido_pendiente ? '<span class="badge bg-warning text-dark">vencido</span>' : '—');
                    },
                },
                { data: 'telefono', name: 'telefono', orderable: false, searchable: false, render: function (v) { return esc(v || 'del cliente'); } },
            ],
            order: [[3, 'desc']],
            stateSave: true,
            colReorder: { fixedColumnsLeft: 1 },
            buttons: [{ extend: 'colvis', text: '<i class="fas fa-table-columns"></i>', className: 'btn btn-sm btn-outline-secondary', columns: ':not(.no-colvis)' }],
        });
        $t.one('init.dt', function () {
            tablaRec.buttons().container().appendTo('#dt-buttons-recambio');
        });
    }

    function initRecambio() {
        if (!$('#seg-tab-recambio').length) {
            return;
        }
        let cargado = false;
        $('#seg-tab-recambio-btn').on('shown.bs.tab', function () {
            if (!cargado) {
                cargado = true;
                cargarProductos();
            }
        });

        select2Ajax($('#rec-p-producto'), rutas.productosOpciones, $('#modal-rec-producto'), 'Buscá el producto', function (p) {
            return (p.codigo ? p.codigo + ' — ' : '') + p.nombre;
        });
        select2Ajax($('#rec-c-cliente'), rutas.clientesOpciones, $('#modal-rec-cliente'), 'Buscá el cliente', function (c) { return c.nombre; });

        $('#rec-nuevo').on('click', function () {
            $('#rec-p-id').val('');
            $('#modal-rec-producto-titulo').text('Marcar producto con recambio');
            $('#rec-p-producto-cont, #rec-p-anteriores-cont').removeClass('d-none');
            $('#rec-p-activo-cont').addClass('d-none');
            $('#rec-p-producto').val(null).trigger('change.select2');
            $('#rec-p-intervalo').val(12);
            $('#rec-p-nombre').val('');
            $('#rec-p-anteriores').prop('checked', false);
            modal('modal-rec-producto').show();
        });

        $(document).on('click', '.js-rec-editar', function () {
            const p = productos.find((x) => x.id === $(this).closest('tr').data('id'));
            $('#rec-p-id').val(p.id);
            $('#modal-rec-producto-titulo').text('Editar recambio — ' + p.producto.nombre);
            $('#rec-p-producto-cont, #rec-p-anteriores-cont').addClass('d-none');
            $('#rec-p-activo-cont').removeClass('d-none');
            $('#rec-p-intervalo').val(p.intervalo_meses);
            $('#rec-p-nombre').val(p.nombre_mensaje || '');
            $('#rec-p-activo').prop('checked', !!p.activo);
            modal('modal-rec-producto').show();
        });

        $('#rec-p-guardar').on('click', function () {
            const id = $('#rec-p-id').val();
            const datos = { intervalo_meses: $('#rec-p-intervalo').val(), nombre_mensaje: $.trim($('#rec-p-nombre').val()) };
            let peticion;
            if (id) {
                datos.activo = $('#rec-p-activo').is(':checked') ? 1 : 0;
                peticion = $.ajax({ url: rutas.recambioBase + '/' + id, method: 'PUT', data: datos });
            } else {
                datos.producto_id = $('#rec-p-producto').val();
                datos.incluir_anteriores = $('#rec-p-anteriores').is(':checked') ? 1 : 0;
                peticion = $.post(rutas.recambioBase, datos);
            }
            const $btn = $(this).prop('disabled', true);
            peticion
                .done(function (r) { toast('success', r.mensaje); modal('modal-rec-producto').hide(); cargarProductos(); })
                .fail(function (x) { falla(x, 'No se pudo guardar.'); })
                .always(function () { $btn.prop('disabled', false); });
        });

        $(document).on('click', '.js-rec-ver', function () {
            verClientes(productos.find((x) => x.id === $(this).closest('tr').data('id')));
        });

        $('#rec-filtro').on('change', function () {
            if (tablaRec) { tablaRec.ajax.reload(); }
        });

        let modoCliente = 'agregar';
        $('#rec-agregar').on('click', function () {
            modoCliente = 'agregar';
            $('#modal-rec-cliente-titulo').text('Agregar cliente');
            $('#rec-c-cliente-cont, #rec-c-tel-cont').removeClass('d-none');
            $('#rec-c-cliente').val(null).trigger('change.select2');
            $('#rec-c-tel').val('');
            setFecha($('#rec-c-fecha'), hoyMas(1));
            modal('modal-rec-cliente').show();
        });

        $('#rec-aceptar-vencidos').on('click', function () {
            modoCliente = 'vencidos';
            $('#modal-rec-cliente-titulo').text('Programar todos los vencidos');
            $('#rec-c-cliente-cont, #rec-c-tel-cont').addClass('d-none');
            setFecha($('#rec-c-fecha'), hoyMas(1));
            modal('modal-rec-cliente').show();
        });

        $('#rec-c-guardar').on('click', function () {
            if (!productoActual) { return; }
            const fecha = getFecha($('#rec-c-fecha'));
            const url = rutas.recambioBase + '/' + productoActual.id + (modoCliente === 'agregar' ? '/clientes' : '/vencidos/aceptar');
            const datos = modoCliente === 'agregar'
                ? { cliente_id: $('#rec-c-cliente').val(), proxima_fecha: fecha, telefono: $.trim($('#rec-c-tel').val()) }
                : { todos: 1, proxima_fecha: fecha };
            const $btn = $(this).prop('disabled', true);
            $.post(url, datos)
                .done(function (r) { toast('success', r.mensaje); modal('modal-rec-cliente').hide(); cargarProductos(); if (tablaRec) { tablaRec.ajax.reload(null, false); } })
                .fail(function (x) { falla(x, 'No se pudo guardar.'); })
                .always(function () { $btn.prop('disabled', false); });
        });

        $(document).on('click', '.js-rec-quitar, .js-rec-restaurar', function () {
            const r = tablaRec.row($(this).closest('tr')).data();
            const quitar = $(this).hasClass('js-rec-quitar');
            const url = rutas.recambioBase + '/' + productoActual.id + '/clientes/' + r.id + (quitar ? '' : '/restaurar');
            $.ajax({ url: url, method: quitar ? 'DELETE' : 'POST' })
                .done(function (resp) { toast('success', resp.mensaje); cargarProductos(); tablaRec.ajax.reload(null, false); })
                .fail(function (x) { falla(x, 'No se pudo actualizar la lista.'); });
        });
    }

    // ================================================================ pestaña Configuración

    function cargarConfig() {
        $.get(rutas.configuracion).done(function (c) {
            $('#cfg-regla-activa').prop('checked', !!c.regla_activa);
            $('#cfg-regla-dias').val(c.regla_dias);
            $('#cfg-regla-minimo').val(c.regla_importe_minimo == null ? '' : c.regla_importe_minimo);
            $('#cfg-regla-desde').text(c.regla_activa && c.regla_activada_en ? 'Activa desde el ' + c.regla_activada_en + '.' : '');
            $('#cfg-desde').val(c.ventana_desde);
            $('#cfg-hasta').val(c.ventana_hasta);
            $('#cfg-tope').val(c.tope_diario);
            $('#cfg-dias input').each(function () {
                $(this).prop('checked', (c.ventana_dias || []).indexOf(parseInt($(this).val(), 10)) !== -1);
            });
            const $usos = $('#cfg-usos').empty();
            (c.usos || []).forEach(function (u) {
                $usos.append('<div class="mb-2"><strong>' + esc(u.etiqueta) + ':</strong> ' +
                    (u.listo
                        ? '<span class="badge bg-success">Lista</span> <span class="small text-muted">' + esc(u.plantilla) + ' (' + esc(u.categoria) + ')</span>'
                        : '<span class="badge bg-warning text-dark">No lista</span> <span class="small">' + esc(u.motivo) + '</span>') + '</div>');
            });
            $usos.append('<div class="small text-muted">Las plantillas se crean, sincronizan y asignan en Configuración → WhatsApp → Plantillas y Usos. Las de Seguimientos son de categoría Marketing: cuestan más por mensaje y el cliente puede darse de baja.</div>');
        }).fail(function (x) { falla(x, 'No se pudo cargar la configuración.'); });
    }

    function initConfig() {
        if (!$('#seg-config-form').length) {
            return;
        }
        $('#seg-tab-config-btn').on('shown.bs.tab', cargarConfig);
        $('#seg-config-form').on('submit', function (e) {
            e.preventDefault();
            const dias = $('#cfg-dias input:checked').map(function () { return $(this).val(); }).get();
            const datos = {
                regla_activa: $('#cfg-regla-activa').is(':checked') ? 1 : 0,
                regla_dias: $('#cfg-regla-dias').val(),
                regla_importe_minimo: $('#cfg-regla-minimo').val(),
                ventana_desde: $('#cfg-desde').val(),
                ventana_hasta: $('#cfg-hasta').val(),
                tope_diario: $('#cfg-tope').val(),
                ventana_dias: dias,
            };
            const $btn = $('#cfg-guardar').prop('disabled', true);
            $.ajax({ url: rutas.configuracion, method: 'PUT', data: datos })
                .done(function (r) { toast('success', r.mensaje); cargarConfig(); if (tabla) { tabla.ajax.reload(null, false); } })
                .fail(function (x) { falla(x, 'No se pudo guardar la configuración.'); })
                .always(function () { $btn.prop('disabled', false); });
        });
    }

    $(function () {
        initTabla();
        initRecambio();
        initConfig();
    });
})();
