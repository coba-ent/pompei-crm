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
        if (estado !== 'pendiente') {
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
            opts.$select.append(new Option(opts.textoCrear, '__nuevo__', false, false));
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
                        opts.render(id);
                    } else {
                        lista.push({ id: item.id, nombre: item.nombre });
                        lista.sort((a, b) => a.nombre.localeCompare(b.nombre));
                        opts.render(item.id);
                    }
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
                    lista.length; // no-op, ya filtrado abajo por referencia
                    if (opts.singularKey === 'tecnico') { tecnicos = lista; } else { transportistas = lista; }
                    opts.render('');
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

        $.getJSON(rutas.tecnicosOpciones).done((resp) => {
            tecnicos = (resp.data || []).slice();
            tecnicoCatalogo.render($('#pl-tecnico').val());
        });
        $.getJSON(rutas.transportistasOpciones).done((resp) => {
            transportistas = (resp.data || []).slice();
            transportistaCatalogo.render($('#pl-transportista').val());
        });

        const $modal = $('#modal-planificacion');

        initSelect2($('#pl-responsable'), {
            dropdownParent: $modal, placeholder: 'Sin responsable', allowClear: true,
            data: [{ id: '', text: '' }].concat((cfg.usuarios || []).map((u) => ({ id: u.id, text: u.name }))),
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
        $('#pl-ventas').on('select2:select', function () {
            setTimeout(() => $('#pl-ventas').select2('open'), 0);
        });
        $('#pl-hora').on('blur', function () { $(this).val(normalizarHora($(this).val())); });

        function actualizarTipoVisible() {
            const tipo = $('#pl-tipo').val();
            $('#pl-tecnico-wrap').toggle(tipo !== 'envio');
            $('#pl-transportista-wrap').toggle(tipo !== 'instalacion');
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

        let idAEliminar = null;
        $(document).on('click', '.js-eliminar-planificacion', function (e) {
            e.preventDefault();
            idAEliminar = $(this).data('id');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-eliminar-planificacion')).show();
        });
        $('#btn-confirmar-eliminar-planificacion').on('click', function () {
            if (!idAEliminar) { return; }
            eliminar(idAEliminar, true);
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
        return {
            tipo: $('#pl-tipo').val(),
            fecha: window.AppFecha ? window.AppFecha.get($('#pl-fecha')) : $('#pl-fecha').val(),
            hora: normalizarHora($('#pl-hora').val()) || null,
            estado: $('#pl-id').val() ? $('#pl-estado').val() : undefined,
            direccion: $('#pl-direccion').val() || null,
            notas: $('#pl-notas').val() || null,
            tecnico_id: $('#pl-tecnico').val() || null,
            transportista_id: $('#pl-transportista').val() || null,
            responsable_id: $('#pl-responsable').val() || null,
            venta_ids: $('#pl-ventas').val() || [],
        };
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
        if (window.AppFecha) { window.AppFecha.set($('#pl-fecha'), window.AppFecha.hoy()); }
        $('#pl-hora').val('');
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
                if (window.AppFecha) { window.AppFecha.set($('#pl-fecha'), data.fecha); }
                $('#pl-hora').val(data.hora || '');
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
        if (opciones.fecha && window.AppFecha) { window.AppFecha.set($('#pl-fecha'), opciones.fecha); }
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
        return d;
    }

    function validarBorrador(d) {
        const errores = {};
        if (!d.tipo) { errores.tipo = ['Elegí el tipo.']; }
        if (!d.fecha) { errores.fecha = ['Ingresá la fecha.']; }
        if (d.hora && !/^([01]\d|2[0-3]):[0-5]\d$/.test(d.hora)) { errores.hora = ['La hora tiene que ser HH:MM, por ejemplo 09:30.']; }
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
        if (d.fecha && window.AppFecha) { window.AppFecha.set($('#pl-fecha'), d.fecha); }
        $('#pl-hora').val(d.hora || '');
        $('#pl-notas').val(d.notas || '');
        $('#pl-direccion').val(d.direccion || opciones.direccionSugerida || '');
        if (d.tecnico_id && tecnicoCatalogo) { tecnicoCatalogo.render(d.tecnico_id); }
        if (d.transportista_id && transportistaCatalogo) { transportistaCatalogo.render(d.transportista_id); }
        $('#pl-responsable').val(d.responsable_id || null).trigger('change');

        if (opciones.errores) { pintarErrores($('#form-planificacion'), opciones.errores); }

        $('#modal-planificacion-titulo').text('Agendar instalación / envío');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-planificacion')).show();
    }

    function cambiarEstado(id, estado, onOk) {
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

            $('#vp-fecha').text(d.fecha_ar + (d.hora ? ' — ' + d.hora : ' — todo el día'));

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
                    $lista.append(
                        $('<a>', { href: v.url, target: '_blank', class: 'list-group-item list-group-item-action d-flex justify-content-between align-items-center' })
                            .append($('<span>').html('<strong>#' + v.id + '</strong> — ' + v.cliente + (v.comprobante ? ' <span class="text-muted small">(' + v.comprobante + ')</span>' : '')))
                            .append($('<span>', { class: 'text-nowrap ms-2' }).text((v.fecha_ar || '') + ' · $ ' + v.total.toLocaleString('es-AR', { minimumFractionDigits: 2 }))),
                    );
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
                { data: 'fecha_ar', name: 'fecha', render: (v, t, row) => v + (row.hora ? ' ' + row.hora : '') },
                { data: 'tipo_label', name: 'tipo' },
                {
                    data: 'estado_label', name: 'estado',
                    render: (v, t, row) => '<span class="badge bg-'
                        + (ESTADO_BADGES[row.estado] || 'secondary') + '-subtle text-'
                        + (ESTADO_BADGES[row.estado] || 'secondary') + '">' + v + '</span>',
                },
                // Asignado (técnico o transportista, según el tipo) arriba y el responsable abajo
                // en chico (05/12/2026: antes sólo mostraba el responsable y una instalación con
                // técnico se veía "-"). No ordenable: combina dos datos distintos.
                { data: null, name: 'responsable.name', orderable: false, render: renderAsignado },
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
