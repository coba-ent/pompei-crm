/**
 * Spec 118 — modal compartido "Programar seguimiento" de un presupuesto y la tarjeta "Seguimiento por
 * WhatsApp" del detalle del presupuesto.
 *
 * Cualquier elemento `.js-seguimiento-programar[data-id]` abre el modal. Si el presupuesto ya tiene un
 * seguimiento programado, el modal no ofrece otro: ofrece cambiarle la fecha o cancelarlo (FR-011).
 * Fechas: `data-fecha-ar` + `AppFecha` (CLAUDE.md #6); hacia el backend viajan en ISO.
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    const cfg = window.SeguimientoProgramar;
    if (!$ || !cfg) {
        return;
    }

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

    let actual = null; // id del presupuesto
    let contexto = null;
    let enviando = false;

    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) {
            window.toastr[tipo](mensaje);
        }
    }

    function falla(xhr, porDefecto) {
        if (window.AppErrores) {
            window.AppErrores.toast(xhr, porDefecto);
        } else {
            toast('error', (xhr.responseJSON && xhr.responseJSON.mensaje) || porDefecto);
        }
    }

    function esc(texto) {
        return $('<div>').text(texto == null ? '' : String(texto)).html();
    }

    function modal() {
        return window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-seguimiento-programar'));
    }

    function fechaHora($dia, $hora) {
        const iso = window.AppFecha ? window.AppFecha.get($dia) : $dia.val();
        const hora = $hora.val() || '10:00';
        return iso ? iso + 'T' + hora : '';
    }

    function mananaIso() {
        const hoy = window.AppFecha ? window.AppFecha.hoy() : new Date().toISOString().slice(0, 10);
        const d = new Date(hoy + 'T12:00:00');
        d.setDate(d.getDate() + 1);
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    function nacional(e164) {
        return e164 && e164.indexOf('+549') === 0 ? e164.slice(4) : (e164 || '');
    }

    function pintarCuerpo() {
        const v = contexto && contexto.vista_previa;
        if (!v) {
            return;
        }
        if (!v.cuerpo_con_marca) {
            $('#seg-prog-cuerpo').text(v.cuerpo);
            return;
        }
        const nombre = $.trim($('#seg-prog-nombre').val()).replace(/\s+/g, ' ') || v.nombre_reemplazo || 'cliente';
        $('#seg-prog-cuerpo').text(v.cuerpo_con_marca.split(v.marca_nombre).join(nombre));
    }

    function reiniciar() {
        contexto = null;
        $('#seg-prog-cargando').removeClass('d-none');
        $('#seg-prog-aviso, #seg-prog-existente, #seg-prog-form, #seg-prog-btn, #seg-prog-nombre-cont, #seg-prog-fecha-cont').addClass('d-none');
        $('#seg-prog-documento, #seg-prog-archivo, #seg-prog-cuerpo').text('');
        $('#seg-prog-telefono, #seg-prog-nombre').val('');
        $('#seg-prog-7d').prop('checked', true);
    }

    function pintar(c) {
        contexto = c;
        $('#seg-prog-cargando').addClass('d-none');
        $('#seg-prog-documento').text(c.documento.replace(' (seguimiento)', '') + (c.cliente ? ' — ' + c.cliente : ''));

        if (c.programado) {
            const p = c.programado;
            $('#seg-prog-existente').removeClass('d-none');
            $('#seg-prog-existente-fecha').text(p.programado_para + (p.sale_el ? ' (sale el ' + p.sale_el + ')' : ''));
            $('#seg-prog-existente-tel').text(p.telefono || 'teléfono del cliente');
            $('#seg-prog-existente-quien').text('— ' + p.origen_etiqueta + ', ' + p.creado_por);
            const iso = (p.programado_para_iso || '').split('T');
            if (window.AppFecha) {
                window.AppFecha.set($('#seg-prog-existente-dia'), iso[0] || mananaIso());
            }
            $('#seg-prog-existente-hora').val(iso[1] || '10:00');
            $('#seg-prog-existente').data('id', p.id);
            return;
        }

        if (!c.puede_programar || !c.listo) {
            $('#seg-prog-aviso').removeClass('d-none').text(c.motivo_no_puede || c.motivo || 'No se puede programar el seguimiento.');
            if (!c.puede_programar) {
                return;
            }
        }

        $('#seg-prog-form').removeClass('d-none');
        $('#seg-prog-btn').removeClass('d-none').prop('disabled', false);
        if (window.AppFecha) {
            window.AppFecha.set($('#seg-prog-dia'), mananaIso());
        }

        const $lista = $('#seg-prog-telefonos').empty();
        (c.telefonos || []).forEach(function (t) {
            const $item = $('<button type="button" class="list-group-item list-group-item-action py-1 small"></button>')
                .prop('disabled', !t.e164)
                .html('<strong>' + esc(t.origen) + ':</strong> ' + esc(t.valor_original) +
                    (t.e164 ? ' <span class="text-muted">→ ' + esc(t.e164) + '</span>' : ' <span class="text-muted">(no se pudo interpretar)</span>'));
            $item.on('click', function () {
                $('#seg-prog-telefono').val(nacional(t.e164));
                $lista.find('.list-group-item').removeClass('active');
                $item.addClass('active');
            });
            $lista.append($item);
        });
        if (!(c.telefonos || []).length) {
            $lista.append('<div class="small text-muted mb-1">El cliente no tiene teléfonos cargados: escribí el número.</div>');
        }
        $('#seg-prog-telefono').val(nacional(c.telefono_propuesto));

        $('#seg-prog-archivo-cont').toggleClass('d-none', !(c.vista_previa && c.vista_previa.archivo_nombre));
        if (c.vista_previa) {
            $('#seg-prog-archivo').text(c.vista_previa.archivo_nombre || '');
            $('#seg-prog-nombre-cont').toggleClass('d-none', !c.vista_previa.cuerpo_con_marca);
            $('#seg-prog-nombre').val(c.vista_previa.nombre_saludo || '');
            pintarCuerpo();
        } else {
            $('#seg-prog-cuerpo').text('La vista previa aparece cuando la plantilla de "Seguimiento de presupuesto" esté aprobada y asignada. Igual podés programarlo: sale cuando esté lista.');
        }
    }

    function abrir(id) {
        actual = id;
        reiniciar();
        modal().show();
        $.get(cfg.base + '/presupuesto/' + id)
            .done(pintar)
            .fail(function (xhr) {
                modal().hide();
                falla(xhr, 'No se pudo preparar el seguimiento.');
            });
    }

    // ------------------------------------------------------------ tarjeta del detalle

    function pintarTarjeta() {
        const $card = $('#seg-presupuesto-card');
        if (!$card.length) {
            return;
        }
        $.get(cfg.base + '/presupuesto/' + $card.data('id')).done(function (c) {
            const filas = (c.seguimientos || []);
            if (!filas.length) {
                $card.addClass('d-none');
                return;
            }
            let html = '<div class="table-responsive"><table class="table table-sm mb-0"><thead class="table-light"><tr>' +
                '<th>Programado para</th><th>Teléfono</th><th>Origen</th><th>Estado</th><th>Respuesta</th><th></th></tr></thead><tbody>';
            filas.forEach(function (s) {
                html += '<tr><td>' + esc(s.programado_para) + (s.sale_el ? '<div class="small text-muted">sale el ' + esc(s.sale_el) + '</div>' : '') + '</td>' +
                    '<td>' + esc(s.telefono || '—') + '</td>' +
                    '<td>' + esc(s.origen_etiqueta) + '<div class="small text-muted">' + esc(s.creado_por) + '</div></td>' +
                    '<td><span class="badge bg-' + esc(s.estado_badge) + '">' + esc(s.estado_etiqueta) + '</span>' +
                    (s.motivo ? '<div class="small text-muted">' + esc(s.motivo) + '</div>' : '') + '</td>' +
                    '<td class="small">' + esc(s.respuesta || '') + '</td>' +
                    '<td class="text-end">' + (s.puede_cancelar
                        ? '<button type="button" class="btn btn-xs btn-sm btn-outline-primary js-seguimiento-programar" data-id="' + esc(actualTarjeta()) + '">Cambiar fecha</button>'
                        : '') + '</td></tr>';
            });
            html += '</tbody></table></div>';
            $('#seg-presupuesto-cuerpo').html(html);
            $card.removeClass('d-none');
        });
    }

    function actualTarjeta() {
        return $('#seg-presupuesto-card').data('id');
    }

    // ------------------------------------------------------------ eventos

    $(document).on('click', '.js-seguimiento-programar', function (ev) {
        ev.preventDefault();
        abrir($(this).data('id'));
    });

    $(document).on('change', 'input[name="seg-prog-cuando"]', function () {
        $('#seg-prog-fecha-cont').toggleClass('d-none', $(this).val() !== 'fecha');
    });

    $(document).on('input', '#seg-prog-nombre', pintarCuerpo);

    $(document).on('click', '#seg-prog-btn', function () {
        if (enviando || !actual) {
            return;
        }
        const cuando = $('input[name="seg-prog-cuando"]:checked').val();
        const telefono = $.trim($('#seg-prog-telefono').val());
        if (telefono.replace(/\D/g, '').length < 10) {
            toast('warning', 'Escribí el código de área sin 0 y el número sin 15, por ejemplo 249 401-5745.');
            return;
        }
        const datos = { cuando: cuando, telefono: telefono, nombre_saludo: $.trim($('#seg-prog-nombre').val()) };
        if (cuando === 'fecha') {
            datos.fecha_hora = fechaHora($('#seg-prog-dia'), $('#seg-prog-hora'));
            if (!datos.fecha_hora) {
                toast('warning', 'Elegí la fecha del seguimiento.');
                return;
            }
        }

        enviando = true;
        const $btn = $(this).prop('disabled', true);
        $.post(cfg.base + '/presupuesto/' + actual, datos)
            .done(function (r) {
                toast('success', r.mensaje);
                modal().hide();
                pintarTarjeta();
            })
            .fail(function (xhr) {
                if (xhr.status === 409 && xhr.responseJSON) {
                    toast('warning', xhr.responseJSON.mensaje);
                    reiniciar();
                    $.get(cfg.base + '/presupuesto/' + actual).done(pintar);
                    return;
                }
                falla(xhr, 'No se pudo programar el seguimiento.');
            })
            .always(function () {
                enviando = false;
                $btn.prop('disabled', false);
            });
    });

    $(document).on('click', '#seg-prog-reprogramar', function () {
        const id = $('#seg-prog-existente').data('id');
        const fecha = fechaHora($('#seg-prog-existente-dia'), $('#seg-prog-existente-hora'));
        if (!id || !fecha) {
            toast('warning', 'Elegí la nueva fecha.');
            return;
        }
        $.post(cfg.base + '/' + id + '/reprogramar', { fecha_hora: fecha })
            .done(function (r) {
                toast('success', r.mensaje);
                modal().hide();
                pintarTarjeta();
            })
            .fail(function (xhr) { falla(xhr, 'No se pudo cambiar la fecha.'); });
    });

    $(document).on('click', '#seg-prog-cancelar', function () {
        const id = $('#seg-prog-existente').data('id');
        if (!id) {
            return;
        }
        $.post(cfg.base + '/' + id + '/cancelar')
            .done(function (r) {
                toast('success', r.mensaje);
                modal().hide();
                pintarTarjeta();
            })
            .fail(function (xhr) { falla(xhr, 'No se pudo cancelar.'); });
    });

    $(pintarTarjeta);
})();
