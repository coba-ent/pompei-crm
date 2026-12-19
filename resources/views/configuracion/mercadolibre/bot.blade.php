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
            enviar. Hay dos excepciones, cada una con su interruptor y sólo si la prendés: las preguntas con respuesta
            encontrada y la respuesta fuera de horario, las dos más abajo. Apagar el bot apaga todo, y no afecta la
            bandeja ni las gestiones que ya estaban pendientes.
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

        <div class="card" id="card-preguntas">
            <div class="card-header">
                <h6 class="mb-0 fw-bold">Preguntas en las publicaciones</h6>
            </div>
            <div class="card-body small">
                <p class="mb-2">
                    Busca la respuesta en la publicación, en los productos y el stock del CRM, y en lo que ya se contestó
                    ahí. Si la encuentra, propone un texto y muestra de dónde salió cada dato; si no, lo dice y se contesta
                    a mano.
                </p>
                <p class="mb-3">
                    No usa costos, proveedores, clientes ni ventas. No promete fechas ni descuentos, y nunca propone un
                    “recibimos tu consulta”: Mercado Libre permite una sola respuesta por pregunta.
                </p>

                {{-- Spec 133: con esto prendido, la respuesta encontrada sale sola; lo que no sabe sigue para una persona. --}}
                <div class="border rounded p-3 preguntas-auto-caja">
                    <div class="form-check form-switch mb-1">
                        <input class="form-check-input" type="checkbox" role="switch" id="preguntas-automaticas" {{ $preguntasAuto['activa'] ? 'checked' : '' }}>
                        <label class="form-check-label fw-bold" for="preguntas-automaticas">Responder solas las preguntas</label>
                    </div>
                    <div class="text-muted">
                        Cuando el bot encuentra la respuesta, la manda sola apenas la tiene, a cualquier hora, sin que nadie
                        apriete enviar. Si no la encuentra, queda para una persona como siempre. Hasta {{ config('bot_mensajeria.preguntas.automaticas.tope_por_dia') }} por día.
                    </div>
                    <div class="text-muted mt-1" id="preguntas-automaticas-cambiado">{{ $preguntasAuto['cambiado'] }}</div>
                    <div class="alert alert-warning py-2 mt-2 mb-0 {{ $preguntasAuto['activa'] && ! $configuracion->activo ? '' : 'd-none' }}" id="preguntas-automaticas-aviso">
                        El bot está apagado: no va a salir nada hasta encenderlo.
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="modal-preguntas-automaticas" tabindex="-1" aria-labelledby="modal-preguntas-automaticas-titulo" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modal-preguntas-automaticas-titulo"><i class="fas fa-robot me-1"></i>Responder solas las preguntas</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body small">
                        <p class="mb-2">
                            Desde ahora, cada pregunta nueva en la que el bot encuentre la respuesta se va a contestar sola,
                            apenas esté lista y a cualquier hora. Las que no sepa siguen quedando para una persona.
                        </p>
                        <p class="mb-3">
                            <strong>Ojo:</strong> Mercado Libre admite una sola respuesta por pregunta y no se puede borrar.
                            Las preguntas que ya estaban en la bandeja no salen solas.
                        </p>
                        @php
                            $informe = $preguntasAuto['informe'];
                            $criterio = $preguntasAuto['criterio'];
                        @endphp
                        @if (! $informe)
                            <div class="alert alert-warning py-2 mb-0">
                                Todavía no hay un informe guardado del bot: no se puede saber cómo vienen las respuestas. Se puede prender igual.
                            </div>
                        @else
                            <div class="fw-semibold mb-1">Último informe del bot ({{ $informe['guardado'] }}, del {{ $informe['desde'] }} al {{ $informe['hasta'] }}):</div>
                            <p class="mb-2">
                                {{ $informe['medidas'] }} {{ $informe['medidas'] === 1 ? 'decisión medida' : 'decisiones medidas' }}
                                en preguntas, {{ $informe['medidas'] ? number_format($informe['proporcion'] * 100, 0) . ' % buenas' : 'sin proporción' }}.
                            </p>
                            @if ($informe['cumple'])
                                <div class="alert alert-success py-2 mb-0">Llega al criterio ({{ $criterio['min_medidas'] }} decisiones medidas y {{ (int) round($criterio['min_proporcion'] * 100) }} % buenas).</div>
                            @else
                                <div class="alert alert-warning py-2 mb-0">No llega al criterio ({{ $criterio['min_medidas'] }} decisiones medidas y {{ (int) round($criterio['min_proporcion'] * 100) }} % buenas). Se puede prender igual.</div>
                            @endif
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn btn-primary" id="btn-confirmar-preguntas-automaticas"><i class="fas fa-robot me-1"></i>Prender</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Spec 131: lo único que el bot manda solo. Las franjas se arman en el script de abajo. --}}
        <div class="card" id="card-fuera-horario">
            <div class="card-header">
                <h6 class="mb-0 fw-bold">Respuesta automática fuera de horario</h6>
            </div>
            <div class="card-body">
                <p class="small mb-2">
                    Si entra una pregunta fuera del horario de atención y el bot no encontró la respuesta, espera unos
                    minutos y, si nadie la contestó, le manda al comprador el texto de abajo para que vuelva a preguntar en
                    horario. Nunca en post-venta, nunca si el bot encontró la respuesta, una sola vez por comprador y
                    publicación cada 12 horas y hasta {{ config('bot_mensajeria.fuera_horario.tope_por_dia') }} por día.
                    Los feriados nacionales cuentan como fuera de horario.
                </p>
                <div class="alert alert-warning small py-2">
                    <strong>Ojo:</strong> Mercado Libre admite una sola respuesta por pregunta. Esa pregunta ya no la puede
                    contestar una persona; si el comprador no vuelve a preguntar, se pierde. Apagada, sólo anota cuándo
                    habría salido (lo muestra el informe del bot).
                </div>

                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="fh-activa" {{ $fueraHorario['activa'] ? 'checked' : '' }}>
                    <label class="form-check-label fw-bold" for="fh-activa">Encendida</label>
                </div>

                <div class="fw-semibold small mb-1">Horario de atención</div>
                <div id="fh-dias" class="mb-3"></div>

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="fh-espera">Espera antes de mandarla (minutos)</label>
                        <input type="text" inputmode="numeric" class="form-control form-control-sm" id="fh-espera" value="{{ $fueraHorario['espera_minutos'] }}" maxlength="3">
                        <div class="invalid-feedback" data-error="espera_minutos"></div>
                    </div>
                </div>

                <label class="form-label small fw-semibold" for="fh-texto">Texto <span class="text-muted fw-normal">({horario} se completa solo con el horario de atención)</span></label>
                <textarea class="form-control form-control-sm" id="fh-texto" rows="3" maxlength="2000">{{ $fueraHorario['texto'] }}</textarea>
                <div class="invalid-feedback" data-error="texto"></div>
                <div class="small text-muted mt-2">Así le llega al comprador:</div>
                <div class="small border rounded p-2 bg-light" id="fh-vista-previa">{{ $fueraHorario['vista_previa'] }}</div>

                <div class="text-end mt-3">
                    <button type="button" class="btn btn-primary" id="btn-fh-guardar"><i class="fas fa-save me-1"></i>Guardar</button>
                </div>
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
            fueraHorario: @json(route('configuracion.mercadolibre.bot.fuera-horario')),
            preguntasAutomaticas: @json(route('configuracion.mercadolibre.bot.preguntas-automaticas')),
        },
        fueraHorario: @json($fueraHorario),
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

        // Spec 133: el interruptor se guarda al tocarlo; prenderlo pide confirmación en el modal.
        const $auto = $('#preguntas-automaticas');
        const modalAuto = document.getElementById('modal-preguntas-automaticas');
        let autoActiva = $auto.is(':checked');

        function guardarAuto(activa) {
            $auto.prop('disabled', true);
            $.ajax({
                url: window.BotMercadoLibreConfig.rutas.preguntasAutomaticas,
                method: 'PUT',
                data: { activa: activa ? 1 : 0 },
            }).done(function (resp) {
                autoActiva = !!resp.activa;
                $('#preguntas-automaticas-cambiado').text(resp.cambiado || '');
                $('#preguntas-automaticas-aviso').toggleClass('d-none', !resp.aviso);
                toast('success', resp.mensaje || 'Guardado.');
                if (resp.aviso) { toast('warning', resp.aviso); }
            }).fail(function (xhr) {
                toast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo guardar.');
            }).always(function () {
                $auto.prop('checked', autoActiva).prop('disabled', false);
            });
        }

        $auto.on('change', function () {
            const quiere = $auto.is(':checked');
            if (quiere === autoActiva) { return; }
            if (quiere) {
                $auto.prop('checked', false); // se prende recién al confirmar
                window.bootstrap.Modal.getOrCreateInstance(modalAuto).show();
                return;
            }
            guardarAuto(false);
        });

        $('#btn-confirmar-preguntas-automaticas').on('click', function () {
            window.bootstrap.Modal.getOrCreateInstance(modalAuto).hide();
            guardarAuto(true);
        });
    })();
</script>
<style>
    /* Spec 131: en modo oscuro el texto suelto de la tarjeta hereda el gris oscuro de Bootstrap. */
    [data-theme-version="dark"] #card-fuera-horario { color: #dfe5ee; }
    [data-theme-version="dark"] #card-fuera-horario .btn-outline-primary { color: #28ACE3; border-color: #28ACE3; }
    [data-theme-version="dark"] #card-fuera-horario .btn-outline-primary:hover { background: #28ACE3; color: #0F1237; }
    [data-theme-version="dark"] #fh-vista-previa { background: #131829 !important; color: #dfe5ee; }
    [data-theme-version="dark"] #card-fuera-horario .text-muted { color: #adb8c6 !important; }
    /* Spec 133: interruptor de preguntas automáticas. */
    #card-preguntas .preguntas-auto-caja { background: rgba(40, 172, 227, .06); border-color: rgba(40, 172, 227, .4) !important; }
    [data-theme-version="dark"] #card-preguntas, [data-theme-version="dark"] #modal-preguntas-automaticas .modal-body { color: #dfe5ee; }
    [data-theme-version="dark"] #card-preguntas .text-muted, [data-theme-version="dark"] #modal-preguntas-automaticas .text-muted { color: #adb8c6 !important; }
</style>
@vite(['resources/js/configuracion-bot-fuera-horario.js'])
@endsection
