/**
 * Planificaciones de Venta (spec 107): DataTables server-side embebido en el detalle de Venta,
 * modal de alta/edición por AJAX sin recargar la página (CLAUDE.md reglas 1, 2, 3, 5, 6).
 *
 * Reutilizable (spec 108 — Calendario): la lógica del modal (Select2, precarga, guardado, estado,
 * borrado) vive en `window.AppPlanificaciones`, independiente del DOM de la tabla del detalle de
 * Venta. Cualquier pantalla puede llamar `window.AppPlanificaciones.abrirModal({ id })` para editar,
 * `abrirModal({ fecha })` para dar de alta con una fecha precargada, o `eliminar(id)` /
 * `cambiarEstado(id, estado)` sin pasar por la tabla. La tabla de planificaciones del detalle de
 * Venta (`#tabla-planificaciones`, con `data-venta-id`) sigue siendo la spec 107; el listado
 * general/calendario es la spec 108.
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    if (!$) { console.error('[planificaciones] jQuery no está disponible.'); return; }

    const cfg = window.PlanificacionesConfig || {};
    const rutas = cfg.rutas || {};

    if (window.toastr) {
        window.toastr.options = {
            closeButton: true, progressBar: true, positionClass: 'toast-top-right',
            preventDuplicates: true, newestOnTop: true, timeOut: 4000, extendedTimeOut: 1500,
        };
    }
    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) { window.toastr[tipo](mensaje); }
        else { console.log('[planificaciones][' + tipo + ']', mensaje); }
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

    const SELECT2_ES = {
        searching: () => 'Buscando...',
        noResults: () => 'No se encontraron resultados',
        loadingMore: () => 'Cargando más resultados...',
        errorLoading: () => 'No se pudieron cargar los resultados',
        inputTooShort: () => 'Escribí para buscar',
    };

    // Acciones rápidas de estado (05/12/2026, pedido del usuario): completar o cancelar tiene que
    // estar a un clic en TODO menú de acciones (tabla del detalle de Venta, menú del evento en el
    // Calendario y modal "Ver"), sin pasar por Editar, y con el verbo de lo que pasó: un envío se
    // marca "enviado", una instalación "instalada". El valor en base sigue siendo `realizada`.
    const COMPLETAR_LABELS = { envio: 'Marcar como enviado', instalacion: 'Marcar como instalado', otro: 'Marcar como realizado' };
    const COMPLETAR_ICONOS = { envio: 'fa-truck', instalacion: 'fa-tools', otro: 'fa-check' };
    /** Ítems de estado para un menú: [{ estado, texto, icono, clase }] según tipo y estado actual. */
    function accionesEstado(tipo, estado) {
        const acciones = [];
        if (estado !== 'realizada') {
            acciones.push({ estado: 'realizada', texto: COMPLETAR_LABELS[tipo] || 'Marcar como realizado', icono: COMPLETAR_ICONOS[tipo] || 'fa-check', clase: 'text-success' });
        }
        if (estado !== 'cancelada') {
            acciones.push({ estado: 'cancelada', texto: 'Cancelar', icono: 'fa-ban', clase: 'text-warning' });
        }
        if (estado === 'realizada') {
            acciones.push({ estado: 'pendiente', texto: 'Volver a pendiente', icono: 'fa-undo', clase: '' });
        }
        return acciones;
    }
    function itemsEstadoHtml(id, tipo, estado, claseLink) {
        return accionesEstado(tipo, estado).map((a) => '<li><a class="dropdown-item fw-semibold ' + a.clase + ' ' + claseLink
            + '" href="#" data-id="' + id + '" data-estado="' + a.estado + '"><i class="fas ' + a.icono + ' me-2"></i>' + a.texto + '</a></li>').join('');
    }

    const TIPO_LABELS = { instalacion: 'Instalación', envio: 'Envío', otro: 'Otro' };
    const ESTADO_BADGES = {
        pendiente: 'warning',
        realizada: 'success',
        cancelada: 'secondary',
    };

    function limpiarErrores($form) {
        $form.find('.is-invalid').removeClass('is-invalid');
        $form.find('.invalid-feedback').text('');
    }
    const CAMPO_A_ID = {
        tipo: 'pl-tipo', fecha: 'pl-fecha', hora: 'pl-hora', estado: 'pl-estado',
        fecha_hasta: 'pl-fecha-hasta', hora_hasta: 'pl-hora-hasta', todo_el_dia: 'pl-todo-el-dia', trabajo_ids: 'pl-trabajos',
        direccion: 'pl-direccion', notas: 'pl-notas', tecnico_id: 'pl-tecnico',
        transportista_id: 'pl-transportista', transportista_nombre: 'pl-transportista',
        responsable_id: 'pl-responsable', venta_ids: 'pl-ventas',
    };
    function pintarErrores($form, errores) {
        if (!errores) { return; }
        Object.keys(errores).forEach(function (campo) {
            const id = CAMPO_A_ID[campo] || ('pl-' + campo);
            $form.find('#' + id).addClass('is-invalid');
            $form.find('.invalid-feedback[data-field="' + campo + '"]').text((errores[campo] || [])[0] || '');
        });
    }

    // ---- Módulo reutilizable del modal (spec 108: Calendario lo invoca desde afuera) ----
    let inicializado = false;
    let onGuardadoCb = null; // callback opcional que dispara quien abrió el modal (ej. refrescar la grilla)

    // ---- Catálogos gestionables inline (Técnico/Transportista): mismo patrón que Vendedor en
    // Venta/Presupuesto (spec 020) — catálogo completo en memoria, opción "＋ Crear...", e íconos
    // de renombrar/eliminar junto al label que aparecen sólo con algo real seleccionado. ----
    const permisos = cfg.permisos || {};
    let tecnicos = [];
    let transportistas = [];
    let trabajos = []; // spec 120: [{id, nombre, en_uso}]
    let responsables = []; // 11/12/2026: [{id, nombre}]

    function crearCatalogoGestionable(opts) {
        // opts: { $select, datos, urls:{store,updateBase,destroyBase}, textoCrear, placeholder,
        //         puedeEditar, puedeEliminar, $btnEditar, $btnEliminar, singular }
        let previo = '';

        function actualizarBotones() {
            const val = opts.$select.val();
            const real = !!val && val !== '__nuevo__';
            if (opts.$btnEditar) { opts.$btnEditar.toggleClass('d-none', !real || !opts.puedeEditar); }
            if (opts.$btnEliminar) { opts.$btnEliminar.toggleClass('d-none', !real || !opts.puedeEliminar); }
        }

        function render(selectedId) {
            const sel = selectedId ? String(selectedId) : '';
            opts.$select.empty();
            opts.$select.append(new Option('', '', false, !sel));
            // Sin permiso de alta no se ofrece "＋ Crear" (el POST devolvería 403).
            if (opts.puedeCrear !== false) { opts.$select.append(new Option(opts.textoCrear, '__nuevo__', false, false)); }
            opts.datos().forEach((x) => opts.$select.append(new Option(x.nombre, x.id, false, String(x.id) === sel)));
            refreshSelect2(opts.$select);
            previo = sel;
            actualizarBotones();
        }

        initSelect2(opts.$select, { dropdownParent: $('#modal-planificacion'), placeholder: opts.placeholder, allowClear: true });

        opts.$select.on('change', function () {
            const val = $(this).val();
            if (val === '__nuevo__') {
                $(this).val(previo).trigger('change.select2');
                abrirModalCatalogo(opts, 'crear', '', '');
            } else {
                previo = val || '';
                actualizarBotones();
            }
        });

        if (opts.$btnEditar) {
            opts.$btnEditar.on('click', function (e) {
                e.preventDefault();
                const id = opts.$select.val();
                if (!id || id === '__nuevo__') { return; }
                const x = opts.datos().find((y) => String(y.id) === String(id));
                abrirModalCatalogo(opts, 'renombrar', id, x ? x.nombre : '');
            });
        }
        if (opts.$btnEliminar) {
            opts.$btnEliminar.on('click', function (e) {
                e.preventDefault();
                const id = opts.$select.val();
                if (!id || id === '__nuevo__') { return; }
                const x = opts.datos().find((y) => String(y.id) === String(id));
                pedirEliminarCatalogo(opts, id, x ? x.nombre : '');
            });
        }

        // Se cuelgan de `opts` (no se devuelven aparte) porque `abrirModalCatalogo` y
        // `pedirEliminarCatalogo` guardan esta misma referencia de `opts` y necesitan llamar
        // `opts.render(...)` después de guardar/eliminar.
        opts.render = render;
        opts.actualizarBotones = actualizarBotones;
        return opts;
    }

    let catalogoActivo = null; // el objeto {opts, modo, id} del modal genérico crear/renombrar
    function abrirModalCatalogo(opts, modo, id, nombreActual) {
        catalogoActivo = { opts, modo, id };
        $('#nuevo-catalogo-planificacion-nombre').val(nombreActual || '').removeClass('is-invalid');
        $('#nuevo-catalogo-planificacion-error').text('');
        $('#modal-nuevo-catalogo-planificacion-titulo').text((modo === 'renombrar' ? 'Renombrar ' : 'Crear ') + opts.singular);
        $('#btn-guardar-catalogo-planificacion').text(modo === 'renombrar' ? 'Guardar' : 'Crear');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-nuevo-catalogo-planificacion')).show();
        setTimeout(() => $('#nuevo-catalogo-planificacion-nombre').trigger('focus'), 300);
    }

    let eliminarCatalogoActivo = null;
    function pedirEliminarCatalogo(opts, id, nombre) {
        eliminarCatalogoActivo = { opts, id };
        $('#modal-eliminar-catalogo-planificacion-titulo').text('Eliminar ' + opts.singular);
        $('#eliminar-catalogo-planificacion-nombre').text(nombre);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-eliminar-catalogo-planificacion')).show();
    }

    function inicializarCatalogosGestionables() {
        $('#btn-guardar-catalogo-planificacion').on('click', function () {
            if (!catalogoActivo) { return; }
            const { opts, modo, id } = catalogoActivo;
            const nombre = $('#nuevo-catalogo-planificacion-nombre').val().trim();
            $('#nuevo-catalogo-planificacion-nombre').removeClass('is-invalid');
            $('#nuevo-catalogo-planificacion-error').text('');
            if (!nombre) {
                $('#nuevo-catalogo-planificacion-nombre').addClass('is-invalid');
                $('#nuevo-catalogo-planificacion-error').text('Ingresá un nombre.');
                return;
            }

            const esRenombrar = modo === 'renombrar';
            const url = esRenombrar ? opts.urls.updateBase + '/' + id : opts.urls.store;
            const datos = esRenombrar ? { _method: 'PATCH', nombre } : { nombre };

            $.post(url, datos)
                .done((resp) => {
                    const item = resp[opts.singularKey];
                    const lista = opts.datos();
                    if (esRenombrar) {
                        const x = lista.find((y) => String(y.id) === String(id));
                        if (x) { x.nombre = item.nombre; }
                        lista.sort((a, b) => a.nombre.localeCompare(b.nombre));
                        // Selección múltiple (Trabajos, spec 120): renombrar no cambia qué está elegido.
                        opts.render(opts.multiple ? null : id);
                    } else {
                        // El alta puede devolver uno ya existente con el mismo nombre (Trabajos,
                        // FR-006): no duplicarlo en memoria.
                        if (!lista.some((y) => String(y.id) === String(item.id))) {
                            lista.push({ id: item.id, nombre: item.nombre });
                        }
                        lista.sort((a, b) => a.nombre.localeCompare(b.nombre));
                        opts.render(item.id);
                    }
                    if (typeof opts.onCambio === 'function') { opts.onCambio(); }
                    bootstrap.Modal.getInstance(document.getElementById('modal-nuevo-catalogo-planificacion'))?.hide();
                    toast('success', resp.mensaje || (opts.singular + ' guardado.'));
                })
                .fail((xhr) => {
                    const msg = xhr.responseJSON?.mensaje || xhr.responseJSON?.errors?.nombre?.[0] || ('No se pudo guardar ' + opts.singular.toLowerCase() + '.');
                    $('#nuevo-catalogo-planificacion-nombre').addClass('is-invalid');
                    $('#nuevo-catalogo-planificacion-error').text(msg);
                });
        });

        $('#btn-confirmar-eliminar-catalogo-planificacion').on('click', function () {
            if (!eliminarCatalogoActivo) { return; }
            const { opts, id } = eliminarCatalogoActivo;
            $.post(opts.urls.destroyBase + '/' + id, { _method: 'DELETE' })
                .done((resp) => {
                    const lista = opts.datos().filter((y) => String(y.id) !== String(id));
                    if (opts.singularKey === 'tecnico') { tecnicos = lista; }
                    else if (opts.singularKey === 'trabajo') { trabajos = lista; }
                    else if (opts.singularKey === 'responsable') { responsables = lista; }
                    else { transportistas = lista; }
                    // Trabajos (selección múltiple): se quita sólo el eliminado de lo elegido.
                    opts.render(opts.multiple ? null : '');
                    if (typeof opts.onCambio === 'function') { opts.onCambio(); }
                    toast('success', resp.mensaje || (opts.singular + ' eliminado.'));
                })
                .fail((xhr) => toast('error', xhr.responseJSON?.mensaje || ('No se pudo eliminar ' + opts.singular.toLowerCase() + '.')))
                .always(() => {
                    bootstrap.Modal.getInstance(document.getElementById('modal-eliminar-catalogo-planificacion'))?.hide();
                    eliminarCatalogoActivo = null;
                });
        });
    }

    let tecnicoCatalogo = null;
    let transportistaCatalogo = null;
    let responsableCatalogo = null;

    function inicializarModal() {
        // Se inicializa si el modal está en la página. Antes se chequeaba `rutas.data` (la ruta del
        // listado), que Nueva Venta no tiene ni necesita (spec 107 US6, modo borrador).
        if (inicializado || !document.getElementById('modal-planificacion')) { return; }
        inicializado = true;

        inicializarCatalogosGestionables();

        tecnicoCatalogo = crearCatalogoGestionable({
            $select: $('#pl-tecnico'),
            datos: () => tecnicos,
            urls: { store: rutas.tecnicosStore, updateBase: rutas.tecnicosUpdateBase, destroyBase: rutas.tecnicosDestroyBase },
            textoCrear: '＋ Crear Técnico',
            placeholder: 'Sin técnico',
            puedeCrear: !!permisos.tecnicosCrear,
            puedeEditar: !!permisos.tecnicosEditar,
            puedeEliminar: !!permisos.tecnicosEliminar,
            $btnEditar: $('#btn-renombrar-tecnico'),
            $btnEliminar: $('#btn-eliminar-tecnico'),
            singular: 'Técnico',
            singularKey: 'tecnico',
        });

        transportistaCatalogo = crearCatalogoGestionable({
            $select: $('#pl-transportista'),
            datos: () => transportistas,
            urls: { store: rutas.transportistasStore, updateBase: rutas.transportistasUpdateBase, destroyBase: rutas.transportistasDestroyBase },
            textoCrear: '＋ Crear Transportista',
            placeholder: 'Sin transportista',
            puedeEditar: true,
            puedeEliminar: true,
            $btnEditar: $('#btn-renombrar-transportista'),
            $btnEliminar: $('#btn-eliminar-transportista'),
            singular: 'Transportista',
            singularKey: 'transportista',
        });

        inicializarTrabajos();

        $.getJSON(rutas.tecnicosOpciones).done((resp) => {
            tecnicos = (resp.data || []).slice();
            tecnicoCatalogo.render($('#pl-tecnico').val());
        });
        $.getJSON(rutas.transportistasOpciones).done((resp) => {
            transportistas = (resp.data || []).slice();
            transportistaCatalogo.render($('#pl-transportista').val());
        });

        const $modal = $('#modal-planificacion');

        // Responsables (11/12/2026): lista propia de personas (Tommy, Tania, Juan I), ya no los
        // usuarios del sistema (eran cuentas compartidas y se veían mails).
        responsableCatalogo = crearCatalogoGestionable({
            $select: $('#pl-responsable'),
            datos: () => responsables,
            urls: { store: rutas.responsablesStore, updateBase: rutas.responsablesBase, destroyBase: rutas.responsablesBase },
            textoCrear: '＋ Crear Responsable',
            placeholder: 'Sin responsable',
            puedeEditar: true,
            puedeEliminar: true,
            $btnEditar: $('#btn-renombrar-responsable'),
            $btnEliminar: $('#btn-eliminar-responsable'),
            singular: 'Responsable',
            singularKey: 'responsable',
        });
        $.getJSON(rutas.responsablesOpciones).done((resp) => {
            responsables = (resp.data || []).slice();
            responsableCatalogo.render($('#pl-responsable').val());
        });

        initSelect2($('#pl-ventas'), {
            dropdownParent: $modal, placeholder: 'Buscar ventas...', multiple: true,
            language: SELECT2_ES,
            ajax: {
                url: rutas.opcionesVentas,
                data: (params) => ({ q: params.term, page: params.page || 1 }),
                processResults: (resp) => ({
                    results: (resp.data || []).map((v) => {
                        domicilioPorVenta[String(v.id)] = v.cliente_domicilio || '';
                        return { id: v.id, text: v.nombre };
                    }),
                    pagination: resp.pagination || { more: false },
                }),
            },
        });

        $('#pl-ventas').on('change', actualizarPrecargaDireccion);
        // Carga en lote (CLAUDE.md regla 5): tras elegir una venta se reabre el desplegable para
        // poder sumar la siguiente del reparto sin volver a hacer clic.
        $('#pl-ventas').on('select2:select', function (e) {
            setTimeout(() => $('#pl-ventas').select2('open'), 0);
            // Spec 122: en el alta, la venta sumada aporta sus trabajos (sólo agrega).
            aplicarSugerencias({ ventaIds: [e.params.data.id] });
        });
        $('#pl-hora, #pl-hora-hasta').on('blur', function () { $(this).val(normalizarHora($(this).val())); });

        // Spec 120: "Todo el día" oculta las horas.
        $('#pl-todo-el-dia').on('change', actualizarHorasVisibles);

        // Spec 120: si la fecha desde queda después de la hasta (o la hasta está vacía), la hasta
        // se ajusta sola — nunca se deja un rango inválido para que lo descubra el guardado.
        $('#pl-fecha').on('change blur', function () {
            if (!window.AppFecha) { return; }
            const desde = window.AppFecha.get($('#pl-fecha'));
            const hasta = window.AppFecha.get($('#pl-fecha-hasta'));
            if (desde && (!hasta || hasta < desde)) { window.AppFecha.set($('#pl-fecha-hasta'), desde); }
        });

        function actualizarTipoVisible() {
            const tipo = $('#pl-tipo').val();
            $('#pl-tecnico-wrap').toggle(tipo !== 'envio');
            $('#pl-transportista-wrap').toggle(tipo !== 'instalacion');
            // Spec 120: trabajos sólo en Instalación y Otro (FR-003). Se limpian al pasar a Envío
            // (el backend también los limpia al guardar, FR-004).
            $('#pl-trabajos-wrap').toggle(tipo !== 'envio');
            if (tipo === 'envio') { $('#pl-trabajos').val([]).trigger('change.select2'); }
            if (tipo === 'envio' && tecnicoCatalogo) { tecnicoCatalogo.render(''); }
            if (tipo === 'instalacion' && transportistaCatalogo) { transportistaCatalogo.render(''); }
        }
        $('#pl-tipo').on('change', actualizarTipoVisible);

        $('#btn-guardar-planificacion').on('click', function () {
            const $form = $('#form-planificacion');
            limpiarErrores($form);

            // Spec 107 US6: en modo borrador (Nueva Venta) NO se graba nada (FR-034): se valida lo
            // básico acá y los datos vuelven a quien abrió el modal. El backend vuelve a validar
            // todo al guardar la venta, y si algo falla el modal se reabre con los errores (FR-036).
            if (borrador) {
                const datos = datosBorrador();
                const errores = validarBorrador(datos);
                if (Object.keys(errores).length) { pintarErrores($form, errores); return; }
                const cb = borrador.onConfirmar;
                bootstrap.Modal.getInstance(document.getElementById('modal-planificacion'))?.hide();
                if (typeof cb === 'function') { cb(datos); }
                return;
            }

            const id = $('#pl-id').val();
            const url = id ? rutas.base + '/' + id : rutas.store;
            const method = id ? 'PUT' : 'POST';

            $.ajax({ url, method, data: payload() })
                .done((resp) => {
                    toast('success', resp.mensaje || 'Planificación guardada.');
                    bootstrap.Modal.getInstance(document.getElementById('modal-planificacion'))?.hide();
                    if (typeof onGuardadoCb === 'function') { onGuardadoCb(resp); }
                })
                .fail((xhr) => {
                    if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                        pintarErrores($form, xhr.responseJSON.errors);
                    }
                    if (window.AppErrores) { window.AppErrores.toast(xhr, 'No se pudo guardar la planificación.'); }
                    else { toast('error', 'No se pudo guardar la planificación.'); }
                });
        });

        $(document).on('click', '.js-eliminar-planificacion', function (e) {
            e.preventDefault();
            pedirConfirmacion($(this).data('id'), 'eliminar', null);
        });
    }

    // FR-007: con exactamente UNA venta asociada la dirección se precarga con el domicilio de su
    // cliente; con varias (o ninguna) queda a cargo del usuario. Sólo se pisa/limpia lo que puso la
    // propia precarga: si el usuario escribió otra dirección, se respeta. Antes no se limpiaba al
    // sumar ventas (quedaba el domicilio del primer cliente en un reparto) y desde el Calendario
    // nunca precargaba porque sólo conocía el domicilio de la venta de la página.
    const domicilioPorVenta = {};
    let direccionPrecargada = null;
    let cargandoEdicion = false;
    function actualizarPrecargaDireccion() {
        if (cargandoEdicion) { return; }
        const seleccionadas = $('#pl-ventas').val() || [];
        const $dir = $('#pl-direccion');
        const actual = ($dir.val() || '').trim();
        const esDePrecarga = actual === '' || (direccionPrecargada !== null && actual === direccionPrecargada);
        if (!esDePrecarga) { return; }
        if (seleccionadas.length === 1) {
            const dom = (domicilioPorVenta[String(seleccionadas[0])] || '').trim();
            $dir.val(dom);
            direccionPrecargada = dom || null;
        } else {
            $dir.val('');
            direccionPrecargada = null;
        }
    }

    function payload() {
        // Técnico/Transportista ahora son catálogos gestionables (crear/editar/eliminar desde el
        // propio select, ver crearCatalogoGestionable): el alta al vuelo por `tags` de Select2 y
        // `transportista_nombre` quedaron obsoletos con ese cambio.
        const todoElDia = $('#pl-todo-el-dia').is(':checked');
        return {
            tipo: $('#pl-tipo').val(),
            fecha: window.AppFecha ? window.AppFecha.get($('#pl-fecha')) : $('#pl-fecha').val(),
            fecha_hasta: (window.AppFecha ? window.AppFecha.get($('#pl-fecha-hasta')) : $('#pl-fecha-hasta').val()) || null,
            // 1/0 y no true/false: jQuery manda el texto "true", que la regla `boolean` rechaza.
            todo_el_dia: todoElDia ? 1 : 0,
            hora: todoElDia ? null : (normalizarHora($('#pl-hora').val()) || null),
            hora_hasta: todoElDia ? null : (normalizarHora($('#pl-hora-hasta').val()) || null),
            trabajo_ids: $('#pl-tipo').val() === 'envio' ? [] : (($('#pl-trabajos').val() || []).filter((v) => v !== '__nuevo__')),
            estado: $('#pl-id').val() ? $('#pl-estado').val() : undefined,
            direccion: $('#pl-direccion').val() || null,
            notas: $('#pl-notas').val() || null,
            tecnico_id: $('#pl-tecnico').val() || null,
            transportista_id: $('#pl-transportista').val() || null,
            responsable_id: $('#pl-responsable').val() || null,
            venta_ids: $('#pl-ventas').val() || [],
        };
    }

    // ---- Trabajos a realizar (spec 120): Select2 múltiple con "＋ Crear…" y "Editar lista" ----
    let trabajoCatalogo = null;

    function actualizarHorasVisibles() {
        $('.pl-horas').toggle(!$('#pl-todo-el-dia').is(':checked'));
    }

    /** Re-dibuja las opciones conservando lo elegido; `extraId` se suma a la selección (alta). */
    function renderTrabajos(extraId) {
        const $sel = $('#pl-trabajos');
        const elegidos = ($sel.val() || []).filter((v) => v !== '__nuevo__')
            .filter((v) => trabajos.some((x) => String(x.id) === String(v)));
        if (extraId && !elegidos.includes(String(extraId))) { elegidos.push(String(extraId)); }
        $sel.empty();
        if (permisos.trabajosGestionar) { $sel.append(new Option('＋ Crear trabajo…', '__nuevo__', false, false)); }
        trabajos.forEach((x) => $sel.append(new Option(x.nombre, x.id, false, elegidos.includes(String(x.id)))));
        $sel.val(elegidos).trigger('change.select2');
    }

    /** Selecciona los trabajos de una planificación (edición / borrador). */
    function seleccionarTrabajos(lista) {
        const ids = (lista || []).map((x) => String(x.id));
        // Si el catálogo todavía no llegó, se agregan los conocidos para no perderlos.
        (lista || []).forEach((x) => {
            if (x.nombre && !trabajos.some((y) => String(y.id) === String(x.id))) { trabajos.push({ id: x.id, nombre: x.nombre }); }
        });
        trabajos.sort((a, b) => a.nombre.localeCompare(b.nombre));
        $('#pl-trabajos').val([]);
        renderTrabajos(null);
        $('#pl-trabajos').val(ids).trigger('change.select2');
    }

    function inicializarTrabajos() {
        const $sel = $('#pl-trabajos');
        if (!$sel.length) { return; }

        initSelect2($sel, {
            dropdownParent: $('#modal-planificacion'), placeholder: 'Elegí uno o más trabajos', multiple: true,
            language: SELECT2_ES,
        });
        $('#btn-editar-lista-trabajos').toggleClass('d-none', !permisos.trabajosGestionar);
        // Select2 múltiple calcula el ancho del buscador al inicializarse; con el modal oculto da 0
        // y no se ve el placeholder (mismo problema que los filtros plegados del Calendario).
        $('#modal-planificacion').on('shown.bs.modal', function () {
            $sel.next('.select2').find('.select2-search__field').css('width', '100%');
        });

        trabajoCatalogo = {
            datos: () => trabajos,
            urls: { store: rutas.trabajosStore, updateBase: rutas.trabajosBase, destroyBase: rutas.trabajosBase },
            singular: 'Trabajo',
            singularKey: 'trabajo',
            multiple: true,
            render: (extraId) => renderTrabajos(extraId),
            onCambio: () => { if ($('#modal-trabajos-lista').hasClass('show')) { pintarListaTrabajos(); } },
        };

        $sel.on('select2:select', function (e) {
            if (e.params.data.id === '__nuevo__') {
                $sel.val(($sel.val() || []).filter((v) => v !== '__nuevo__')).trigger('change.select2');
                $sel.select2('close');
                abrirModalCatalogo(trabajoCatalogo, 'crear', '', '');
                return;
            }
            // Carga en lote (CLAUDE.md regla 5): se reabre para elegir el siguiente sin otro clic.
            setTimeout(() => $sel.select2('open'), 0);
        });

        $('#btn-editar-lista-trabajos').on('click', function (e) {
            e.preventDefault();
            $.getJSON(rutas.trabajosOpciones).done((resp) => {
                trabajos = (resp.data || []).slice();
                renderTrabajos(null);
                pintarListaTrabajos();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-trabajos-lista')).show();
            });
        });

        $('#trabajos-lista').on('click', '.js-renombrar-trabajo', function () {
            const x = trabajos.find((y) => String(y.id) === String($(this).data('id')));
            if (x) { abrirModalCatalogo(trabajoCatalogo, 'renombrar', x.id, x.nombre); }
        });
        $('#trabajos-lista').on('select2:select select2:clear', '.js-trabajo-producto', function () {
            guardarVinculoTrabajo($(this), 'producto_id');
        });
        $('#trabajos-lista').on('select2:select select2:clear', '.js-trabajo-tecnico', function () {
            guardarVinculoTrabajo($(this), 'tecnico_id');
        });
        $('#trabajos-lista').on('click', '.js-eliminar-trabajo', function () {
            const x = trabajos.find((y) => String(y.id) === String($(this).data('id')));
            if (x) { pedirEliminarCatalogo(trabajoCatalogo, x.id, x.nombre); }
        });

        // Modales apilados (planificación → lista → crear/eliminar): al cerrar el de arriba
        // Bootstrap le quita `modal-open` al body y el de abajo pierde el scroll.
        $('#modal-trabajos-lista, #modal-nuevo-catalogo-planificacion, #modal-eliminar-catalogo-planificacion')
            .on('hidden.bs.modal', function () {
                if ($('.modal.show').length) { $('body').addClass('modal-open'); }
            });

        $.getJSON(rutas.trabajosOpciones).done((resp) => {
            const conocidos = trabajos.slice();
            trabajos = (resp.data || []).slice();
            conocidos.forEach((x) => { if (!trabajos.some((y) => String(y.id) === String(x.id))) { trabajos.push(x); } });
            trabajos.sort((a, b) => a.nombre.localeCompare(b.nombre));
            renderTrabajos(null);
        });
    }

    /**
     * Spec 122: tilda los trabajos vinculados a los productos de esas ventas (o de esos productos, en
     * Nueva Venta) y precarga el técnico común. Sólo en ALTA (sin #pl-id) y si el tipo no es Envío;
     * nunca quita lo elegido a mano. Si el pedido falla, no pasa nada (FR-009).
     */
    function aplicarSugerencias(params) {
        if ($('#pl-id').val() || $('#pl-tipo').val() === 'envio' || !rutas.trabajosSugeridos) { return; }
        const ventaIds = (params.ventaIds || []).filter(Boolean);
        const productoIds = (params.productoIds || []).filter(Boolean);
        if (!ventaIds.length && !productoIds.length) { return; }

        $.getJSON(rutas.trabajosSugeridos, { venta_ids: ventaIds, producto_ids: productoIds }).done((resp) => {
            // Pudo cerrarse o pasar a edición/envío mientras llegaba la respuesta.
            if ($('#pl-id').val() || $('#pl-tipo').val() === 'envio') { return; }
            const sugeridos = resp.trabajos || [];
            if (sugeridos.length) {
                const $sel = $('#pl-trabajos');
                const actuales = ($sel.val() || []).filter((v) => v !== '__nuevo__');
                const nuevos = sugeridos.map((x) => String(x.id)).filter((id) => !actuales.includes(id));
                sugeridos.forEach((x) => {
                    if (!trabajos.some((y) => String(y.id) === String(x.id))) { trabajos.push({ id: x.id, nombre: x.nombre }); }
                });
                trabajos.sort((a, b) => a.nombre.localeCompare(b.nombre));
                renderTrabajos(null);
                $sel.val(actuales.concat(nuevos)).trigger('change.select2');
                if (nuevos.length) { $('#pl-trabajos-sugeridos').removeClass('d-none'); }
            }
            if (resp.tecnico && tecnicoCatalogo && !$('#pl-tecnico').val()) {
                if (!tecnicos.some((x) => String(x.id) === String(resp.tecnico.id))) {
                    tecnicos.push({ id: resp.tecnico.id, nombre: resp.tecnico.nombre });
                    tecnicos.sort((a, b) => a.nombre.localeCompare(b.nombre));
                }
                tecnicoCatalogo.render(resp.tecnico.id);
            }
        });
    }

    // "Editar lista" (spec 120) + producto y técnico por trabajo (spec 122): cada cambio de los
    // buscadores se guarda al instante; si el backend lo rechaza (producto ya vinculado a otro
    // trabajo), se vuelve al valor anterior.
    function pintarListaTrabajos() {
        const $lista = $('#trabajos-lista');
        $lista.find('select.select2-hidden-accessible').select2('destroy');
        $lista.empty();
        $('#trabajos-lista-vacia').toggle(trabajos.length === 0);
        const $modalLista = $('#modal-trabajos-lista');

        trabajos.forEach((x) => {
            const enUso = x.en_uso || 0;
            const $prod = $('<select>', { class: 'form-select js-trabajo-producto', 'data-id': x.id });
            if (x.producto) { $prod.append(new Option(x.producto.nombre, x.producto.id, true, true)); }
            const $tec = $('<select>', { class: 'form-select js-trabajo-tecnico', 'data-id': x.id });
            $tec.append(new Option('', '', false, !x.tecnico));
            tecnicos.filter((y) => !y._historico).forEach((y) => $tec.append(new Option(y.nombre, y.id, false, x.tecnico && String(x.tecnico.id) === String(y.id))));
            if (x.tecnico && !tecnicos.some((y) => String(y.id) === String(x.tecnico.id))) {
                $tec.append(new Option(x.tecnico.nombre, x.tecnico.id, true, true));
            }

            const $fila = $('<li>', { class: 'list-group-item' })
                .append($('<div>', { class: 'd-flex align-items-center gap-2 mb-2' })
                    .append($('<span>', { class: 'flex-grow-1 fw-semibold' }).text(x.nombre))
                    .append(enUso ? $('<span>', { class: 'badge bg-light text-muted border', title: 'Planificaciones que lo usan' }).text('en uso: ' + enUso) : '')
                    .append($('<button>', { type: 'button', class: 'btn btn-sm btn-outline-primary js-renombrar-trabajo', 'data-id': x.id, title: 'Renombrar' }).html('<i class="fas fa-pencil-alt"></i>'))
                    .append($('<button>', {
                        type: 'button', class: 'btn btn-sm btn-outline-danger js-eliminar-trabajo', 'data-id': x.id,
                        title: enUso ? 'En uso: no se puede eliminar (podés renombrarlo)' : 'Eliminar', disabled: enUso > 0,
                    }).html('<i class="fas fa-trash-alt"></i>')))
                .append($('<div>', { class: 'row g-2' })
                    .append($('<div>', { class: 'col-md-8' }).append($('<label>', { class: 'form-label small text-muted mb-1' }).text('Producto de la venta')).append($prod))
                    .append($('<div>', { class: 'col-md-4' }).append($('<label>', { class: 'form-label small text-muted mb-1' }).text('Técnico')).append($tec)));
            $lista.append($fila);

            initSelect2($prod, {
                dropdownParent: $modalLista, placeholder: 'Sin producto', allowClear: true, language: SELECT2_ES,
                ajax: {
                    url: rutas.productosOpciones, delay: 250,
                    data: (params) => ({ q: params.term, incluir_servicios: 1 }),
                    processResults: (resp) => ({ results: (resp.data || []).map((p) => ({ id: p.id, text: p.nombre })) }),
                },
            });
            initSelect2($tec, { dropdownParent: $modalLista, placeholder: 'Sin técnico', allowClear: true });
        });
    }

    function guardarVinculoTrabajo($select, campo) {
        const id = $select.data('id');
        const x = trabajos.find((y) => String(y.id) === String(id));
        if (!x) { return; }
        const valor = $select.val() || null;
        const datos = { _method: 'PATCH' };
        datos[campo] = valor || '';
        $.post(rutas.trabajosBase + '/' + id, datos)
            .done((resp) => {
                x.producto = resp.trabajo.producto;
                x.tecnico = resp.trabajo.tecnico;
                toast('success', resp.mensaje || 'Trabajo actualizado.');
            })
            .fail((xhr) => {
                toast('error', xhr.responseJSON?.errors?.[campo]?.[0] || xhr.responseJSON?.mensaje || 'No se pudo guardar.');
                // Volver al valor anterior.
                const previo = campo === 'producto_id' ? x.producto : x.tecnico;
                if (campo === 'producto_id') {
                    $select.empty();
                    if (previo) { $select.append(new Option(previo.nombre, previo.id, true, true)); }
                    $select.trigger('change.select2');
                } else {
                    $select.val(previo ? String(previo.id) : '').trigger('change.select2');
                }
            });
    }

    function quitarHistoricos() {
        [tecnicos, transportistas].forEach((lista) => {
            for (let i = lista.length - 1; i >= 0; i--) { if (lista[i]._historico) { lista.splice(i, 1); } }
        });
    }

    // Hora como texto HH:MM 24 h (no `type="time"`: el nativo se dibuja con el locale del
    // navegador y mostraba a.m./p.m., mismo problema de fondo que la regla 6 de las fechas).
    // Acepta "9", "930", "9:30", "0930" y devuelve "09:30"; vacío -> ''.
    function normalizarHora(valor) {
        const v = String(valor || '').trim();
        if (!v) { return ''; }
        let h; let m;
        const conDosPuntos = v.match(/^(\d{1,2})[:.](\d{1,2})$/);
        if (conDosPuntos) { h = +conDosPuntos[1]; m = +conDosPuntos[2]; }
        else if (/^\d{1,4}$/.test(v)) {
            if (v.length <= 2) { h = +v; m = 0; } else { h = +v.slice(0, v.length - 2); m = +v.slice(-2); }
        } else { return v; } // inválido: que lo rechace el backend con su mensaje
        if (h > 23 || m > 59) { return v; }
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
    }

    function limpiarForm() {
        const $form = $('#form-planificacion');
        limpiarErrores($form);
        $('#pl-id').val('');
        $('#pl-tipo').val('instalacion').trigger('change');
        if (window.AppFecha) {
            window.AppFecha.set($('#pl-fecha'), window.AppFecha.hoy());
            window.AppFecha.set($('#pl-fecha-hasta'), window.AppFecha.hoy());
        }
        // Spec 120: alta nueva con "Todo el día" marcado (equivale a la hora vacía de antes).
        $('#pl-todo-el-dia').prop('checked', true);
        $('#pl-hora, #pl-hora-hasta').val('');
        actualizarHorasVisibles();
        $('#pl-trabajos').val([]).trigger('change.select2');
        $('#pl-trabajos-sugeridos').addClass('d-none');
        $('#pl-estado').val('pendiente');
        $('#pl-estado-wrap').hide();
        $('#pl-direccion').val('');
        direccionPrecargada = null;
        $('#pl-notas').val('');
        quitarHistoricos();
        if (tecnicoCatalogo) { tecnicoCatalogo.render(''); }
        if (transportistaCatalogo) { transportistaCatalogo.render(''); }
        $('#pl-responsable').val(null).trigger('change');
        $('#pl-ventas').empty().trigger('change');
    }

    function precargarVentaActual() {
        const ventaId = cfg.ventaId || null;
        if (!ventaId) { return; }
        domicilioPorVenta[String(ventaId)] = cfg.clienteDomicilio || '';
        const opt = new Option(cfg.ventaTexto || ('#' + ventaId), ventaId, true, true);
        $('#pl-ventas').append(opt).trigger('change');
    }

    /**
     * Abre el modal de alta/edición.
     * - `abrirModal()` → alta en blanco (fecha de hoy).
     * - `abrirModal({ fecha: 'YYYY-MM-DD' })` → alta con fecha precargada (ej. click en un día del
     *   calendario). Nunca asignación cruda: usa `AppFecha.set`.
     * - `abrirModal({ id })` → edición, trae los datos por AJAX.
     * - `onGuardado(resp)` → callback opcional, se ejecuta después de guardar con éxito (en vez de
     *   asumir que existe una tabla DataTable para refrescar).
     */
    function abrirModal(opciones) {
        opciones = opciones || {};
        inicializarModal();
        // Sólo se pisa el callback si se pasó uno explícito: si no, se respeta el que ya haya
        // (ej. el refresco de la tabla del detalle de Venta), en vez de perderlo con null cuando
        // el botón "+ Nueva Planificación" de esa tabla llama abrirModal({}) sin onGuardado.
        if (typeof opciones.onGuardado === 'function') { onGuardadoCb = opciones.onGuardado; }
        borrador = null;
        modoBorrador(false);

        if (opciones.id) {
            $.getJSON(rutas.base + '/' + opciones.id).done((data) => {
                const $form = $('#form-planificacion');
                limpiarErrores($form);

                $('#pl-id').val(data.id);
                $('#pl-tipo').val(data.tipo).trigger('change');
                $('#pl-tecnico-wrap').toggle(data.tipo !== 'envio');
                $('#pl-transportista-wrap').toggle(data.tipo !== 'instalacion');
                if (window.AppFecha) {
                    window.AppFecha.set($('#pl-fecha'), data.fecha);
                    window.AppFecha.set($('#pl-fecha-hasta'), data.fecha_hasta || data.fecha);
                }
                $('#pl-todo-el-dia').prop('checked', !data.hora);
                $('#pl-hora').val(data.hora || '');
                $('#pl-hora-hasta').val(data.hora_hasta || '');
                actualizarHorasVisibles();
                seleccionarTrabajos(data.trabajos || []);
                $('#pl-trabajos-sugeridos').addClass('d-none'); // en edición no se sugiere (spec 122, FR-007)
                $('#pl-estado').val(data.estado);
                $('#pl-estado-wrap').show();
                $('#pl-direccion').val(data.direccion || '');
                $('#pl-notas').val(data.notas || '');

                cargandoEdicion = true;
                direccionPrecargada = null;
                quitarHistoricos();
                $('#pl-ventas').empty();
                (data.ventas || []).forEach((v) => {
                    domicilioPorVenta[String(v.id)] = v.cliente_domicilio || '';
                    $('#pl-ventas').append(new Option(v.texto, v.id, true, true));
                });
                $('#pl-ventas').trigger('change');
                cargandoEdicion = false;

                // El catálogo (tecnicos/transportistas) puede tardar en llegar del `opciones`
                // pedido en inicializarModal(); si la opción del valor actual todavía no está en
                // memoria, se agrega puntualmente para no perder el nombre real (nunca "#id").
                // FR-019: el catálogo sólo trae técnicos ACTIVOS. Si la planificación tiene uno
                // inactivo, antes el select quedaba en "Sin técnico" y al guardar sin tocar nada se
                // borraba el técnico (pérdida de dato). Ahora `show()` manda el asignado actual y,
                // si no está en el catálogo, se agrega sólo para esta edición (marcado `_historico`
                // y quitado al cerrar/limpiar), así nunca se ofrece en una planificación nueva.
                function seleccionarCatalogo(catalogo, lista, id, actual) {
                    if (!id) { catalogo.render(''); return; }
                    if (!lista().some((x) => String(x.id) === String(id)) && actual) {
                        lista().push({ id: actual.id, nombre: actual.nombre + (actual.activo === false ? ' (inactivo)' : ''), _historico: true });
                    }
                    catalogo.render(id);
                }
                seleccionarCatalogo(tecnicoCatalogo, () => tecnicos, data.tecnico_id, data.tecnico);
                seleccionarCatalogo(transportistaCatalogo, () => transportistas, data.transportista_id, data.transportista);

                $('#pl-responsable').val(data.responsable_id || null).trigger('change');

                $('#modal-planificacion-titulo').text('Editar Planificación');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-planificacion')).show();
            }).fail((xhr) => {
                if (window.AppErrores) { window.AppErrores.toast(xhr, 'No se pudo cargar la planificación.'); }
                else { toast('error', 'No se pudo cargar la planificación.'); }
            });
            return;
        }

        limpiarForm();
        precargarVentaActual();
        // Spec 122: los trabajos (y el técnico) de la venta de la página se tildan solos.
        if (cfg.ventaId) { aplicarSugerencias({ ventaIds: [cfg.ventaId] }); }
        if (opciones.fecha && window.AppFecha) {
            window.AppFecha.set($('#pl-fecha'), opciones.fecha);
            window.AppFecha.set($('#pl-fecha-hasta'), opciones.fecha);
        }
        $('#modal-planificacion-titulo').text('Nueva Planificación');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-planificacion')).show();
    }

    // ---- Modo borrador (spec 107 US6): el mismo modal desde Nueva Venta, sin persistir ----
    let borrador = null; // { onConfirmar } mientras el modal está en modo borrador

    function modoBorrador(activo) {
        $('#pl-ventas-wrap').toggle(!activo);
        if (activo) { $('#pl-estado-wrap').hide(); }
        $('#btn-guardar-planificacion').text(activo ? 'Confirmar' : 'Guardar');
    }

    function datosBorrador() {
        const d = payload();
        delete d.estado;
        delete d.venta_ids;
        // Nombres para el resumen del botón en la venta (no viajan al backend).
        d._tecnico = d.tecnico_id ? $('#pl-tecnico option:selected').text() : '';
        d._transportista = d.transportista_id ? $('#pl-transportista option:selected').text() : '';
        d._trabajos = (d.trabajo_ids || []).map((id) => (trabajos.find((x) => String(x.id) === String(id)) || {}).nombre).filter(Boolean);
        return d;
    }

    function validarBorrador(d) {
        const errores = {};
        if (!d.tipo) { errores.tipo = ['Elegí el tipo.']; }
        if (!d.fecha) { errores.fecha = ['Ingresá la fecha desde.']; }
        // Spec 120: mismas reglas que ReglasPlanificacion, para no confirmar algo que el guardado
        // de la venta va a rechazar.
        if (d.fecha && d.fecha_hasta) {
            if (d.fecha_hasta < d.fecha) { errores.fecha_hasta = ['La fecha hasta no puede ser anterior a la fecha desde.']; }
            else if ((new Date(d.fecha_hasta + 'T00:00:00') - new Date(d.fecha + 'T00:00:00')) / 86400000 > 31) {
                errores.fecha_hasta = ['El rango no puede superar los 31 días.'];
            }
        }
        const formatoHora = /^([01]\d|2[0-3]):[0-5]\d$/;
        if (!d.todo_el_dia && !d.hora) { errores.hora = ['Ingresá la hora desde o marcá Todo el día.']; }
        if (d.hora && !formatoHora.test(d.hora)) { errores.hora = ['La hora tiene que ser HH:MM, por ejemplo 09:30.']; }
        if (d.hora_hasta && !formatoHora.test(d.hora_hasta)) { errores.hora_hasta = ['La hora tiene que ser HH:MM, por ejemplo 17:00.']; }
        else if (d.hora_hasta && d.hora && d.hora_hasta <= d.hora) { errores.hora_hasta = ['La hora hasta tiene que ser posterior a la hora desde.']; }
        return errores;
    }

    /**
     * Abre el modal en modo borrador (spec 107 US6, Nueva Venta).
     * - `datos`: lo ya confirmado antes (Editar desde el resumen), o null para empezar en blanco.
     * - `direccionSugerida`: domicilio del cliente elegido en la venta; sólo se usa si la dirección
     *   viene vacía (FR-035).
     * - `errores`: errores 422 del guardado de la venta, sin el prefijo `planificacion.` (FR-036).
     * - `onConfirmar(datos)`: recibe los datos al confirmar; NO hay AJAX (FR-034).
     */
    function abrirBorrador(opciones) {
        opciones = opciones || {};
        inicializarModal();
        // Primero limpiar: vaciar #pl-ventas dispara la regla de dirección (FR-007) y borraría una
        // dirección asignada antes.
        limpiarForm();
        borrador = { onConfirmar: opciones.onConfirmar };
        modoBorrador(true);

        const d = opciones.datos || {};
        if (d.tipo) { $('#pl-tipo').val(d.tipo).trigger('change'); }
        if (d.fecha && window.AppFecha) {
            window.AppFecha.set($('#pl-fecha'), d.fecha);
            window.AppFecha.set($('#pl-fecha-hasta'), d.fecha_hasta || d.fecha);
        }
        if (opciones.datos) { $('#pl-todo-el-dia').prop('checked', !d.hora); }
        $('#pl-hora').val(d.hora || '');
        $('#pl-hora-hasta').val(d.hora_hasta || '');
        actualizarHorasVisibles();
        if (d.trabajo_ids) { seleccionarTrabajos(d.trabajo_ids.map((id) => ({ id: id }))); }
        $('#pl-notas').val(d.notas || '');
        $('#pl-direccion').val(d.direccion || opciones.direccionSugerida || '');
        if (d.tecnico_id && tecnicoCatalogo) { tecnicoCatalogo.render(d.tecnico_id); }
        if (d.transportista_id && transportistaCatalogo) { transportistaCatalogo.render(d.transportista_id); }
        $('#pl-responsable').val(d.responsable_id || null).trigger('change');

        if (opciones.errores) { pintarErrores($('#form-planificacion'), opciones.errores); }

        // Spec 122 (FR-005): sin borrador confirmado, se tildan los trabajos de los productos que ya
        // tiene el detalle de la venta. Con borrador, se respeta lo confirmado.
        if (!opciones.datos && (opciones.productoIds || []).length) {
            aplicarSugerencias({ productoIds: opciones.productoIds });
        }

        $('#modal-planificacion-titulo').text('Agendar instalación / envío');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-planificacion')).show();
    }

    // Confirmación compartida de "Eliminar" y "Cancelar" (10/12/2026: cancelar = eliminar; la
    // planificación cancelada se quita del Calendario en vez de quedar tachada).
    let confirmacionPendiente = null;
    function pedirConfirmacion(id, modo, onOk) {
        confirmacionPendiente = { id, modo, onOk };
        const cancelar = modo === 'cancelar';
        $('#modal-eliminar-planificacion-titulo').text(cancelar ? 'Cancelar planificación' : 'Eliminar planificación');
        $('#modal-eliminar-planificacion-texto').text(cancelar
            ? '¿Confirmás que querés cancelar esta planificación? Se quita del calendario y no se puede deshacer. No afecta las ventas asociadas.'
            : '¿Confirmás que querés eliminar esta planificación? Esta acción no se puede deshacer y no afecta las ventas asociadas.');
        $('#btn-confirmar-eliminar-planificacion').text(cancelar ? 'Sí, cancelar' : 'Eliminar');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-eliminar-planificacion')).show();
    }

    function cambiarEstado(id, estado, onOk) {
        if (estado === 'cancelada') { pedirConfirmacion(id, 'cancelar', onOk); return; }
        enviarEstado(id, estado, onOk);
    }

    function enviarEstado(id, estado, onOk) {
        $.ajax({ url: rutas.base + '/' + id + '/estado', method: 'PATCH', data: { estado } })
            .done((resp) => {
                toast('success', resp.mensaje || 'Estado actualizado.');
                if (typeof onOk === 'function') { onOk(resp); }
            })
            .fail((xhr) => {
                if (window.AppErrores) { window.AppErrores.toast(xhr, 'No se pudo actualizar el estado.'); }
                else { toast('error', 'No se pudo actualizar el estado.'); }
            });
    }

    function eliminar(id, esModalPropio, onOk) {
        $.ajax({ url: rutas.base + '/' + id, method: 'DELETE' })
            .done((resp) => {
                toast('success', resp.mensaje || 'Planificación eliminada.');
                if (esModalPropio) {
                    bootstrap.Modal.getInstance(document.getElementById('modal-eliminar-planificacion'))?.hide();
                }
                if (typeof onOk === 'function') { onOk(resp); }
                if (typeof onGuardadoCb === 'function') { onGuardadoCb(resp); }
            })
            .fail((xhr) => {
                if (window.AppErrores) { window.AppErrores.toast(xhr, 'No se pudo eliminar la planificación.'); }
                else { toast('error', 'No se pudo eliminar la planificación.'); }
            });
    }

    function editar(id, endpoint) {
        return $.ajax({ url: rutas.base + '/' + id, method: 'PUT', data: endpoint });
    }

    // ---- Modal "Ver" de sólo lectura (spec 108): trae `detalle()` (etiquetas ya resueltas,
    // distinto contrato del `show()` que usa el formulario de edición) y lo pinta en tarjetas. ----
    const TIPO_ICONOS = { instalacion: 'fa-tools', envio: 'fa-truck', otro: 'fa-clipboard-list' };
    const TIPO_COLORES = { instalacion: 'bg-primary', envio: 'bg-warning text-dark', otro: 'bg-secondary' };

    function verDetalle(id) {
        $.getJSON(rutas.base + '/' + id + '/detalle').done((d) => {
            $('#vp-tipo-badge').text(d.tipo_label)
                .attr('class', 'badge rounded-pill px-3 py-2 mb-1 ' + (TIPO_COLORES[d.tipo] || 'bg-secondary'));
            $('#vp-titulo').html('<i class="fas ' + (TIPO_ICONOS[d.tipo] || 'fa-clipboard-list') + ' me-2"></i>' + d.tipo_label);

            // Spec 120: rango ("14/12/2026 al 15/12/2026") y horario ("09:00 a 13:00" / "Todo el día").
            $('#vp-fecha').text(d.fecha_ar + ' — ' + (d.horario_ar || 'Todo el día'));

            const trabajosVer = d.trabajos || [];
            $('#vp-trabajos-wrap').toggle(trabajosVer.length > 0);
            $('#vp-trabajos').empty().append(trabajosVer.map((tr) => $('<span>', { class: 'badge bg-light text-dark border me-1 mb-1 fw-normal fs-6' }).text(tr.nombre)));

            const $estado = $('#vp-estado');
            $estado.text(d.estado_label);
            $estado.toggleClass('text-decoration-line-through', d.estado === 'cancelada');

            $('#vp-responsable').text(d.responsable ? d.responsable.nombre : 'Sin responsable');

            const asignado = d.tipo === 'envio' ? d.transportista : d.tecnico;
            const $asignadoWrap = $('#vp-asignado-wrap');
            if (asignado) {
                $asignadoWrap.show();
                $('#vp-asignado-icono').attr('class', 'fs-4 text-primary fas ' + (d.tipo === 'envio' ? 'fa-truck' : 'fa-user-hard-hat'));
                $('#vp-asignado-tipo').text(d.tipo === 'envio' ? 'Transportista' : 'Técnico');
                $('#vp-asignado-nombre').text(asignado.nombre);
                const extra = [asignado.especialidad, asignado.telefono].filter(Boolean).join(' · ');
                $('#vp-asignado-extra').text(extra);
            } else {
                $asignadoWrap.hide();
            }

            $('#vp-direccion-wrap').toggle(!!d.direccion);
            $('#vp-direccion').text(d.direccion || '');

            $('#vp-notas-wrap').toggle(!!d.notas);
            $('#vp-notas').text(d.notas || '');

            const $lista = $('#vp-ventas-lista').empty();
            if (d.ventas && d.ventas.length) {
                $('#vp-sin-ventas').hide();
                d.ventas.forEach((v) => {
                    const $texto = $('<span>').append($('<strong>').text('#' + v.id), document.createTextNode(' — ' + v.cliente));
                    if (v.comprobante) { $texto.append(' ', $('<span>', { class: 'text-muted small' }).text('(' + v.comprobante + ')')); }
                    const $fila = $('<div>', { class: 'list-group-item list-group-item-action d-flex align-items-center gap-2' })
                        .append($('<a>', { href: v.url, target: '_blank', class: 'd-flex justify-content-between align-items-center flex-grow-1 text-reset' })
                            .append($texto)
                            .append($('<span>', { class: 'text-nowrap ms-2' }).text((v.fecha_ar || '') + ' · $ ' + v.total.toLocaleString('es-AR', { minimumFractionDigits: 2 }))));
                    if (v.whatsapp) {
                        $fila.append($('<a>', {
                            href: v.whatsapp.url, target: '_blank', rel: 'noopener', class: 'btn btn-success btn-sm text-nowrap',
                            title: 'Abrir el chat de WhatsApp (' + v.whatsapp.telefono + ')',
                        }).html('<i class="fab fa-whatsapp me-1"></i>WhatsApp'));
                    }
                    $lista.append($fila);
                });
            } else {
                $('#vp-sin-ventas').show();
            }

            $('#vp-metadata').text('Creada el ' + (d.creado_en || '-') + (d.creado_por ? ' por ' + d.creado_por : ''));

            const $accionesVer = $('#vp-acciones-estado').empty();
            accionesEstado(d.tipo, d.estado).forEach((a) => {
                const color = a.estado === 'realizada' ? 'btn-success' : (a.estado === 'cancelada' ? 'btn-outline-warning' : 'btn-outline-secondary');
                $('<button>', { type: 'button', class: 'btn ' + color })
                    .html('<i class="fas ' + a.icono + ' me-1"></i>' + a.texto)
                    .on('click', function () {
                        cambiarEstado(id, a.estado, (resp) => {
                            bootstrap.Modal.getInstance(document.getElementById('modal-ver-planificacion'))?.hide();
                            if (typeof onGuardadoCb === 'function') { onGuardadoCb(resp); }
                        });
                    })
                    .appendTo($accionesVer);
            });

            $('#btn-ver-a-editar').off('click').on('click', function () {
                bootstrap.Modal.getInstance(document.getElementById('modal-ver-planificacion'))?.hide();
                abrirModal({ id: id, onGuardado: onGuardadoCb || undefined });
            });

            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-ver-planificacion')).show();
        }).fail((xhr) => {
            if (window.AppErrores) { window.AppErrores.toast(xhr, 'No se pudo cargar la planificación.'); }
            else { toast('error', 'No se pudo cargar la planificación.'); }
        });
    }

    // ---- Menú flotante Editar/Ver (spec 108): se posiciona en el punto del click y ofrece las
    // dos acciones, en vez de ir directo a edición como antes. Usado por calendario.js. ----
    function abrirMenuEvento(id, x, y, onGuardado, evento) {
        const $menu = $('#menu-evento-planificacion');
        // Acciones rápidas de estado según tipo/estado del evento (vienen en extendedProps).
        $menu.find('.js-menu-estado-item').remove();
        if (evento && evento.tipo) {
            const $items = $('<div>').html('<li><hr class="dropdown-divider"></li>' + itemsEstadoHtml(id, evento.tipo, evento.estado, 'js-menu-estado')).children();
            $items.addClass('js-menu-estado-item');
            $menu.append($items);
            $menu.find('.js-menu-estado').off('click').on('click', function (e) {
                e.preventDefault();
                $menu.hide();
                cambiarEstado(id, $(this).data('estado'), onGuardado);
            });
        }
        // Chat con el cliente: link común a WhatsApp Web / la app (no pasa por la API de Meta).
        $menu.find('.js-menu-whatsapp-item').remove();
        const chats = (evento && evento.whatsapp) || [];
        const $whatsapp = chats.map((c) => $('<li>', { class: 'js-menu-whatsapp-item' }).append(
            $('<a>', { class: 'dropdown-item', href: c.url, target: '_blank', rel: 'noopener', title: c.telefono })
                .append('<i class="fab fa-whatsapp text-success me-2"></i>', document.createTextNode(c.nombre ? 'WhatsApp a ' + c.nombre : 'WhatsApp al cliente'))
                .on('click', () => $menu.hide()),
        ));
        if (!chats.length) {
            $whatsapp.push($('<li>', { class: 'js-menu-whatsapp-item' }).append(
                $('<span>', { class: 'dropdown-item disabled' })
                    .append('<i class="fab fa-whatsapp me-2"></i>', document.createTextNode('Sin teléfono del cliente')),
            ));
        }
        $('#menu-evento-ver').closest('li').after($whatsapp);

        // Se muestra oculto primero para poder medirlo (offsetWidth/Height son 0 con
        // display:none) y así recortar la posición si el click quedó cerca del borde de la
        // pantalla — si no, el menú podía terminar parcialmente fuera de la ventana.
        $menu.css({ position: 'fixed', top: '-9999px', left: '-9999px', display: 'block', zIndex: 3000 });
        const anchoVentana = window.innerWidth;
        const altoVentana = window.innerHeight;
        const anchoMenu = $menu.outerWidth();
        const altoMenu = $menu.outerHeight();
        const left = Math.min(x, anchoVentana - anchoMenu - 8);
        const top = Math.min(y, altoVentana - altoMenu - 8);
        $menu.css({ top: Math.max(8, top) + 'px', left: Math.max(8, left) + 'px' });

        $('#menu-evento-editar').off('click').on('click', function (e) {
            e.preventDefault();
            $menu.hide();
            abrirModal({ id: id, onGuardado: onGuardado });
        });
        $('#menu-evento-ver').off('click').on('click', function (e) {
            e.preventDefault();
            $menu.hide();
            onGuardadoCb = typeof onGuardado === 'function' ? onGuardado : onGuardadoCb;
            verDetalle(id);
        });

        // Cierra al clickear afuera; `setTimeout` para que no se cierre con el mismo click que lo abrió.
        setTimeout(() => {
            $(document).one('click.menuEventoPlanificacion', function (e) {
                if (!$(e.target).closest('#menu-evento-planificacion').length) { $menu.hide(); }
            });
        }, 0);
    }

    // Confirmar Eliminar/Cancelar: enganchado a nivel módulo y no en inicializarModal(), porque el
    // Calendario cancela desde el menú del evento sin haber abierto nunca el modal de edición.
    $(document).on('click', '#btn-confirmar-eliminar-planificacion', function () {
        if (!confirmacionPendiente) { return; }
        const { id, modo, onOk } = confirmacionPendiente;
        confirmacionPendiente = null;
        if (modo === 'cancelar') {
            enviarEstado(id, 'cancelada', (resp) => {
                bootstrap.Modal.getInstance(document.getElementById('modal-eliminar-planificacion'))?.hide();
                if (typeof onOk === 'function') { onOk(resp); }
            });
        } else {
            eliminar(id, true, onOk);
        }
    });

    window.AppPlanificaciones = {
        abrirModal: abrirModal,
        abrirBorrador: abrirBorrador,
        verDetalle: verDetalle,
        abrirMenuEvento: abrirMenuEvento,
        cambiarEstado: cambiarEstado,
        eliminar: eliminar,
        editar: editar, // usado por el calendario para reprogramar arrastrando (spec 108)
        rutas: rutas,
    };

    $(function () {
        const $tabla = $('#tabla-planificaciones');
        if (!$tabla.length || !rutas.data) { return; }

        const ventaId = $tabla.data('venta-id') || cfg.ventaId || null;

        inicializarModal();

        // ---- DataTables server-side ----
        const tabla = $tabla.DataTable({
            processing: true, serverSide: true,
            language: {
                search: 'Buscar:', lengthMenu: 'Mostrar _MENU_ registros',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ planificaciones', infoEmpty: 'Sin planificaciones',
                infoFiltered: '(filtrado de _MAX_ en total)', zeroRecords: 'No se encontraron planificaciones',
                paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' },
                processing: 'Cargando...',
            },
            ajax: { url: rutas.data, data: (d) => $.extend(d, ventaId ? { venta_id: ventaId } : {}) },
            columns: [
                { data: 'id', name: 'id' },
                // Spec 120: rango arriba y horario abajo en chico.
                {
                    data: 'fecha_ar', name: 'fecha',
                    render: (v, t, row) => (t !== 'display' ? v : escapar(v) + '<div class="small text-muted">' + escapar(row.horario_ar || '') + '</div>'),
                },
                // Spec 120: trabajos debajo del tipo, en chico (sin columna nueva).
                {
                    data: 'tipo_label', name: 'tipo',
                    render: (v, t, row) => (t !== 'display' || !(row.trabajos || []).length ? v
                        : escapar(v) + '<div class="small text-muted">' + escapar(row.trabajos.join(', ')) + '</div>'),
                },
                {
                    data: 'estado_label', name: 'estado',
                    render: (v, t, row) => '<span class="badge bg-'
                        + (ESTADO_BADGES[row.estado] || 'secondary') + '-subtle text-'
                        + (ESTADO_BADGES[row.estado] || 'secondary') + '">' + v + '</span>',
                },
                // Asignado (técnico o transportista, según el tipo) arriba y el responsable abajo
                // en chico (05/12/2026: antes sólo mostraba el responsable y una instalación con
                // técnico se veía "-"). No ordenable: combina dos datos distintos.
                { data: null, name: 'responsable.nombre', orderable: false, render: renderAsignado },
                { data: 'direccion', name: 'direccion', render: (v) => v || '-' },
                { data: null, orderable: false, searchable: false, render: renderAcciones },
            ],
            order: [[0, 'desc']],
        });

        // Refresca esta tabla cada vez que se guarda/elimina desde el modal reutilizable, para que
        // el detalle de Venta siga viendo el efecto sin recargar la página.
        onGuardadoCb = function () { tabla.ajax.reload(null, false); };

        function escapar(texto) {
            return $('<div>').text(texto == null ? '' : String(texto)).html();
        }

        function renderAsignado(row) {
            const asignado = row.tipo === 'envio' ? row.transportista
                : (row.tipo === 'instalacion' ? row.tecnico : (row.tecnico || row.transportista));
            const esTransportista = asignado && asignado === row.transportista;
            let html = asignado
                ? '<div class="fw-semibold"><i class="fas ' + (esTransportista ? 'fa-truck' : 'fa-tools') + ' me-1 text-primary"></i>'
                    + escapar(asignado.nombre) + '</div>'
                : '<div class="text-muted">Sin asignar</div>';
            if (row.responsable) {
                html += '<div class="small text-muted">Resp.: ' + escapar(row.responsable.name) + '</div>';
            }
            return html;
        }

        function renderAcciones(row) {
            let html = '<div class="dropdown">'
                + '<button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-display="static">Acciones</button>'
                + '<ul class="dropdown-menu dropdown-menu-end">'
                + '<li><a class="dropdown-item js-ver-planificacion" href="#" data-id="' + row.id + '"><i class="fas fa-eye me-1"></i>Ver</a></li>'
                + '<li><a class="dropdown-item js-editar-planificacion" href="#" data-id="' + row.id + '"><i class="fas fa-pencil-alt me-1"></i>Editar</a></li>';
            html += '<li><hr class="dropdown-divider"></li>' + itemsEstadoHtml(row.id, row.tipo, row.estado, 'js-estado-planificacion');
            html += '<li><hr class="dropdown-divider"></li>'
                + '<li><a class="dropdown-item text-danger js-eliminar-planificacion" href="#" data-id="' + row.id + '">Eliminar</a></li>'
                + '</ul></div>';
            return html;
        }

        $('#btn-nueva-planificacion').on('click', function () {
            abrirModal({});
        });

        $(document).on('click', '.js-editar-planificacion', function (e) {
            e.preventDefault();
            abrirModal({ id: $(this).data('id') });
        });

        $(document).on('click', '.js-ver-planificacion', function (e) {
            e.preventDefault();
            verDetalle($(this).data('id'));
        });

        $(document).on('click', '.js-estado-planificacion', function (e) {
            e.preventDefault();
            cambiarEstado($(this).data('id'), $(this).data('estado'), () => tabla.ajax.reload(null, false));
        });
    });
})();
