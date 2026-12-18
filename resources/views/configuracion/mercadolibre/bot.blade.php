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

        @if ($faltaClave)
            <div class="alert alert-warning small">
                Falta cargar la clave de la IA en el servidor: hasta entonces no se puede encender.
            </div>
        @endif

        {{-- Spec 132: un solo modo para todo el bot. Es la única llave de lo que sale solo. --}}
        <div class="card" id="card-modo-bot">
            <div class="card-header">
                <h6 class="mb-0 fw-bold">Modo del bot</h6>
            </div>
            <div class="card-body">
                <div class="btn-group flex-wrap mb-2" role="group" aria-label="Modo del bot" id="bot-modo">
                    @foreach (['apagado' => ['Apagado', 'fa-power-off'], 'sugerencias' => ['Sugerencias', 'fa-lightbulb'], 'automatico' => ['Automático', 'fa-robot']] as $valor => [$etiqueta, $icono])
                        <input type="radio" class="btn-check" name="bot-modo" id="bot-modo-{{ $valor }}" value="{{ $valor }}"
                            @checked($modo['actual'] === $valor) @disabled($faltaClave && $valor !== 'apagado' && $modo['actual'] !== $valor)>
                        <label class="btn btn-outline-primary" for="bot-modo-{{ $valor }}"><i class="fas {{ $icono }} me-1"></i>{{ $etiqueta }}</label>
                    @endforeach
                </div>
                <ul class="small text-muted mb-2 ps-3">
                    <li><strong>Apagado:</strong> no lee ni sugiere nada. La bandeja y las gestiones pendientes siguen igual.</li>
                    <li><strong>Sugerencias:</strong> sugiere una respuesta para cada mensaje nuevo y una persona aprieta enviar. No manda nada solo.</li>
                    <li><strong>Automático:</strong> contesta solo lo de la lista de abajo; el resto sigue como sugerencia o para una persona.</li>
                </ul>
                <div class="small text-muted mb-3" id="bot-modo-cambiado">{{ $modo['cambiado'] }}</div>

                <div class="row g-3" id="bot-modo-lista">
                    <div class="col-lg-6">
                        <div class="border rounded p-3 h-100 bot-lista-sale-solo">
                            <div class="fw-bold mb-2"><i class="fas fa-robot me-1"></i>Con el modo automático, el bot contesta solo:</div>
                            <ul class="small mb-0 ps-3">
                                @foreach ($modo['lista']['sale_solo'] as $item)
                                    <li class="mb-1"><strong>{{ $item['titulo'] }}</strong>@if ($item['detalle']). {{ $item['detalle'] }}@endif</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="border rounded p-3 h-100">
                            <div class="fw-bold mb-2"><i class="fas fa-user me-1"></i>Siempre en manos de una persona:</div>
                            <div class="small mb-1"><span class="text-muted">Sigue siendo sugerencia:</span> {{ implode(', ', $modo['lista']['sugerencia']) }}.</div>
                            <div class="small mb-0"><span class="text-muted">Nunca sale solo:</span> {{ implode(', ', $modo['lista']['persona']) }}.</div>
                        </div>
                    </div>
                </div>
                <p class="small text-muted mt-3 mb-0">
                    Antes de mandar, el bot revisa que nadie haya contestado y que el comprador no haya escrito otra cosa; en
                    las preguntas, que Mercado Libre la siga teniendo sin responder. Como máximo
                    {{ config('bot_mensajeria.automatico.tope_por_dia') }} respuestas automáticas por día. Lo que llegó antes
                    de activar el modo no se manda solo.
                </p>
            </div>
        </div>

        {{-- Confirmación al elegir Automático (FR-007): la lista y el último informe frente al criterio. --}}
        <div class="modal fade" id="modal-modo-automatico" tabindex="-1" aria-labelledby="modal-modo-automatico-titulo" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modal-modo-automatico-titulo"><i class="fas fa-robot me-1"></i>Activar el modo automático</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body small">
                        <p class="mb-2">Desde ahora, sin que nadie apriete enviar, el bot va a contestar solo:</p>
                        <ul class="ps-3">
                            @foreach ($modo['lista']['sale_solo'] as $item)
                                <li class="mb-1"><strong>{{ $item['titulo'] }}</strong>@if ($item['detalle']). {{ $item['detalle'] }}@endif</li>
                            @endforeach
                        </ul>
                        <p class="mb-3">Un mensaje enviado no se puede borrar en Mercado Libre, y en las preguntas gasta la única respuesta.</p>

                        @php
                            $criterio = $modo['criterio'];
                            $informe = $modo['informe'];
                            $noCumplen = $informe ? collect($informe['casos'] ?? [])->reject(fn ($c) => $c['cumple']) : collect();
                        @endphp
                        @if (! $informe)
                            <div class="alert alert-warning py-2 mb-0">
                                Todavía no hay un informe guardado del bot: no se puede saber cómo vienen las decisiones.
                            </div>
                        @else
                            <div class="fw-semibold mb-1">Último informe del bot ({{ $informe['guardado'] }}, del {{ $informe['desde'] }} al {{ $informe['hasta'] }}):</div>
                            <table class="table table-sm mb-2">
                                <thead><tr><th>Caso</th><th class="text-end">Medidas</th><th class="text-end">Buenas</th><th></th></tr></thead>
                                <tbody>
                                    @foreach ($informe['casos'] ?? [] as $c)
                                        <tr>
                                            <td>{{ $c['nombre'] }}</td>
                                            <td class="text-end">{{ $c['medidas'] }}</td>
                                            <td class="text-end">{{ $c['medidas'] ? number_format($c['proporcion'] * 100, 0) . ' %' : '—' }}</td>
                                            <td>{!! $c['cumple'] ? '<span class="badge bg-success">Cumple</span>' : '<span class="badge bg-warning text-dark">No cumple</span>' !!}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @if ($noCumplen->isNotEmpty())
                                <div class="alert alert-warning py-2 mb-0">
                                    Hay casos que no llegan al criterio ({{ $criterio['min_medidas'] }} decisiones medidas y {{ (int) round($criterio['min_buenas'] * 100) }} % buenas). Se puede activar igual.
                                </div>
                            @else
                                <div class="alert alert-success py-2 mb-0">Todos los casos llegan al criterio.</div>
                            @endif
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn btn-primary" id="btn-confirmar-automatico"><i class="fas fa-robot me-1"></i>Activar el modo automático</button>
                    </div>
                </div>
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
                    No usa costos, proveedores, clientes ni ventas. No promete fechas ni descuentos. Mercado Libre permite
                    una sola respuesta por pregunta: con el modo automático sale sola sólo si encontró la respuesta, y fuera
                    de horario, si no la encontró, el aviso de más abajo.
                </p>
            </div>
        </div>

        {{-- Spec 131: horario y texto. Sale sólo con el modo automático (spec 132). Las franjas se arman en el script de abajo. --}}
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
                    Los feriados nacionales cuentan como fuera de horario. <strong>Sale sólo con el modo automático</strong>;
                    con el modo sugerencias, sólo anota cuándo habría salido (lo muestra el informe del bot).
                </p>
                <div class="alert alert-warning small py-2">
                    <strong>Ojo:</strong> Mercado Libre admite una sola respuesta por pregunta. Esa pregunta ya no la puede
                    contestar una persona; si el comprador no vuelve a preguntar, se pierde.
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
                            @elseif ($caso['modo'] === 'automatico')
                                <span class="badge bg-primary ms-1">Sale solo con el modo automático</span>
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

        // Spec 132: el modo se guarda al elegirlo; Automático pide confirmación con la lista.
        let modoActual = @json($modo['actual']);
        const $radios = $('input[name="bot-modo"]');
        const modal = document.getElementById('modal-modo-automatico');

        function marcar(modo) { $radios.filter('[value="' + modo + '"]').prop('checked', true); }

        function guardarModo(modo) {
            $radios.prop('disabled', true);
            $.ajax({
                url: window.BotMercadoLibreConfig.rutas.guardar,
                method: 'PUT',
                data: { modo: modo },
            }).done(function (resp) {
                modoActual = resp.modo;
                marcar(modoActual);
                $('#bot-modo-cambiado').text(resp.cambiado || '');
                toast('success', resp.mensaje || 'Modo guardado.');
            }).fail(function (xhr) {
                marcar(modoActual);
                toast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo cambiar el modo.');
            }).always(function () {
                $radios.prop('disabled', false);
            });
        }

        $radios.on('change', function () {
            const modo = $(this).val();
            if (modo === modoActual) { return; }
            if (modo === 'automatico') {
                marcar(modoActual); // se marca recién al confirmar
                window.bootstrap.Modal.getOrCreateInstance(modal).show();
                return;
            }
            guardarModo(modo);
        });

        $('#btn-confirmar-automatico').on('click', function () {
            window.bootstrap.Modal.getOrCreateInstance(modal).hide();
            guardarModo('automatico');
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
    /* Spec 132: modo del bot. */
    #card-modo-bot .bot-lista-sale-solo { background: rgba(40, 172, 227, .08); border-color: rgba(40, 172, 227, .4) !important; }
    [data-theme-version="dark"] #card-modo-bot, [data-theme-version="dark"] #modal-modo-automatico .modal-body { color: #dfe5ee; }
    [data-theme-version="dark"] #card-modo-bot .text-muted, [data-theme-version="dark"] #modal-modo-automatico .text-muted { color: #adb8c6 !important; }
    [data-theme-version="dark"] #card-modo-bot .btn-outline-primary { color: #28ACE3; border-color: #28ACE3; }
    [data-theme-version="dark"] #card-modo-bot .btn-check:checked + .btn-outline-primary { background: #28ACE3; color: #0F1237; }
</style>
@vite(['resources/js/configuracion-bot-fuera-horario.js'])
@endsection
