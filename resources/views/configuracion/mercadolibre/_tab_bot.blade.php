{{-- Configuración & Ajustes → pestaña "Bot de Mercado Libre" (antes, pantalla aparte en /configuracion/mercadolibre/bot,
     que ahora redirige acá). Los datos los arma App\Services\MercadoLibre\Bot\DatosConfiguracionBot; el comportamiento,
     resources/js/configuracion-bot.js y configuracion-bot-fuera-horario.js. --}}
<p class="text-muted small mb-3">
    Después de la compra, reconoce lo que pide el comprador y propone el texto aprobado. En las preguntas
    de las publicaciones, busca si la respuesta ya está.
</p>

<div class="alert alert-info small">
    <strong>El bot no envía nada solo:</strong> una persona revisa cada sugerencia en Mensajería y aprieta
    enviar. Hay tres excepciones, cada una con su interruptor y sólo si la prendés: las preguntas con respuesta
    encontrada, la respuesta fuera de horario y los casos de post-venta que prendas, todo más abajo. Apagar el bot
    apaga todo, y no afecta la bandeja ni las gestiones que ya estaban pendientes.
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

<div class="modal fade" id="modal-postventa-automatica" tabindex="-1" aria-labelledby="modal-postventa-automatica-titulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-postventa-automatica-titulo"><i class="fas fa-robot me-1"></i>Responder sola la post-venta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body small">
                <p class="mb-2">
                    Desde ahora, los casos de post-venta que tengas prendidos se van a contestar solos, apenas el bot tenga
                    la respuesta y a cualquier hora. Si pidió la factura y ya está aprobada, va adjunta.
                </p>
                <p class="mb-0">
                    <strong>Ojo:</strong> un mensaje en Mercado Libre no se puede borrar. Lo que ya estaba en la bandeja no
                    sale solo, y los casos que no prendas siguen como sugerencia.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btn-confirmar-postventa-automatica"><i class="fas fa-robot me-1"></i>Prender</button>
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

<div class="card" id="card-postventa">
    <div class="card-header">
        <h6 class="mb-0 fw-bold">Qué hace en cada caso después de la compra</h6>
    </div>
    <div class="card-body">
        {{-- Spec 135: interruptor general de post-venta automática; cada caso con texto tiene el suyo abajo. --}}
        <div class="border rounded p-3 mb-3 small postventa-auto-caja">
            <div class="form-check form-switch mb-1">
                <input class="form-check-input" type="checkbox" role="switch" id="postventa-automatica" {{ $postventaAuto['activa'] ? 'checked' : '' }}>
                <label class="form-check-label fw-bold" for="postventa-automatica">Responder sola la post-venta</label>
            </div>
            <div class="text-muted">
                Los casos que prendas abajo se mandan solos apenas el bot tiene la respuesta, a cualquier hora, sin que
                nadie apriete enviar. Antes de mandar vuelve a leer la conversación en Mercado Libre: si alguien ya
                contestó o el comprador siguió escribiendo, no sale. Hasta {{ config('bot_mensajeria.postventa.automaticas.tope_por_dia') }} por día.
            </div>
            <div class="text-muted mt-1" id="postventa-automatica-cambiado">{{ $postventaAuto['cambiado'] }}</div>
            <div class="alert alert-warning py-2 mt-2 mb-0 {{ $postventaAuto['activa'] && ! $configuracion->activo ? '' : 'd-none' }}" id="postventa-automatica-aviso">
                El bot está apagado: no va a salir nada hasta encenderlo.
            </div>
            <div class="text-muted mt-2">
                @if ($postventaAuto['informe_guardado'])
                    Al lado de cada caso, cómo vino en el último informe del bot ({{ $postventaAuto['informe_guardado'] }}, {{ $postventaAuto['informe_periodo'] }}).
                    Criterio: {{ $postventaAuto['criterio']['min_medidas'] }} respuestas medidas y {{ (int) round($postventaAuto['criterio']['min_proporcion'] * 100) }} % buenas, sin descartadas.
                @else
                    Todavía no hay un informe guardado del bot por caso: aparece después del informe diario de las 6:30.
                @endif
            </div>
        </div>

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
                @isset($postventaAuto['casos'][$codigo])
                    @php
                        $auto = $postventaAuto['casos'][$codigo];
                        $inf = $auto['informe'];
                    @endphp
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-1 small">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input postventa-caso" type="checkbox" role="switch" id="postventa-caso-{{ $codigo }}"
                                data-caso="{{ $codigo }}" {{ $auto['activa'] ? 'checked' : '' }}>
                            <label class="form-check-label" for="postventa-caso-{{ $codigo }}">Sale solo</label>
                        </div>
                        @if ($inf)
                            <span class="badge {{ $inf['cumple'] ? 'bg-success' : 'bg-light text-dark border' }}">
                                Informe: {{ $inf['buenas'] }} de {{ $inf['medidas'] }} {{ $inf['medidas'] === 1 ? 'buena' : 'buenas' }}{{ $inf['cumple'] ? ' · llega al criterio' : ' · no llega al criterio' }}
                            </span>
                        @endif
                        <span class="text-muted" id="postventa-caso-{{ $codigo }}-cambiado">{{ $auto['cambiado'] }}</span>
                    </div>
                @endisset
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

{{-- Spec 136: el bot escribe el primer mensaje de los reclamos nuevos. Nada que mueva plata: eso lo aprueba una persona. --}}
<div class="card" id="card-reclamos-bot">
    <div class="card-header">
        <h6 class="mb-0 fw-bold">Reclamos</h6>
    </div>
    <div class="card-body small">
        <div class="border rounded p-3 mb-3 reclamos-bot-caja">
            <div class="form-check form-switch mb-1">
                <input class="form-check-input" type="checkbox" role="switch" id="reclamos-primer-contacto" {{ $reclamosBot['activa'] ? 'checked' : '' }}>
                <label class="form-check-label fw-bold" for="reclamos-primer-contacto">El bot escribe el primer mensaje del reclamo</label>
            </div>
            <div class="text-muted">
                Cuando entra un reclamo nuevo, el bot le escribe al comprador con el texto de su motivo (y de su zona de
                envío). No acepta devoluciones ni devuelve plata: eso lo propone en la ficha y lo aprueba una persona.
                Si el reclamo no encaja en ningún motivo, o ya le escribió alguien, no sale. Hasta {{ $reclamosBot['tope'] }} por día.
            </div>
            <div class="text-muted mt-1" id="reclamos-primer-contacto-cambiado">{{ $reclamosBot['cambiado'] }}</div>
            <div class="alert alert-warning py-2 mt-2 mb-0 {{ $reclamosBot['activa'] && ! $configuracion->activo ? '' : 'd-none' }}" id="reclamos-primer-contacto-aviso">
                El bot está apagado: no va a salir nada hasta encenderlo.
            </div>
        </div>

        <form id="form-reclamos-textos" novalidate>
            @foreach ($reclamosBot['textos'] as $grupo => $zonas)
                <div class="mb-3">
                    <div class="fw-semibold mb-1">{{ $reclamosBot['nombres'][$grupo] ?? $grupo }}</div>
                    @foreach ($zonas as $zona => $texto)
                        <label class="form-label text-muted mb-1" for="reclamo-texto-{{ $grupo }}-{{ $zona }}">
                            {{ ['cualquiera' => 'Cualquier envío', 'flex' => 'Envío Flex (cadetería de Pompei)', 'mercado_envios' => 'Mercado Envíos'][$zona] ?? $zona }}
                        </label>
                        <textarea class="form-control form-control-sm mb-2" rows="2" maxlength="350" id="reclamo-texto-{{ $grupo }}-{{ $zona }}"
                            name="textos[{{ $grupo }}][{{ $zona }}]">{{ $texto }}</textarea>
                    @endforeach
                </div>
            @endforeach
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i>Guardar textos</button>
        </form>
    </div>
</div>

<div class="modal fade" id="modal-reclamos-primer-contacto" tabindex="-1" aria-labelledby="modal-reclamos-primer-contacto-titulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-reclamos-primer-contacto-titulo"><i class="fas fa-robot me-1"></i>Primer mensaje de los reclamos</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body small">
                <p class="mb-2">
                    Desde ahora, en cada reclamo nuevo el bot le va a escribir al comprador con el texto de su motivo.
                    Los reclamos que ya estaban abiertos no reciben nada.
                </p>
                <p class="mb-0">
                    <strong>Ojo:</strong> un mensaje en un reclamo no se puede borrar y lo lee Mercado Libre si hay mediación.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btn-confirmar-reclamos-primer-contacto"><i class="fas fa-robot me-1"></i>Prender</button>
            </div>
        </div>
    </div>
</div>

<style>
/* Spec 131: en modo oscuro el texto suelto de la tarjeta hereda el gris oscuro de Bootstrap. */
[data-theme-version="dark"] #card-fuera-horario { color: #dfe5ee; }
[data-theme-version="dark"] #card-fuera-horario .btn-outline-primary { color: #28ACE3; border-color: #28ACE3; }
[data-theme-version="dark"] #card-fuera-horario .btn-outline-primary:hover { background: #28ACE3; color: #0F1237; }
[data-theme-version="dark"] #fh-vista-previa { background: #131829 !important; color: #dfe5ee; }
[data-theme-version="dark"] #card-fuera-horario .text-muted { color: #adb8c6 !important; }
/* Spec 135: interruptor de post-venta automática. */
#card-postventa .postventa-auto-caja { background: rgba(40, 172, 227, .06); border-color: rgba(40, 172, 227, .4) !important; }
[data-theme-version="dark"] #card-postventa, [data-theme-version="dark"] #modal-postventa-automatica .modal-body { color: #dfe5ee; }
[data-theme-version="dark"] #card-postventa .text-muted { color: #adb8c6 !important; }
/* Spec 133: interruptor de preguntas automáticas. */
#card-reclamos-bot .reclamos-bot-caja { background: rgba(40, 172, 227, .06); border-color: rgba(40, 172, 227, .4) !important; }
[data-theme-version="dark"] #card-reclamos-bot, [data-theme-version="dark"] #modal-reclamos-primer-contacto .modal-body { color: #dfe5ee; }
[data-theme-version="dark"] #card-reclamos-bot .text-muted { color: #adb8c6 !important; }
#card-preguntas .preguntas-auto-caja { background: rgba(40, 172, 227, .06); border-color: rgba(40, 172, 227, .4) !important; }
[data-theme-version="dark"] #card-preguntas, [data-theme-version="dark"] #modal-preguntas-automaticas .modal-body { color: #dfe5ee; }
[data-theme-version="dark"] #card-preguntas .text-muted, [data-theme-version="dark"] #modal-preguntas-automaticas .text-muted { color: #adb8c6 !important; }
</style>
