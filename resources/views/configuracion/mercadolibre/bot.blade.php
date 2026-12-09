@extends('layouts.default')

@section('content')
<div class="content-body">
    <div class="container-fluid">

        <div class="row align-items-center mb-4">
            <div class="col-12">
                <h4 class="mb-0 text-primary fw-bold">Bot de Mercado Libre</h4>
                <p class="text-muted mb-0">
                    Configurá el tono/instrucciones que sigue la IA al redactar sugerencias de respuesta
                    para la bandeja de Mensajería.
                </p>
            </div>
        </div>

        <div class="alert alert-info small">
            Con el bot apagado, igual se puede pedir una sugerencia bajo demanda desde la Mensajería.
        </div>

        <div class="card">
            <div class="card-header">
                <h6 class="mb-0 fw-bold">Encendido y tono</h6>
            </div>
            <div class="card-body">
                <form id="form-bot-mercadolibre">
                    {{-- Spec 119: el encendido del bot vive acá (antes, en Funciones Avanzadas). --}}
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="bot-activo"
                            {{ $configuracion->activo ? 'checked' : '' }}>
                        <label class="form-check-label fw-bold" for="bot-activo">Bot activo</label>
                        <div><small class="text-muted">Genera automáticamente una sugerencia de respuesta para cada mensaje nuevo de un comprador.</small></div>
                    </div>
                    <div class="mb-3">
                        <label for="instrucciones-tono" class="form-label">Instrucciones para la IA</label>
                        <textarea id="instrucciones-tono" name="instrucciones_tono" class="form-control" rows="6"
                            maxlength="2000" placeholder="Ej.: Tono cordial pero directo, tratar de usted al comprador, evitar emojis...">{{ $configuracion->instrucciones_tono }}</textarea>
                        <small class="text-muted">Si se deja vacío, el bot usa un tono neutro por defecto.</small>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> Guardar configuración
                    </button>
                </form>
            </div>
        </div>

    </div>
</div>
@endsection

@section('local-js')
<script>
    window.BotMercadoLibreConfig = {
        rutas: {
            guardar: @json(route('configuracion.mercadolibre.bot.guardar')),
        },
    };
</script>
<script>
    (function () {
        'use strict';
        const $ = window.jQuery;
        if (!$) { return; }

        const CSRF = $('meta[name="csrf-token"]').attr('content');
        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': CSRF } });

        if (window.toastr) {
            window.toastr.options = {
                closeButton: true, progressBar: true, positionClass: 'toast-top-right',
                preventDuplicates: true, newestOnTop: true, timeOut: 4000, extendedTimeOut: 1500,
            };
        }
        function toast(tipo, mensaje) {
            if (window.toastr && window.toastr[tipo]) { window.toastr[tipo](mensaje); }
        }

        $('#form-bot-mercadolibre').on('submit', function (e) {
            e.preventDefault();
            const $boton = $(this).find('button[type="submit"]');
            $boton.prop('disabled', true);

            $.ajax({
                url: window.BotMercadoLibreConfig.rutas.guardar,
                method: 'PUT',
                // `activo` como 1/0: Laravel no acepta "true"/"false" como boolean en form-urlencoded.
                data: {
                    instrucciones_tono: $('#instrucciones-tono').val(),
                    activo: $('#bot-activo').is(':checked') ? 1 : 0,
                },
            }).done(function (resp) {
                toast('success', resp.mensaje || 'Configuración guardada.');
            }).fail(function (xhr) {
                const mensaje = (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo guardar la configuración.';
                toast('error', mensaje);
            }).always(function () {
                $boton.prop('disabled', false);
            });
        });
    })();
</script>
@endsection
