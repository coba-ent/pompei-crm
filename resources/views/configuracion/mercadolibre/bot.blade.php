@extends('layouts.default')

@section('content')
<div class="content-body">
    <div class="container-fluid">

        <div class="row align-items-center mb-4">
            <div class="col-12">
                <h4 class="mb-0 text-primary fw-bold">Bot de Mercado Libre</h4>
                <p class="text-muted mb-0">
                    Después de la compra, reconoce lo que pide el comprador y propone el texto aprobado. En las preguntas
                    de las publicaciones, busca si la respuesta ya está.
                </p>
            </div>
        </div>

        <div class="alert alert-info small">
            <strong>El bot no envía nada solo:</strong> una persona revisa cada sugerencia en Mensajería y aprieta
            enviar. Apagarlo no afecta la bandeja ni las gestiones que ya estaban pendientes.
        </div>

        @if ($faltaClave)
            <div class="alert alert-warning small">
                Falta cargar la clave de la IA en el servidor: hasta entonces no se puede encender.
            </div>
        @endif

        <div class="card">
            <div class="card-body">
                <form id="form-bot-mercadolibre">
                    {{-- Spec 119: el encendido del bot vive acá (antes, en Funciones Avanzadas). --}}
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="bot-activo"
                            {{ $configuracion->activo ? 'checked' : '' }} @disabled($faltaClave && ! $configuracion->activo)>
                        <label class="form-check-label fw-bold" for="bot-activo">Bot activo</label>
                        <div><small class="text-muted">Sugiere una respuesta para cada mensaje nuevo, un minuto después de que el comprador termina de escribir.</small></div>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> Guardar
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h6 class="mb-0 fw-bold">Preguntas en las publicaciones</h6>
            </div>
            <div class="card-body small">
                <p class="mb-2">
                    Busca la respuesta en la publicación, en los productos y el stock del CRM, y en lo que ya se contestó
                    ahí. Si la encuentra, propone un texto y muestra de dónde salió cada dato; si no, lo dice y se contesta
                    a mano.
                </p>
                <p class="mb-0">
                    No usa costos, proveedores, clientes ni ventas. No promete fechas ni descuentos, y nunca propone un
                    “recibimos tu consulta”: Mercado Libre permite una sola respuesta por pregunta.
                </p>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h6 class="mb-0 fw-bold">Qué hace en cada caso después de la compra</h6>
            </div>
            <div class="card-body">
                @foreach ($casos as $codigo => $caso)
                    <div class="mb-3 pb-3 {{ $loop->last ? '' : 'border-bottom' }}">
                        <div class="fw-semibold">
                            {{ $caso['nombre'] }}
                            @if ($caso['modo'] === 'persona')
                                <span class="badge bg-secondary ms-1">Lo ve una persona</span>
                            @else
                                <span class="badge bg-success ms-1">Sugiere un texto</span>
                            @endif
                            @isset($caso['gestion'])
                                <span class="badge bg-info text-dark ms-1">Deja pendiente: {{ config("bot_mensajeria.gestiones.{$caso['gestion']}.etiqueta") }}</span>
                            @endisset
                            @if (in_array($codigo, config('bot_mensajeria.textos_provisorios', []), true))
                                <span class="badge bg-warning text-dark ms-1">Texto a confirmar</span>
                            @endif
                        </div>
                        @foreach ($caso['textos'] ?? [] as $variante => $texto)
                            <div class="small mt-1">
                                @if ($variante !== 'default')
                                    <span class="text-muted">{{ ['cadeteria' => 'Con cadetería propia', 'mercado_envios' => 'Con Mercado Envíos', 'agregado_sin_foto' => 'Se agrega si no mandó foto', 'con_factura' => 'Si la factura ya está hecha (va adjunta)', 'con_facturas' => 'Si son varias facturas'][$variante] ?? $variante }}:</span>
                                @endif
                                “{{ str_replace('{estado_envio}', '(estado del envío)', $texto) }}”
                            </div>
                        @endforeach
                    </div>
                @endforeach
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
                data: { activo: $('#bot-activo').is(':checked') ? 1 : 0 },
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
