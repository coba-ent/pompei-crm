/**
 * Spec 117 — Configuración & Ajustes → WhatsApp.
 *
 * Estado de la conexión, credenciales (modal), webhook, registrar número, plantillas, asignación de
 * plantilla por uso, mensaje de prueba e historial de envíos. Todo por AJAX + Toastr, sin recargar.
 * El servidor nunca devuelve el token ni el App Secret: sólo su máscara.
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    const cfg = window.WhatsappConfig;
    if (!$ || !cfg) {
        return;
    }
    const rutas = cfg.rutas;

    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) {
            window.toastr[tipo](mensaje);
        }
    }

    function falla(xhr, porDefecto) {
        if (window.AppErrores) {
            window.AppErrores.toast(xhr, porDefecto);
        } else {
            toast('error', (xhr.responseJSON && (xhr.responseJSON.mensaje || xhr.responseJSON.message)) || porDefecto);
        }
    }

    function esc(texto) {
        return $('<div>').text(texto == null ? '' : String(texto)).html();
    }

    function modal(id) {
        return window.bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
    }

    function conSpinner($btn, promesa) {
        const html = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>' + html);
        return promesa.always(function () { $btn.prop('disabled', false).html(html); });
    }

    // ------------------------------------------------------------------ estado

    let estado = null;

    function pintarEstado(e) {
        estado = e;
        $('#wa-estado-badge').attr('class', 'badge bg-' + e.estado_badge).text(e.estado_etiqueta);
        $('#wa-ultimo-error').toggleClass('d-none', !(e.estado === 'caida' && e.ultimo_error)).text(e.ultimo_error || '');

        const calidades = { GREEN: 'Alta (verde)', YELLOW: 'Media (amarilla)', RED: 'Baja (roja)', NA: 'Sin datos todavía', UNKNOWN: 'Sin datos todavía' };
        const limites = { TIER_250: '250 clientes por día', TIER_1K: '1.000 clientes por día', TIER_2K: '2.000 clientes por día', TIER_10K: '10.000 clientes por día', TIER_100K: '100.000 clientes por día', TIER_UNLIMITED: 'Ilimitado' };
        const nombres = { APPROVED: 'aprobado', AVAILABLE_WITHOUT_REVIEW: 'disponible', PENDING_REVIEW: 'en revisión', DECLINED: 'rechazado', EXPIRED: 'vencido', NONE: 'sin nombre: no se puede usar' };

        $('#wa-numero').text(e.numero_visible || '—');
        $('#wa-nombre').text(e.nombre_visible ? e.nombre_visible + (e.estado_nombre ? ' (' + (nombres[e.estado_nombre] || e.estado_nombre) + ')' : '') : '—');
        $('#wa-estado-numero').text(e.estado_numero || '—');
        $('#wa-calidad').text(e.calidad ? (calidades[e.calidad] || e.calidad) : '—');
        $('#wa-limite').text(e.limite_mensajeria ? (limites[e.limite_mensajeria] || e.limite_mensajeria) : '—');
        $('#wa-verificada').text(e.verificada_en || '—');
        $('#wa-ultimo-webhook').text(e.ultimo_webhook_en || 'nunca');
        $('#wa-webhook-url').val(e.webhook.url);
        $('#wa-verify-token').val(e.webhook.verify_token);
    }

    function cargarEstado() {
        return $.get(rutas.estado).done(pintarEstado);
    }

    $('#wa-btn-credenciales').on('click', function () {
        const $f = $('#wa-form-credenciales');
        const c = (estado && estado.credenciales) || {};
        $f.find('[name=phone_number_id]').val(c.phone_number_id || '');
        $f.find('[name=waba_id]').val(c.waba_id || '');
        $f.find('[name=app_id]').val(c.app_id || '');
        $f.find('[name=version_api]').val(c.version_api || 'v23.0');
        $f.find('[name=app_secret]').val('').attr('placeholder', c.app_secret_mascara || '');
        $f.find('[name=access_token]').val('').attr('placeholder', c.access_token_mascara || '');
        $('#wa-app-secret-ayuda').toggle(!!c.app_secret_mascara);
        $('#wa-token-ayuda').toggle(!!c.access_token_mascara);
        modal('wa-modal-credenciales').show();
    });

    $('#wa-form-credenciales').on('submit', function (ev) {
        ev.preventDefault();
        const $btn = $(this).find('[type=submit]');
        conSpinner($btn, $.ajax({ url: rutas.guardar, method: 'PUT', data: $(this).serialize() }))
            .done(function (r) {
                modal('wa-modal-credenciales').hide();
                pintarEstado(r.estado);
                toast('success', r.mensaje);
            })
            .fail(function (xhr) { falla(xhr, 'No se pudo guardar la configuración.'); });
    });

    $('#wa-btn-probar').on('click', function () {
        conSpinner($(this), $.post(rutas.probar))
            .done(function (r) {
                if (r.estado) { pintarEstado(r.estado); }
                toast(r.ok ? 'success' : 'error', r.mensaje);
            })
            .fail(function (xhr) { falla(xhr, 'No se pudo probar la conexión.'); });
    });

    $('#wa-btn-regenerar').on('click', function () {
        conSpinner($(this), $.post(rutas.regenerar))
            .done(function (r) {
                $('#wa-verify-token').val(r.verify_token);
                toast('warning', r.mensaje);
            })
            .fail(function (xhr) { falla(xhr, 'No se pudo regenerar el token.'); });
    });

    $(document).on('click', '.js-wa-copiar', function () {
        const valor = $($(this).data('copiar')).val();
        if (navigator.clipboard) {
            navigator.clipboard.writeText(valor).then(function () { toast('info', 'Copiado.'); });
        }
    });

    $('#wa-btn-registrar').on('click', function () {
        $('#wa-form-registrar')[0].reset();
        modal('wa-modal-registrar').show();
    });

    $('#wa-form-registrar').on('submit', function (ev) {
        ev.preventDefault();
        const $btn = $(this).find('[type=submit]');
        conSpinner($btn, $.post(rutas.registrar, $(this).serialize()))
            .done(function (r) {
                toast(r.ok ? 'success' : 'error', r.mensaje);
                if (r.ok) { modal('wa-modal-registrar').hide(); }
            })
            .fail(function (xhr) { falla(xhr, 'No se pudo registrar el número.'); });
    });

    // ------------------------------------------------------------------ plantillas

    let plantillas = [];

    function cargarPlantillas() {
        return $.get(rutas.plantillas).done(function (r) {
            plantillas = r.plantillas || [];
            $('#wa-plantillas-sincronizadas').text(r.sincronizadas_en || 'nunca');

            const $tbody = $('#wa-plantillas').empty();
            if (!plantillas.length) {
                $tbody.append('<tr><td colspan="6" class="text-muted">Sin plantillas. Sincronizá para traerlas de Meta.</td></tr>');
            }
            plantillas.forEach(function (p) {
                const colorEstado = p.aprobada ? 'success' : (p.estado === 'REJECTED' || p.estado === 'DISABLED' || p.estado === 'ELIMINADA' ? 'danger' : 'warning');
                const categoria = esc(p.categoria) + (p.es_marketing ? ' <span class="badge bg-warning text-dark" title="Meta cobra más cada envío de marketing">más cara</span>' : '');
                $tbody.append(
                    '<tr>' +
                    '<td><span title="' + esc(p.cuerpo) + '">' + esc(p.nombre) + '</span></td>' +
                    '<td>' + esc(p.idioma) + '</td>' +
                    '<td>' + categoria + '</td>' +
                    '<td>' + (p.con_documento ? '<i class="far fa-file-pdf text-danger me-1"></i>PDF' : esc(p.tipo_encabezado || '—')) + '</td>' +
                    '<td>' + (p.variables.length ? p.variables.map(function (v) { return '{{' + esc(v) + '}}'; }).join(' ') : '—') + '</td>' +
                    '<td><span class="badge bg-' + colorEstado + '">' + esc(p.estado_etiqueta) + '</span>' +
                    (p.motivo_rechazo ? '<div class="small text-danger">' + esc(p.motivo_rechazo) + '</div>' : '') + '</td>' +
                    '</tr>'
                );
            });

            const $sug = $('#wa-sugeridas').empty();
            (r.sugeridas || []).forEach(function (s) {
                if (!s.existe) {
                    $sug.append('<button type="button" class="btn btn-sm btn-outline-success js-wa-sugerida" data-uso="' + esc(s.uso) + '">' +
                        '<i class="fas fa-magic me-1"></i>Crear plantilla sugerida: ' + esc(s.etiqueta) + '</button>');
                }
            });
        });
    }

    $('#wa-btn-sincronizar').on('click', function () {
        conSpinner($(this), $.post(rutas.sincronizar))
            .done(function (r) {
                toast(r.ok ? 'success' : 'error', r.mensaje);
                cargarPlantillas();
                cargarUsos();
            })
            .fail(function (xhr) { falla(xhr, 'No se pudieron sincronizar las plantillas.'); });
    });

    $(document).on('click', '.js-wa-sugerida', function () {
        conSpinner($(this), $.post(rutas.sugeridaBase + '/' + $(this).data('uso')))
            .done(function (r) {
                toast(r.ok ? 'success' : 'error', r.mensaje);
                cargarPlantillas();
                cargarUsos();
            })
            .fail(function (xhr) { falla(xhr, 'No se pudo crear la plantilla.'); });
    });

    // ------------------------------------------------------------------ usos

    let usos = [];

    function cargarUsos() {
        return $.get(rutas.usos).done(function (r) {
            usos = r.usos || [];
            const $cont = $('#wa-usos').empty();
            usos.forEach(function (u) {
                const p = u.plantilla;
                $cont.append(
                    '<div class="col-md-6"><div class="border rounded p-3 h-100">' +
                    '<div class="d-flex justify-content-between align-items-start mb-2">' +
                    '<strong>' + esc(u.etiqueta) + '</strong>' +
                    (u.listo ? '<span class="badge bg-success">Listo</span>' : '<span class="badge bg-warning text-dark">Falta configurar</span>') +
                    '</div>' +
                    '<div class="small mb-1">Plantilla: ' + (p ? esc(p.nombre) + ' (' + esc(p.idioma) + ')' : '<span class="text-muted">sin asignar</span>') + '</div>' +
                    (p && p.es_marketing && !u.marketing_esperado ? '<div class="small text-warning mb-1"><i class="fas fa-exclamation-triangle me-1"></i>Meta la clasificó como marketing: cada envío cuesta más.</div>' : '') +
                    (u.motivo ? '<div class="small text-danger mb-1">' + esc(u.motivo) + '</div>' : '') +
                    (u.vista_previa ? '<div class="small bg-light border rounded p-2 mb-2">' + esc(u.vista_previa) + '</div>' : '') +
                    '<button type="button" class="btn btn-sm btn-outline-primary js-wa-asignar" data-uso="' + esc(u.uso) + '">Asignar plantilla</button>' +
                    '</div></div>'
                );
            });
        });
    }

    const $selPlantillaUso = $('#wa-uso-plantilla');
    $selPlantillaUso.select2({ width: '100%', dropdownParent: $('#wa-modal-uso'), placeholder: 'Elegí una plantilla', allowClear: true });

    function pintarVariablesUso(uso, plantillaId, mapa) {
        const p = plantillas.find(function (x) { return String(x.id) === String(plantillaId); });
        const $vars = $('#wa-uso-variables').empty();
        $('#wa-uso-cuerpo').toggleClass('d-none', !p).text(p ? p.cuerpo : '');
        if (!p) { return; }
        if (!p.variables.length) {
            $vars.append('<p class="small text-muted mb-0">Esta plantilla no tiene variables.</p>');
            return;
        }
        p.variables.forEach(function (v) {
            const id = 'wa-var-' + v;
            const opciones = uso.datos.map(function (d) {
                return '<option value="' + esc(d.clave) + '">' + esc(d.etiqueta) + '</option>';
            }).join('');
            $vars.append(
                '<div class="row g-2 align-items-center mb-2">' +
                '<label class="col-sm-3 col-form-label col-form-label-sm" for="' + id + '">{{' + esc(v) + '}}</label>' +
                '<div class="col-sm-9"><select class="form-select form-select-sm js-wa-var" id="' + id + '" data-variable="' + esc(v) + '" style="width:100%"><option value=""></option>' + opciones + '</select></div>' +
                '</div>'
            );
            const $s = $('#' + id);
            $s.select2({ width: '100%', dropdownParent: $('#wa-modal-uso'), placeholder: 'Elegí el dato' });
            if (mapa && mapa[v]) { $s.val(mapa[v]).trigger('change.select2'); }
        });
    }

    $(document).on('click', '.js-wa-asignar', function () {
        const uso = usos.find(function (u) { return u.uso === $(this).data('uso'); }.bind(this));
        if (!uso) { return; }
        $('#wa-form-uso [name=uso]').val(uso.uso);
        $('#wa-uso-titulo').text(uso.etiqueta);

        const aptas = plantillas.filter(function (p) { return p.aprobada && (!uso.requiere_documento || p.con_documento); });
        $selPlantillaUso.empty().append('<option value=""></option>');
        aptas.forEach(function (p) {
            $selPlantillaUso.append('<option value="' + p.id + '">' + esc(p.nombre + ' (' + p.idioma + ')') + '</option>');
        });
        if (!aptas.length) {
            toast('info', 'No hay plantillas aprobadas con PDF. Creá la sugerida o sincronizá.');
        }
        $selPlantillaUso.val(uso.plantilla_id && aptas.some(function (p) { return p.id === uso.plantilla_id; }) ? uso.plantilla_id : '').trigger('change.select2');
        pintarVariablesUso(uso, $selPlantillaUso.val(), uso.mapa_variables);
        $selPlantillaUso.off('change.wa').on('change.wa', function () { pintarVariablesUso(uso, $(this).val(), uso.mapa_variables); });
        modal('wa-modal-uso').show();
    });

    $('#wa-form-uso').on('submit', function (ev) {
        ev.preventDefault();
        const mapa = {};
        $('.js-wa-var').each(function () { mapa[$(this).data('variable')] = $(this).val(); });
        const uso = $(this).find('[name=uso]').val();
        conSpinner($(this).find('[type=submit]'), $.ajax({
            url: rutas.usoBase + '/' + uso,
            method: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify({ plantilla_id: $selPlantillaUso.val(), mapa_variables: mapa }),
        }))
            .done(function (r) {
                modal('wa-modal-uso').hide();
                toast('success', r.mensaje);
                cargarUsos();
            })
            .fail(function (xhr) { falla(xhr, 'No se pudo asignar la plantilla.'); });
    });

    // ------------------------------------------------------------------ mensaje de prueba

    const $selPrueba = $('#wa-prueba-plantilla');
    $selPrueba.select2({ width: '100%', dropdownParent: $('#wa-modal-prueba'), placeholder: 'Elegí una plantilla' });

    $('#wa-btn-prueba').on('click', function () {
        $selPrueba.empty().append('<option value=""></option>');
        plantillas.filter(function (p) { return p.aprobada; }).forEach(function (p) {
            $selPrueba.append('<option value="' + p.id + '">' + esc(p.nombre + ' (' + p.idioma + ')') + '</option>');
        });
        $selPrueba.val('').trigger('change.select2');
        $('#wa-form-prueba [name=telefono]').val('');
        modal('wa-modal-prueba').show();
    });

    $('#wa-form-prueba').on('submit', function (ev) {
        ev.preventDefault();
        conSpinner($(this).find('[type=submit]'), $.post(rutas.prueba, $(this).serialize()))
            .done(function (r) {
                toast(r.ok ? 'success' : 'error', r.mensaje);
                if (r.ok) { modal('wa-modal-prueba').hide(); }
                if (tabla) { tabla.ajax.reload(null, false); }
            })
            .fail(function (xhr) { falla(xhr, 'No se pudo enviar el mensaje de prueba.'); });
    });

    // ------------------------------------------------------------------ historial

    let tabla = null;

    function iniciarHistorial() {
        if (tabla || !$.fn.DataTable) { return; }
        tabla = $('#wa-tabla-historial').DataTable({
            processing: true,
            serverSide: true,
            responsive: true,
            order: [[0, 'desc']],
            language: {
                search: 'Buscar:',
                lengthMenu: 'Mostrar _MENU_ registros',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ envíos',
                infoEmpty: 'Sin envíos',
                infoFiltered: '(filtrado de _MAX_ en total)',
                zeroRecords: 'No se encontraron envíos',
                paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' },
                processing: 'Cargando...',
            },
            ajax: {
                url: rutas.historial,
                type: 'POST',
                data: function (d) {
                    d.estado = $('#wa-filtro-estado').val();
                    d.desde = window.AppFecha ? window.AppFecha.get($('#wa-filtro-desde')) : '';
                    d.hasta = window.AppFecha ? window.AppFecha.get($('#wa-filtro-hasta')) : '';
                },
            },
            columns: [
                { data: 'created_at', name: 'created_at' },
                { data: 'documento', name: 'documento' },
                { data: 'cliente_nombre', name: 'cliente_nombre', orderable: false },
                { data: 'telefono', name: 'telefono' },
                { data: 'plantilla_nombre', name: 'plantilla_nombre', orderable: false, searchable: false },
                { data: 'usuario_nombre', name: 'usuario_nombre', orderable: false, searchable: false },
                { data: 'estado_html', name: 'estado', searchable: false },
                { data: 'error_mensaje', name: 'error_mensaje', orderable: false, defaultContent: '' },
            ],
            stateSave: true,
            colReorder: true,
            buttons: [{ extend: 'colvis', text: '<i class="fas fa-table-columns"></i>', className: 'btn btn-outline-secondary btn-sm' }],
        });
        $('#wa-tabla-historial').one('init.dt', function () {
            tabla.buttons().container().appendTo('#wa-dt-buttons');
        });
    }

    $('#wa-filtro-estado, #wa-filtro-desde, #wa-filtro-hasta').on('change', function () {
        if (tabla) { tabla.ajax.reload(); }
    });

    // ------------------------------------------------------------------ arranque

    let iniciado = false;
    function iniciar() {
        if (iniciado) { return; }
        iniciado = true;
        cargarEstado();
        $.when(cargarPlantillas()).always(cargarUsos);
        iniciarHistorial();
    }

    $(function () {
        // Se carga al abrir la pestaña (no en cada visita a Configuración).
        $('#tab-whatsapp-btn').on('shown.bs.tab', function () {
            iniciar();
            if (tabla) { tabla.columns.adjust().responsive.recalc(); }
        });
        if ($('#tab-whatsapp').hasClass('active')) { iniciar(); }
    });
})();
