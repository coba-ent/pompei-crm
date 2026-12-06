/**
 * ABM de Técnicos (spec 107): DataTables server-side + modal AJAX + toggle activo + eliminar con
 * confirm, sin recargar la página (CLAUDE.md reglas 1, 2, 3).
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    if (!$) { console.error('[tecnicos] jQuery no está disponible.'); return; }

    const cfg = window.TecnicosConfig || {};
    const rutas = cfg.rutas || {};

    if (window.toastr) {
        window.toastr.options = {
            closeButton: true, progressBar: true, positionClass: 'toast-top-right',
            preventDuplicates: true, newestOnTop: true, timeOut: 4000, extendedTimeOut: 1500,
        };
    }
    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) { window.toastr[tipo](mensaje); }
        else { console.log('[tecnicos][' + tipo + ']', mensaje); }
    }

    const CSRF = $('meta[name="csrf-token"]').attr('content');
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': CSRF } });

    function limpiarErrores($form) {
        $form.find('.is-invalid').removeClass('is-invalid');
        $form.find('.invalid-feedback').text('');
    }
    function pintarErrores($form, errores) {
        if (!errores) { return; }
        Object.keys(errores).forEach(function (campo) {
            const $campo = $form.find('#tec-' + campo);
            $campo.addClass('is-invalid');
            $form.find('.invalid-feedback[data-field="' + campo + '"]').text((errores[campo] || [])[0] || '');
        });
    }

    $(function () {
        const $tabla = $('#tabla-tecnicos');
        if (!$tabla.length) { return; }

        const tabla = $tabla.DataTable({
            processing: true, serverSide: true,
            language: {
                search: 'Buscar:', lengthMenu: 'Mostrar _MENU_ registros',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ técnicos', infoEmpty: 'Sin técnicos',
                infoFiltered: '(filtrado de _MAX_ en total)', zeroRecords: 'No se encontraron técnicos',
                paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' },
                processing: 'Cargando...',
            },
            ajax: { url: rutas.data },
            columns: [
                { data: 'id', name: 'id' },
                { data: 'nombre', name: 'nombre' },
                { data: 'telefono', name: 'telefono', render: (v) => v || '-' },
                { data: 'especialidad', name: 'especialidad', render: (v) => v || '-' },
                {
                    data: 'activo', name: 'activo', className: 'text-center',
                    render: (v) => v
                        ? '<span class="badge bg-success-subtle text-success">Activo</span>'
                        : '<span class="badge bg-secondary-subtle text-secondary">Inactivo</span>',
                },
                { data: 'planificaciones_count', name: 'planificaciones_count', orderable: false, className: 'text-center' },
                { data: 'acciones', name: 'acciones', orderable: false, searchable: false },
            ],
            order: [[1, 'asc']],
        });

        function abrirModal(tecnico) {
            const $form = $('#form-tecnico');
            limpiarErrores($form);
            $('#tec-id').val(tecnico ? tecnico.id : '');
            $('#tec-nombre').val(tecnico ? tecnico.nombre : '');
            $('#tec-telefono').val(tecnico ? tecnico.telefono : '');
            $('#tec-especialidad').val(tecnico ? tecnico.especialidad : '');
            $('#tec-activo').prop('checked', tecnico ? !!tecnico.activo : true);
            $('#tec-activo-wrap').toggleClass('d-none', !tecnico);
            $('#modal-tecnico-titulo').text(tecnico ? 'Editar Técnico' : 'Nuevo Técnico');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-tecnico')).show();
        }

        $('#btn-nuevo-tecnico').on('click', () => abrirModal(null));

        $(document).on('click', '.js-editar-tecnico', function (e) {
            e.preventDefault();
            const fila = tabla.row($(this).closest('tr')).data();
            abrirModal(fila);
        });

        $('#btn-guardar-tecnico').on('click', function () {
            const $form = $('#form-tecnico');
            limpiarErrores($form);

            const id = $('#tec-id').val();
            const payload = {
                nombre: $('#tec-nombre').val(),
                telefono: $('#tec-telefono').val(),
                especialidad: $('#tec-especialidad').val(),
                // 1/0 y no true/false: jQuery manda los booleanos form-encoded como el texto
                // "true"/"false", que la regla `boolean` de Laravel rechaza (422).
                activo: (id ? $('#tec-activo').is(':checked') : true) ? 1 : 0,
            };

            const url = id ? rutas.base + '/' + id : rutas.base;
            const method = id ? 'PATCH' : 'POST';

            $.ajax({ url, method, data: payload })
                .done((resp) => {
                    toast('success', resp.mensaje || 'Técnico guardado.');
                    bootstrap.Modal.getInstance(document.getElementById('modal-tecnico'))?.hide();
                    tabla.ajax.reload(null, false);
                })
                .fail((xhr) => {
                    if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                        pintarErrores($form, xhr.responseJSON.errors);
                    }
                    if (window.AppErrores) { window.AppErrores.toast(xhr, 'No se pudo guardar el técnico.'); }
                    else { toast('error', 'No se pudo guardar el técnico.'); }
                });
        });

        $(document).on('click', '.js-toggle-activo-tecnico', function (e) {
            e.preventDefault();
            const id = $(this).data('id');
            const activo = $(this).data('activo') == '1' || $(this).data('activo') === 1;
            $.ajax({ url: rutas.base + '/' + id + '/estado', method: 'PATCH', data: { activo: activo ? 0 : 1 } })
                .done((resp) => {
                    toast('success', resp.mensaje || 'Estado actualizado.');
                    tabla.ajax.reload(null, false);
                })
                .fail((xhr) => {
                    if (window.AppErrores) { window.AppErrores.toast(xhr, 'No se pudo actualizar el estado.'); }
                    else { toast('error', 'No se pudo actualizar el estado.'); }
                });
        });

        let idAEliminar = null;
        $(document).on('click', '.js-eliminar-tecnico', function (e) {
            e.preventDefault();
            idAEliminar = $(this).data('id');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-eliminar-tecnico')).show();
        });
        $('#btn-confirmar-eliminar-tecnico').on('click', function () {
            if (!idAEliminar) { return; }
            $.ajax({ url: rutas.base + '/' + idAEliminar, method: 'DELETE' })
                .done((resp) => {
                    toast('success', resp.mensaje || 'Técnico eliminado.');
                    tabla.ajax.reload(null, false);
                    bootstrap.Modal.getInstance(document.getElementById('modal-eliminar-tecnico'))?.hide();
                })
                .fail((xhr) => {
                    const mensaje = (xhr.responseJSON && xhr.responseJSON.mensaje) || 'No se pudo eliminar el técnico.';
                    toast('error', mensaje);
                    bootstrap.Modal.getInstance(document.getElementById('modal-eliminar-tecnico'))?.hide();
                });
        });
    });
})();
