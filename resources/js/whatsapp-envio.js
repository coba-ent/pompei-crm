/**
 * Spec 117 — modal compartido "Enviar por WhatsApp".
 *
 * Cualquier elemento con la clase `.js-whatsapp-enviar` y `data-tipo` / `data-id` lo abre (menú de
 * fila y detalle de Ventas y Presupuestos). Muestra el teléfono propuesto y los conocidos del
 * cliente, la vista previa del mensaje y los envíos anteriores; envía con el botón bloqueado hasta
 * la respuesta (un doble clic no manda dos veces; el servidor además tiene un candado).
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    const cfg = window.WhatsappEnvio;
    if (!$ || !cfg) {
        return;
    }

    let actual = null; // { tipo, id }
    let enviando = false;

    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) {
            window.toastr[tipo](mensaje);
        }
    }

    function esc(texto) {
        return $('<div>').text(texto == null ? '' : String(texto)).html();
    }

    function url(sufijo) {
        return cfg.base + '/' + actual.tipo + '/' + actual.id + (sufijo || '');
    }

    function modal() {
        return window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-whatsapp-enviar'));
    }

    function pintarAnteriores(envios) {
        const $tb = $('#wa-envio-anteriores').empty();
        $('#wa-envio-anteriores-cont').toggleClass('d-none', !envios.length);
        envios.forEach(function (e) {
            $tb.append('<tr><td>' + esc(e.fecha) + '</td><td>' + esc(e.telefono) + '</td><td>' + esc(e.usuario || '—') + '</td>' +
                '<td><span class="badge bg-' + esc(e.estado_badge) + '">' + esc(e.estado_etiqueta) + '</span>' +
                (e.error ? '<div class="small text-danger">' + esc(e.error) + '</div>' : '') + '</td></tr>');
        });
    }

    function elegirTelefono(e164, seguro) {
        $('#wa-envio-telefono').val(e164 || '');
        $('#wa-envio-revisar').toggleClass('d-none', !e164 || seguro !== false);
        $('#wa-envio-telefonos .list-group-item').each(function () {
            $(this).toggleClass('active', $(this).data('e164') === e164);
        });
    }

    function pintar(c) {
        $('#wa-envio-cargando').addClass('d-none');
        $('#wa-envio-documento').text(c.documento + (c.cliente ? ' — ' + c.cliente : ''));
        pintarAnteriores(c.envios_anteriores || []);

        if (!c.listo) {
            $('#wa-envio-no-listo').removeClass('d-none');
            $('#wa-envio-motivo').text(c.motivo || 'WhatsApp no está listo para enviar.');
            $('#wa-envio-link-config').toggleClass('d-none', !c.url_configuracion).attr('href', c.url_configuracion || '#');
            return;
        }

        $('#wa-envio-form').removeClass('d-none');
        $('#wa-envio-btn').removeClass('d-none').prop('disabled', false);

        const $lista = $('#wa-envio-telefonos').empty();
        (c.telefonos || []).forEach(function (t) {
            const $item = $('<button type="button" class="list-group-item list-group-item-action py-1 small"></button>')
                .attr('data-e164', t.e164 || '')
                .prop('disabled', !t.e164)
                .html('<strong>' + esc(t.origen) + ':</strong> ' + esc(t.valor_original) +
                    (t.e164 ? ' <span class="text-muted">→ ' + esc(t.e164) + '</span>' : ' <span class="text-muted">(no se pudo interpretar)</span>'));
            $item.on('click', function () { elegirTelefono(t.e164, t.seguro); });
            $lista.append($item);
        });
        if (!(c.telefonos || []).length) {
            $lista.append('<div class="small text-muted mb-1">El cliente no tiene teléfonos cargados: escribí el número.</div>');
        }
        elegirTelefono(c.telefono_propuesto, c.telefono_propuesto_seguro);

        $('#wa-envio-archivo').text(c.vista_previa.archivo_nombre);
        $('#wa-envio-cuerpo').text(c.vista_previa.cuerpo);
    }

    function reiniciar() {
        $('#wa-envio-cargando').removeClass('d-none');
        $('#wa-envio-no-listo, #wa-envio-form, #wa-envio-btn, #wa-envio-anteriores-cont, #wa-envio-revisar').addClass('d-none');
        $('#wa-envio-documento, #wa-envio-archivo, #wa-envio-cuerpo').text('');
        $('#wa-envio-telefono').val('');
        $('#wa-envio-guardar').prop('checked', false);
    }

    $(document).on('click', '.js-whatsapp-enviar', function (ev) {
        ev.preventDefault();
        actual = { tipo: $(this).data('tipo'), id: $(this).data('id') };
        reiniciar();
        modal().show();
        $.get(url())
            .done(pintar)
            .fail(function (xhr) {
                modal().hide();
                if (window.AppErrores) {
                    window.AppErrores.toast(xhr, 'No se pudo preparar el envío.');
                } else {
                    toast('error', 'No se pudo preparar el envío.');
                }
            });
    });

    $(document).on('input', '#wa-envio-telefono', function () {
        $('#wa-envio-revisar').addClass('d-none');
        $('#wa-envio-telefonos .list-group-item').removeClass('active');
    });

    $(document).on('click', '#wa-envio-btn', function () {
        if (enviando || !actual) {
            return;
        }
        const telefono = $.trim($('#wa-envio-telefono').val());
        if (!/^\+[1-9]\d{7,14}$/.test(telefono.replace(/[\s-]/g, ''))) {
            toast('warning', 'Escribí el teléfono en formato internacional, por ejemplo +5491155556666.');
            return;
        }

        enviando = true;
        const $btn = $(this);
        const html = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Enviando…');

        $.post(url('/enviar'), {
            telefono: telefono.replace(/[\s-]/g, ''),
            guardar_en_cliente: $('#wa-envio-guardar').is(':checked') ? 1 : 0,
        })
            .done(function (r) {
                if (r.ok) {
                    toast('success', r.mensaje);
                    modal().hide();
                } else {
                    toast('error', r.mensaje);
                    if (r.envio) {
                        // Queda registrado como fallido: se ve en "envíos anteriores".
                        $.get(url()).done(function (c) { pintarAnteriores(c.envios_anteriores || []); });
                    }
                }
            })
            .fail(function (xhr) {
                if (xhr.status === 409) {
                    toast('warning', (xhr.responseJSON && xhr.responseJSON.mensaje) || 'Este documento ya se está enviando.');
                } else if (window.AppErrores) {
                    window.AppErrores.toast(xhr, 'No se pudo enviar.');
                } else {
                    toast('error', 'No se pudo enviar.');
                }
            })
            .always(function () {
                enviando = false;
                $btn.prop('disabled', false).html(html);
            });
    });
})();
