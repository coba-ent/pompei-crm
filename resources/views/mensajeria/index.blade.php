@extends('layouts.default')

@section('content')
<div class="content-body">
    <div class="container-fluid">

        <div class="row align-items-center mb-4 mensajeria-encabezado">
            <div class="col-sm-12 mb-2">
                <h4 class="mb-0 text-primary fw-bold">Mensajería</h4>
                <p class="text-muted mb-0">Preguntas y mensajes post-venta de Mercado Libre, en un solo lugar.</p>
            </div>
        </div>

        <div class="card overflow-hidden mensajeria-card">
            <div class="card-body p-0">
                <div class="row gx-0">

                    <div class="col-lg-4 mensajeria-bandeja">
                        <div class="mensajeria-bandeja-header">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <h6 class="mb-0 fw-semibold">Conversaciones</h6>
                                {{-- Spec 129: tipo y gestión; el estado y el buscador quedan siempre a la vista. --}}
                                <div class="dropdown">
                                    <button type="button" class="btn btn-sm mensajeria-btn-filtros" id="btn-mensajeria-filtros"
                                        data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                                        <i class="fas fa-filter me-1"></i>Filtros<span class="mensajeria-filtros-cantidad d-none" id="mensajeria-filtros-cantidad"></span>
                                    </button>
                                    <div class="dropdown-menu dropdown-menu-end mensajeria-filtros-menu" aria-labelledby="btn-mensajeria-filtros">
                                        <label class="form-label" for="mensajeria-filtro-tipo">Tipo</label>
                                        <select class="form-select form-select-sm mb-3" id="mensajeria-filtro-tipo" autocomplete="off">
                                            <option value="">Todos</option>
                                            <option value="pregunta">Preguntas de publicaciones</option>
                                            <option value="post_venta">Mensajes post-venta</option>
                                            <option value="compra">Compras a vendedores</option>
                                        </select>
                                        <label class="form-label" for="mensajeria-filtro-gestion">Gestión pendiente</label>
                                        <select class="form-select form-select-sm mb-3" id="mensajeria-filtro-gestion" autocomplete="off">
                                            <option value="">Con o sin gestión</option>
                                            <option value="1">Cualquier gestión pendiente</option>
                                            @foreach (config('bot_mensajeria.gestiones') as $tipo => $gestion)
                                                <option value="{{ $tipo }}">{{ $gestion['etiqueta'] }}</option>
                                            @endforeach
                                        </select>
                                        <button type="button" class="btn btn-sm mensajeria-btn-secundario w-100" id="btn-mensajeria-limpiar">Limpiar filtros</button>
                                    </div>
                                </div>
                            </div>
                            <div class="input-group input-group-sm mensajeria-buscador">
                                <span class="input-group-text border-end-0"><i class="fas fa-search"></i></span>
                                <input type="search" id="mensajeria-buscador" class="form-control border-start-0" autocomplete="off"
                                    placeholder="Comprador, N° de venta, producto o texto" aria-label="Buscar conversaciones">
                            </div>
                            <div class="mensajeria-estados" role="group" aria-label="Estado de las conversaciones">
                                <button type="button" class="js-filtro-estado activo" data-estado="" aria-pressed="true">Todas</button>
                                <button type="button" class="js-filtro-estado" data-estado="pendiente" aria-pressed="false">Pendientes<span class="mensajeria-estados-cantidad d-none" id="mensajeria-pendientes"></span></button>
                                <button type="button" class="js-filtro-estado" data-estado="respondida" aria-pressed="false">Respondidas</button>
                            </div>
                        </div>
                        <div class="mensajeria-lista-wrapper">
                            <table id="tabla-mensajeria" class="table mensajeria-tabla" style="width:100%">
                                <thead class="visually-hidden">
                                    <tr>
                                        <th>Conversación</th>
                                        <th>Estado</th>
                                        <th>Fecha</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="col-lg-8 d-flex flex-column mensajeria-panel">
                        <div id="mensajeria-sin-seleccion" class="mensajeria-vacio">
                            <i class="fas fa-comments"></i>
                            <p class="mb-0">Elegí una conversación de la bandeja para ver el historial.</p>
                        </div>
                        <div id="mensajeria-conversacion" class="d-none d-flex flex-column flex-grow-1 mensajeria-conversacion">
                            <div class="mensajeria-conversacion-header">
                                {{-- En el celular la conversación ocupa toda la pantalla: vuelve a la lista. --}}
                                <button type="button" id="btn-mensajeria-volver" class="mensajeria-btn-volver d-lg-none" aria-label="Volver a las conversaciones" title="Volver">
                                    <i class="fas fa-arrow-left"></i>
                                </button>
                                <div class="mensajeria-avatar" id="mensajeria-conversacion-avatar">?</div>
                                <div class="flex-grow-1 min-w-0">
                                    <h6 class="mb-0 text-truncate" id="mensajeria-conversacion-titulo">—</h6>
                                    <small class="text-truncate d-block mensajeria-subtitulo" id="mensajeria-conversacion-subtitulo"></small>
                                </div>
                                <span class="badge mensajeria-badge-estado" id="mensajeria-conversacion-estado"></span>
                                {{-- Spec 130: único "Resolver" de la pantalla, también para lo anotado (factura, cambio…). --}}
                                @can('mensajeria.responder')
                                <button type="button" id="btn-mensajeria-resolver" class="btn btn-sm mensajeria-btn-resolver text-nowrap d-none"
                                    title="Darla por terminada sin enviar ninguna respuesta">
                                    <i class="fas fa-check me-1"></i> Resolver
                                </button>
                                @endcan
                                {{-- Spec 124: despliega la venta asociada (post-venta) o el producto (pregunta). --}}
                                <button type="button" id="btn-mensajeria-contexto" class="btn btn-primary btn-sm text-nowrap">
                                    <i class="fas fa-receipt me-1"></i> Ver venta
                                </button>
                            </div>

                            <div id="mensajeria-mensajes" class="mensajeria-mensajes"></div>

                            <div id="mensajeria-resuelta" class="mensajeria-resuelta d-none">
                                <span><i class="fas fa-check-circle me-1"></i> <span id="mensajeria-resuelta-detalle"></span></span>
                                @can('mensajeria.responder')
                                <button type="button" id="btn-mensajeria-reabrir" class="btn btn-sm mensajeria-btn-secundario text-nowrap">Volver a pendiente</button>
                                @endcan
                            </div>

                            {{-- Spec 126: pendientes del negocio (factura pedida, cambio…). Se ven aunque el bot esté apagado. --}}
                            <div id="mensajeria-gestiones" class="mensajeria-gestiones d-none"></div>

                            {{-- Spec 126: sugerencias del bot, sólo con el bot encendido. Nunca se envían solas. --}}
                            @if ($botActivo)
                            <div id="mensajeria-sugerencia" class="mensajeria-sugerencia d-none">
                                <div id="mensajeria-sugerencias-lista"></div>
                                @can('mensajeria.responder')
                                <button type="button" id="btn-pedir-sugerencia" class="btn btn-sm mensajeria-btn-secundario d-none">
                                    <i class="fas fa-robot me-1"></i> Pedir sugerencia
                                </button>
                                @endcan
                                {{-- Lo que encontró para mensajes ya contestados: sólo para consultar. --}}
                                <details id="mensajeria-contestadas" class="mensajeria-contestadas d-none">
                                    <summary><i class="fas fa-robot me-1"></i> Lo que había encontrado el bot <span id="mensajeria-contestadas-cantidad"></span></summary>
                                    <div id="mensajeria-contestadas-lista"></div>
                                </details>
                            </div>
                            @endif

                            {{-- Compra que hizo el negocio: del otro lado hay un vendedor y ML sólo deja contestarle desde allá. --}}
                            <div id="mensajeria-aviso-compra" class="mensajeria-solo-lectura d-none">
                                <i class="fas fa-truck me-1"></i> Esta es una compra nuestra: al vendedor se le contesta desde Mercado Libre, y la respuesta aparece acá sola.
                            </div>

                            {{-- Reclamo abierto o venta cancelada: Mercado Libre cerró la mensajería de la venta. --}}
                            <div id="mensajeria-aviso-bloqueo" class="mensajeria-solo-lectura d-none">
                                <i class="fas fa-lock me-1"></i> <span id="mensajeria-aviso-bloqueo-texto"></span>
                            </div>

                            {{-- Spec 134: con un reclamo abierto, su recuadro reemplaza el aviso (reclamo-ficha.js). --}}
                            <div id="mensajeria-reclamo" class="reclamo-resumen d-none"></div>

                            @can('mensajeria.responder')
                                <form id="form-responder-mensajeria" class="mensajeria-form-responder">
                                    {{-- La venta está facturada: se puede adjuntar sin depender de la sugerencia. --}}
                                    <div id="mensajeria-factura-disponible" class="mensajeria-factura-disponible d-none"></div>
                                    {{-- Spec 127: facturas que van a salir con el mensaje. --}}
                                    <div id="mensajeria-adjuntos-respuesta" class="mensajeria-facturas d-none"></div>
                                    <div class="mensajeria-input-pill">
                                        <textarea id="mensajeria-texto-respuesta" class="form-control" rows="1"
                                            placeholder="Escribí tu respuesta..." maxlength="2000" required></textarea>
                                        <button type="submit" class="btn btn-primary btn-sm mensajeria-btn-enviar" title="Enviar">
                                            <i class="fas fa-paper-plane"></i>
                                        </button>
                                    </div>
                                    <div class="mensajeria-pie-respuesta">
                                        <small id="mensajeria-enviando" class="d-none" role="status">Enviando…</small>
                                        <small class="mensajeria-contador-caracteres">0 / 2000</small>
                                    </div>
                                </form>
                            @else
                                <div class="mensajeria-solo-lectura">
                                    <i class="fas fa-lock me-1"></i> No tenés permiso para responder mensajes.
                                </div>
                            @endcan
                        </div>
                    </div>

                </div>
            </div>
        </div>

    </div>
</div>

{{-- Spec 124: panel lateral de lectura con la venta asociada / el producto. --}}
<div class="offcanvas offcanvas-end mensajeria-contexto" data-bs-scroll="true" data-bs-backdrop="false" tabindex="-1" id="mensajeria-contexto" aria-labelledby="mensajeria-contexto-titulo">
    <div class="offcanvas-header mensajeria-contexto-header">
        <h5 class="offcanvas-title mb-0" id="mensajeria-contexto-titulo">Venta asociada</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
    </div>
    <div class="offcanvas-body" id="mensajeria-contexto-cuerpo"></div>
</div>

{{-- Al resolver con algo anotado (factura, cambio…): qué quedó hecho y qué sigue pendiente. --}}
@can('mensajeria.responder')
<div class="modal fade" id="modal-mensajeria-resolver" tabindex="-1" aria-labelledby="mensajeria-resolver-titulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="mensajeria-resolver-titulo">¿Esto ya está hecho?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div id="mensajeria-resolver-gestiones"></div>
                <p class="mb-0 mt-3">Destildá lo que todavía falte: va a seguir anotado como pendiente.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-sm mensajeria-btn-resolver" id="btn-mensajeria-resolver-confirmar">Resolver</button>
            </div>
        </div>
    </div>
</div>
@endcan

{{-- Spec 127: foto de un mensaje, agrandada. --}}
<div class="modal fade" id="modal-mensajeria-imagen" tabindex="-1" aria-labelledby="mensajeria-imagen-titulo" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-truncate" id="mensajeria-imagen-titulo"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body text-center"><img id="mensajeria-imagen-grande" alt="" class="mensajeria-imagen-grande"></div>
        </div>
    </div>
</div>

<style>
    /* Vista Mensajería (spec 032) — estilos acotados a esta pantalla. Reutiliza
       los componentes de chat que ya trae el template NexaDash (message-sent/
       message-received/chat-box-area, ver public/css/style.css) en vez de
       reinventarlos; sólo se ajusta el layout propio de la bandeja + panel. */
    .mensajeria-card {
        min-height: 75vh;
        /* Paleta de la pantalla (15/12/2026): azul marino y celeste de marca, con fondos que separan
           las zonas. Todo texto da 4,5:1 o más contra su fondo; si se cambia un color, volver a medir. */
        --msj-navy: #0F1237;
        --msj-celeste: #28ACE3;
        --msj-texto: #1c2430;
        --msj-suave: #4f5b6b;
        --msj-borde: #cfd8e3;
        --msj-superficie: #ffffff;
        --msj-lista: #f6f9fc;
        --msj-lista-activa: #d3ebf8;
        --msj-nueva: #fff1c2;
        --msj-chat: #e4ecf4;
        --msj-comprador: #ffffff;
        --msj-negocio: #1d3f78;
        --msj-sug: #dff2fc;
        --msj-sug-titulo: #0b4f73;
        --msj-persona: #fff0c7;
        --msj-persona-titulo: #6b4700;
        --msj-gestion: #ffe6d6;
        border: 1px solid var(--msj-borde);
    }

    /* Spec 124: conversación con novedades sin abrir, y panel lateral de contexto. */
    .mensajeria-tabla > tbody > tr.mensajeria-fila-nueva > td { background: var(--msj-nueva) !important; box-shadow: inset 4px 0 0 #f0a500; }
    .mensajeria-tabla > tbody > tr.mensajeria-fila-nueva .mensajeria-fila-nombre { font-weight: 700; }
    .mensajeria-contexto { width: 480px !important; max-width: 100vw; }
    .mensajeria-contexto-header { background: #0F1237; border-bottom: 3px solid #28ACE3; }
    .mensajeria-contexto .alert-warning { background: #fff0c7; border: 1px solid #f0a500; color: #5c3d00; }
    .mensajeria-contexto .alert-info { background: #dff2fc; border: 1px solid #28ACE3; color: #0b4f73; }
    .mensajeria-contexto-header .offcanvas-title { color: #fff; }
    [data-theme-version="dark"] .mensajeria-ctx-dato span, [data-theme-version="dark"] .mensajeria-ctx-item small { color: #adb8c6; }
    .mensajeria-ctx-seccion { margin-bottom: 1rem; padding-bottom: 0.75rem; border-bottom: 1px solid var(--bs-border-color, #e6e6e6); }
    .mensajeria-ctx-seccion h6 { font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em; color: var(--primary); margin-bottom: 0.5rem; }
    .mensajeria-ctx-dato { display: flex; justify-content: space-between; gap: 1rem; font-size: 0.85rem; padding: 0.15rem 0; }
    .mensajeria-ctx-dato span { color: #4f5b6b; flex: 0 0 auto; }
    .mensajeria-ctx-dato strong { font-weight: 500; text-align: right; word-break: break-word; }
    .mensajeria-contexto { box-shadow: -6px 0 24px rgba(0, 0, 0, 0.12); }
    .mensajeria-ctx-item { display: flex; justify-content: space-between; gap: 0.75rem; font-size: 0.83rem; padding: 0.35rem 0; border-bottom: 1px dashed var(--bs-border-color, #e6e6e6); }
    .mensajeria-ctx-item:last-of-type { border-bottom: 0; }
    .mensajeria-ctx-item small { display: block; color: #4f5b6b; }
    .mensajeria-ctx-item strong { white-space: nowrap; font-weight: 500; }
    .mensajeria-ctx-lista > div { font-size: 0.83rem; padding: 0.2rem 0; }
    .mensajeria-ctx-total { text-align: right; font-weight: 600; font-size: 0.9rem; margin-top: 0.4rem; }
    .mensajeria-ctx-orden + .mensajeria-ctx-orden { border-top: 3px solid var(--rgba-primary-1, #eee); padding-top: 1rem; }

    .mensajeria-bandeja {
        border-right: 1px solid var(--msj-borde);
        display: flex;
        flex-direction: column;
        max-height: 78vh;
    }

    .mensajeria-bandeja-header {
        padding: 1rem 1rem 0.75rem;
        background: var(--msj-navy);
        color: #fff;
        flex: 0 0 auto;
    }
    .mensajeria-bandeja-header h6 { color: #fff; }
    /* Spec 129: estado siempre a la vista; tipo y gestión en el menú. */
    .mensajeria-estados { display: flex; gap: 0.35rem; margin-top: 0.6rem; }
    .mensajeria-estados button {
        flex: 1 1 auto; padding: 0.3rem 0.5rem; font-size: 0.8125rem; white-space: nowrap;
        color: #fff; background: #3b426f; border: 1px solid transparent; border-radius: 0.4rem;
    }
    .mensajeria-estados button:hover { border-color: var(--msj-celeste); }
    .mensajeria-estados button.activo { background: var(--msj-celeste); color: var(--msj-navy); font-weight: 600; }
    .mensajeria-estados button:focus-visible, .mensajeria-btn-filtros:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
    .mensajeria-estados-cantidad, .mensajeria-filtros-cantidad {
        display: inline-block; min-width: 1.25rem; margin-left: 0.35rem; padding: 0 0.3rem; border-radius: 0.7rem;
        background: #fff; color: var(--msj-navy); font-size: 0.75rem; font-weight: 700; text-align: center;
    }
    .mensajeria-btn-filtros, .mensajeria-btn-filtros:hover, .mensajeria-btn-filtros.show { color: #fff; background: #3b426f; border: 1px solid transparent; }
    .mensajeria-btn-filtros:hover, .mensajeria-btn-filtros.show { border-color: var(--msj-celeste); }
    .mensajeria-filtros-menu { width: 16rem; padding: 1rem; background: var(--msj-superficie); border: 1px solid var(--msj-borde); }
    .mensajeria-filtros-menu .form-label { margin-bottom: 0.25rem; font-size: 0.8125rem; font-weight: 600; color: var(--msj-texto); }
    .mensajeria-sin-resultados { padding: 1.5rem 0.5rem; text-align: center; color: var(--msj-suave); }
    .mensajeria-buscador .input-group-text { background: #fff; color: var(--msj-suave); border-color: #fff; }
    .mensajeria-buscador .form-control { background: #fff; color: var(--msj-texto); border-color: #fff; }
    .mensajeria-buscador .form-control::placeholder { color: var(--msj-suave); }
    .mensajeria-buscador:focus-within { box-shadow: 0 0 0 3px rgba(40, 172, 227, 0.6); border-radius: 0.4rem; }

    .mensajeria-buscador { margin-top: 0.6rem; }

    .mensajeria-lista-wrapper {
        flex: 1 1 auto;
        overflow-y: auto;
        overflow-x: hidden;
        background: var(--msj-lista);
    }

    /* La tabla se estiliza como lista de conversaciones, no como grilla de datos.
       table-layout: fixed es lo que hace funcionar el recorte con "…": con el layout automático la
       celda crece hasta el ancho del texto más largo (white-space: nowrap) y la lista se desbordaba
       con scroll horizontal, con el contenido corrido a la derecha (visto en producción 14/12/2026
       con preguntas reales largas). text-align: left pisa el alineado global de las celdas. */
    .mensajeria-tabla { margin-bottom: 0 !important; table-layout: fixed; width: 100% !important; }
    .mensajeria-tabla > tbody > tr > td { text-align: left !important; overflow: hidden; }
    .mensajeria-tabla > tbody > tr { cursor: pointer; }
    .mensajeria-tabla > tbody > tr > td {
        padding: 0.7rem 1rem;
        border-bottom: 1px solid var(--msj-borde);
        background: var(--msj-lista);
        color: var(--msj-texto);
        vertical-align: middle;
    }
    /* !important: style.css del template pone el fondo de toda celda en "transparent !important". */
    .mensajeria-tabla > tbody > tr:hover > td { background: #e6f1f9 !important; }
    .mensajeria-tabla > tbody > tr.mensajeria-fila-activa > td { background: var(--msj-lista-activa) !important; box-shadow: inset 4px 0 0 var(--msj-celeste); }
    #tabla-mensajeria_wrapper .dataTables_info,
    #tabla-mensajeria_wrapper .dataTables_paginate {
        padding: 0.65rem 1rem;
    }
    #tabla-mensajeria_wrapper .row:last-child {
        margin: 0;
        border-top: 1px solid var(--msj-borde);
    }
    #tabla-mensajeria_wrapper .dataTables_filter,
    #tabla-mensajeria_wrapper .dataTables_length { display: none; }

    .mensajeria-fila {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        min-width: 0;
    }
    .mensajeria-avatar {
        flex: 0 0 auto;
        width: 2.25rem;
        height: 2.25rem;
        border-radius: 50%;
        background: #1d3f78;
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        font-size: 0.85rem;
        text-transform: uppercase;
    }
    /* Un color por comprador (lo elige mensajeria.js según el nombre), para reconocerlo de un vistazo. */
    .mensajeria-avatar.tono-1 { background: #0b6b8f; }
    .mensajeria-avatar.tono-2 { background: #6a3fa0; }
    .mensajeria-avatar.tono-3 { background: #0a6b4f; }
    .mensajeria-avatar.tono-4 { background: #a8380f; }
    .mensajeria-avatar.tono-5 { background: #9c2560; }
    .mensajeria-fila-texto { min-width: 0; flex: 1 1 auto; }
    .mensajeria-fila-nombre {
        font-weight: 600;
        font-size: 0.875rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .mensajeria-fila-preview {
        font-size: 0.78rem;
        color: var(--msj-suave);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .mensajeria-fila-meta {
        flex: 0 0 auto;
        text-align: right;
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 0.25rem;
    }
    .mensajeria-fila-fecha { font-size: 0.72rem; color: var(--msj-suave); white-space: nowrap; }

    .mensajeria-fila-preview i { color: var(--msj-sug-titulo); }
    .mensajeria-badge-estado { font-weight: 600; font-size: 0.72rem; }
    .mensajeria-badge-pendiente { background: #ffd04d; color: #3d2c00; }
    .mensajeria-badge-respondida { background: #b9ead5; color: #07523a; }
    /* Más oscuro que la fila elegida (celeste): si no, la etiqueta se pierde. */
    .mensajeria-badge-resuelta { background: #8fbfe8; color: #0b2540; }
    .mensajeria-badge-cerrada { background: #d5dce5; color: #3b4654; }
    /* Conversación bloqueada por Mercado Libre: el reclamo va en rojo porque baja la reputación. */
    .mensajeria-badge-reclamo { background: #c62828; color: #fff; }
    .mensajeria-badge-bloqueada { background: #5f6b7a; color: #fff; }

    .mensajeria-panel { max-height: 78vh; }

    .mensajeria-vacio {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.75rem;
        flex: 1 1 auto;
        background: var(--msj-chat);
        color: var(--msj-suave);
        padding: 2rem;
    }
    .mensajeria-vacio i { font-size: 2.75rem; color: var(--msj-celeste); }

    .mensajeria-conversacion { min-height: 0; }

    .mensajeria-conversacion-header {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.9rem 1.25rem;
        background: var(--msj-superficie);
        border-bottom: 3px solid var(--msj-celeste);
        flex: 0 0 auto;
    }
    .mensajeria-resuelta {
        flex: 0 0 auto;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.6rem 1.25rem;
        background: var(--msj-superficie);
        border-top: 1px solid var(--msj-borde);
        color: var(--msj-texto);
        font-size: 0.8125rem;
    }
    .mensajeria-subtitulo { color: var(--msj-suave); }
    .mensajeria-conversacion-header .mensajeria-avatar { width: 2.5rem; height: 2.5rem; }

    .mensajeria-mensajes {
        flex: 1 1 auto;
        overflow-y: auto;
        padding: 1.25rem;
        background: var(--msj-chat);
        display: flex;
        flex-direction: column;
        gap: 0.2rem;
    }

    .mensajeria-burbuja-fila {
        display: flex;
        margin-bottom: 0.75rem;
    }
    .mensajeria-burbuja-fila.es-negocio { justify-content: flex-end; }
    .mensajeria-burbuja-fila.es-comprador { justify-content: flex-start; }
    .mensajeria-burbuja-contenido { max-width: 72%; min-width: 0; }

    /* Burbujas estilo WhatsApp, con estilos propios (no dependen de la clase
       .chat-box-area del template, que exigía un ancestro que esta vista no
       tiene). Negocio: azul marino de marca sólido + texto blanco, alineada a
       la derecha. Comprador: gris claro + texto oscuro, alineada a la izquierda. */
    .mensajeria-burbuja-contenido p {
        margin: 0;
        padding: 0.5rem 0.85rem;
        white-space: pre-wrap;
        word-break: break-word;
        font-size: 0.8125rem;
        line-height: 1.4;
    }
    .mensajeria-burbuja-fila.es-negocio .mensajeria-burbuja-contenido p {
        background: var(--msj-negocio);
        color: #fff;
        border-radius: 0.9rem 0.9rem 0.15rem 0.9rem;
    }
    .mensajeria-burbuja-fila.es-comprador .mensajeria-burbuja-contenido p {
        background: var(--msj-comprador);
        color: var(--msj-texto);
        box-shadow: 0 1px 2px rgba(15, 18, 55, 0.18);
        border-radius: 0.9rem 0.9rem 0.9rem 0.15rem;
    }

    .mensajeria-burbuja-hora {
        display: block;
        font-size: 0.7rem;
        color: var(--msj-suave);
        margin-top: 0.2rem;
        padding: 0 0.2rem;
    }
    .mensajeria-burbuja-fila.es-negocio .mensajeria-burbuja-hora { text-align: right; }
    /* Spec 131: respuesta que mandó el bot solo, fuera de horario. */
    .mensajeria-burbuja-automatica { display: block; font-size: .7rem; font-weight: 600; opacity: .8; margin-bottom: .25rem; }

    .mensajeria-separador-fecha {
        align-self: center;
        padding: 0.15rem 0.7rem;
        border-radius: 1rem;
        background: #c9d6e4;
        font-size: 0.72rem;
        font-weight: 600;
        color: #2b3a4d;
        margin: 0.5rem 0 0.75rem;
    }

    .mensajeria-form-responder {
        flex: 0 0 auto;
        padding: 0.85rem 1.25rem 1rem;
        background: var(--msj-superficie);
        border-top: 1px solid var(--msj-borde);
    }
    .mensajeria-input-pill {
        display: flex;
        align-items: flex-end;
        gap: 0.5rem;
        background: #fff;
        border: 1.5px solid #8494a8;
        border-radius: 1.25rem;
        padding: 0.35rem 0.4rem 0.35rem 0.9rem;
    }
    .mensajeria-input-pill:focus-within { border-color: var(--msj-celeste); box-shadow: 0 0 0 3px rgba(40, 172, 227, 0.25); }
    .mensajeria-input-pill textarea.form-control {
        border: 0;
        background: transparent;
        resize: none;
        padding: 0.35rem 0;
        max-height: 6rem;
    }
    .mensajeria-input-pill textarea.form-control:focus { box-shadow: none; }
    .mensajeria-btn-enviar {
        flex: 0 0 auto;
        width: 2.25rem;
        height: 2.25rem;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0;
    }
    .mensajeria-contador-caracteres {
        display: block;
        text-align: right;
        margin-top: 0.25rem;
        color: var(--msj-suave);
        font-size: 0.72rem;
    }

    .mensajeria-pie-respuesta { display: flex; justify-content: space-between; gap: 0.75rem; }
    .mensajeria-pie-respuesta .mensajeria-contador-caracteres { margin-left: auto; }
    #mensajeria-enviando { color: var(--msj-sug-titulo); font-weight: 600; font-size: 0.78rem; margin-top: 0.25rem; }

    /* Spec 127: factura adjunta y archivos del chat. */
    .mensajeria-facturas { display: flex; flex-wrap: wrap; gap: 0.4rem; margin: 0.5rem 0; }
    #mensajeria-adjuntos-respuesta { margin-top: 0; }
    .mensajeria-factura-disponible { display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem 0.6rem; margin-bottom: 0.5rem; color: var(--msj-texto); font-size: 0.8125rem; }
    .mensajeria-factura-disponible .mensajeria-facturas { margin: 0; }
    .mensajeria-factura-disponible .mensajeria-sugerencia-aviso { flex: 1 1 100%; margin-top: 0; }
    .mensajeria-factura { display: inline-flex; align-items: stretch; border: 1px solid #b3261e; border-radius: 0.5rem; overflow: hidden; background: #fff; }
    .mensajeria-factura button { border: 0; background: transparent; color: #a11a13; font-size: 0.8125rem; font-weight: 600; padding: 0.3rem 0.65rem; }
    .mensajeria-factura button:hover, .mensajeria-factura button:focus-visible { background: #a11a13; color: #fff; }
    .mensajeria-factura-quitar { border-left: 1px solid #b3261e !important; }
    .mensajeria-sugerencia-aviso, .mensajeria-archivo-aviso { margin-top: 0.5rem; padding: 0.4rem 0.65rem; border-radius: 0.4rem; background: #fff0c7; border: 1px solid #f0a500; color: #5c3d00; font-size: 0.8125rem; }
    .mensajeria-gestion-aviso { margin-top: 0.25rem; font-weight: 600; }
    .mensajeria-badge-factura { background: #0a6b4f; color: #fff; font-weight: 600; font-size: 0.7rem; }
    .mensajeria-archivo-imagen { display: block; border: 1px solid var(--msj-borde); border-radius: 0.6rem; padding: 0; margin-top: 0.3rem; overflow: hidden; background: var(--msj-superficie); width: 14rem; max-width: 100%; height: 10rem; cursor: zoom-in; }
    .mensajeria-archivo-imagen img { width: 100%; height: 100%; object-fit: cover; }
    .mensajeria-archivo { display: flex; align-items: center; max-width: 100%; margin-top: 0.3rem; padding: 0.5rem 0.75rem; border: 1px solid #6f7f93; border-radius: 0.6rem; background: var(--msj-superficie); color: var(--msj-texto); font-size: 0.8125rem; text-align: left; }
    .mensajeria-archivo span { word-break: break-word; }
    .mensajeria-archivo:hover, .mensajeria-archivo:focus-visible { border-color: var(--msj-celeste); box-shadow: 0 0 0 2px rgba(40, 172, 227, 0.3); }
    .es-negocio .mensajeria-archivo, .es-negocio .mensajeria-archivo-imagen { margin-left: auto; }
    .mensajeria-imagen-grande { max-width: 100%; max-height: 75vh; }

    .mensajeria-solo-lectura {
        flex: 0 0 auto;
        padding: 0.85rem 1.25rem;
        border-top: 1px solid var(--msj-borde);
        color: var(--msj-suave);
        font-size: 0.8125rem;
    }

    .mensajeria-sugerencia {
        flex: 0 0 auto;
        max-height: 17rem;
        overflow-y: auto;
        padding: 0.75rem 1.25rem;
        background: var(--msj-superficie);
        border-top: 1px solid var(--msj-borde);
        color: var(--msj-texto);
        font-size: 0.8125rem;
    }
    .mensajeria-sugerencia-item {
        padding: 0.7rem 0.85rem;
        border-radius: 0.6rem;
        border-left: 4px solid var(--msj-celeste);
        background: var(--msj-sug);
    }
    .mensajeria-sugerencia-item.es-persona, .mensajeria-sugerencia-item.es-error { background: var(--msj-persona); border-left-color: #f0a500; }
    .mensajeria-sugerencia-item.es-neutra { background: var(--msj-lista); border-left-color: #8493a6; }
    .es-neutra .mensajeria-sugerencia-caso { color: var(--msj-texto); }
    .mensajeria-fuentes { margin-top: 0.5rem; color: var(--msj-texto); }
    .mensajeria-fuentes-titulo { font-weight: 600; }
    .mensajeria-fuentes-titulo span { font-weight: 400; color: var(--msj-suave); }
    .mensajeria-fuentes ul { margin: 0.15rem 0 0; padding-left: 1.1rem; list-style: disc; }
    .mensajeria-fuentes li { list-style: disc; overflow-wrap: anywhere; }
    .mensajeria-fuente-dato { white-space: pre-line; }
    .mensajeria-fuentes a { color: var(--msj-sug-titulo); text-decoration: underline; }
    .mensajeria-sugerencia-item + .mensajeria-sugerencia-item { margin-top: 0.6rem; }
    .mensajeria-contestadas summary { cursor: pointer; font-weight: 600; color: var(--msj-texto); border-radius: 0.3rem; }
    .mensajeria-contestadas summary:focus-visible { outline: 2px solid var(--msj-celeste); outline-offset: 2px; }
    #mensajeria-contestadas-lista { margin-top: 0.6rem; }
    #mensajeria-sugerencias-lista:not(:empty) ~ .mensajeria-contestadas { margin-top: 0.7rem; }
    .mensajeria-contestada-mensaje { color: var(--msj-suave); margin-bottom: 0.35rem; overflow-wrap: anywhere; }
    .mensajeria-contestada-usada { font-weight: 400; }
    .mensajeria-sugerencia-caso { font-weight: 700; margin-bottom: 0.4rem; color: var(--msj-sug-titulo); }
    .es-persona .mensajeria-sugerencia-caso { color: var(--msj-persona-titulo); }
    .mensajeria-sugerencia-acciones { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 0.6rem; }
    /* Acción secundaria sobre fondos de color: los btn-outline del template quedan lavados. */
    .mensajeria-btn-resolver, .mensajeria-btn-resolver:hover, .mensajeria-btn-resolver:focus-visible { background: #0a6b4f; border-color: #0a6b4f; color: #fff; }
    .mensajeria-btn-resolver:hover { background: #07523a; }
    .mensajeria-btn-secundario { background: var(--msj-superficie); border: 1px solid #6f7f93; color: var(--msj-texto); }
    .mensajeria-btn-secundario:hover, .mensajeria-btn-secundario:focus-visible { background: var(--msj-navy); border-color: var(--msj-navy); color: #fff; }

    .mensajeria-gestiones {
        flex: 0 0 auto;
        max-height: 11rem;
        overflow-y: auto;
        padding: 0.5rem 1.25rem;
        background: var(--msj-gestion);
        border-top: 1px solid #f0b48f;
        color: var(--msj-texto);
        font-size: 0.8125rem;
    }
    /* Sin nada pendiente deja de llamar la atención. */
    .mensajeria-gestiones.sin-pendientes { background: var(--msj-superficie); border-top-color: var(--msj-borde); }
    .mensajeria-gestion { display: flex; align-items: flex-start; gap: 0.75rem; padding: 0.3rem 0; }
    .mensajeria-gestion-datos { flex: 1 1 auto; min-width: 0; }
    .mensajeria-gestion-mensaje summary { cursor: pointer; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mensajeria-gestion-mensaje summary:focus-visible { outline: 2px solid var(--msj-celeste); outline-offset: 2px; }
    .mensajeria-gestion-detalle { color: var(--msj-texto); margin-top: 0.2rem; white-space: pre-wrap; word-break: break-word; }
    .mensajeria-badge-compra { background: #4b3f8f; color: #fff; font-weight: 600; font-size: 0.7rem; }
    .mensajeria-badge-gestion { background: #b8400c; color: #fff; font-weight: 600; font-size: 0.7rem; }
    .mensajeria-fila-gestiones { display: flex; flex-wrap: wrap; gap: 0.25rem; margin-top: 0.2rem; }

    .mensajeria-sugerencia-texto {
        background: var(--msj-superficie);
        border: 1px solid rgba(40, 172, 227, 0.45);
        border-radius: 0.5rem;
        padding: 0.5rem 0.75rem;
        color: var(--msj-texto);
        line-height: 1.45;
    }

    @media (prefers-reduced-motion: no-preference) {
        .mensajeria-burbuja-fila { animation: mensajeria-aparecer 0.15s ease-out; }
    }
    @keyframes mensajeria-aparecer {
        from { opacity: 0; transform: translateY(4px); }
        to { opacity: 1; transform: translateY(0); }
    }

    @media (min-width: 992px) {
        .mensajeria-bandeja, .mensajeria-panel { min-height: 75vh; }
    }
    @media (max-width: 991.98px) {
        /* Como WhatsApp: primero la lista sola; al tocar una conversación, ésta ocupa toda la pantalla. */
        .mensajeria-encabezado { margin-bottom: 0.5rem !important; }
        .mensajeria-encabezado p { display: none; }
        .mensajeria-card { margin-left: -0.75rem; margin-right: -0.75rem; border-radius: 0; border-left: 0; border-right: 0; }
        .mensajeria-bandeja { max-height: none; border-right: 0; }
        .mensajeria-panel { display: none !important; }

        body.mensajeria-chat-abierto { overflow: hidden; }
        body.mensajeria-chat-abierto .content-body { z-index: 1030; }
        /* --msj-arriba y --msj-alto los pone mensajeria.js: la parte visible, sin lo que tapa el teclado. */
        body.mensajeria-chat-abierto .mensajeria-panel {
            display: flex !important; position: fixed; left: 0; right: 0; top: var(--msj-arriba, 0);
            width: 100%; height: 100vh; height: var(--msj-alto, 100dvh); max-height: none; z-index: 1030;
            background: var(--msj-chat);
        }
        .mensajeria-mensajes { min-height: 0; padding: 1rem 0.75rem; overscroll-behavior: contain; }
        .mensajeria-burbuja-contenido { max-width: 84%; }

        .mensajeria-conversacion-header { flex-wrap: wrap; gap: 0.5rem; padding: 0.5rem 0.75rem; }
        .mensajeria-conversacion-header > .flex-grow-1 { flex: 1 1 0 !important; min-width: 0; }
        /* Los botones, en su propio renglón debajo del nombre. */
        .mensajeria-conversacion-header::after { content: ""; order: 1; flex: 0 0 100%; }
        .mensajeria-conversacion-header > .btn { order: 2; flex: 1 1 0; min-height: 2.5rem; }
        .mensajeria-btn-volver {
            flex: 0 0 auto; width: 2.75rem; height: 2.75rem; margin-left: -0.5rem; padding: 0; border: 0; border-radius: 50%;
            background: transparent; color: var(--msj-texto); font-size: 1.15rem;
        }
        .mensajeria-btn-volver:focus-visible { outline: 2px solid var(--msj-celeste); outline-offset: -2px; }

        .mensajeria-sugerencia { max-height: 32vh; padding: 0.6rem 0.75rem; }
        .mensajeria-gestiones { max-height: 18vh; padding: 0.4rem 0.75rem; }
        .mensajeria-form-responder { padding: 0.5rem 0.75rem; padding-bottom: calc(0.5rem + env(safe-area-inset-bottom)); }
        .mensajeria-resuelta, .mensajeria-solo-lectura { padding-left: 0.75rem; padding-right: 0.75rem; }
        .mensajeria-btn-enviar { width: 2.75rem; height: 2.75rem; } .mensajeria-input-pill { align-items: center; }
        /* Con menos de 16px, el iPhone agranda la pantalla al tocar el campo. */
        .mensajeria-input-pill textarea.form-control, .mensajeria-buscador .form-control { font-size: 16px; }

        /* Escribiendo con el teclado a la vista: sólo el nombre, los mensajes y el cuadro. */
        body.mensajeria-teclado .mensajeria-sugerencia, body.mensajeria-teclado .mensajeria-gestiones,
        body.mensajeria-teclado .mensajeria-conversacion-header > .btn,
        body.mensajeria-teclado .mensajeria-conversacion-header::after { display: none !important; }

        /* Mientras carga, nada de la conversación anterior. */
        .mensajeria-cargando > :not(.mensajeria-conversacion-header):not(.mensajeria-mensajes),
        .mensajeria-cargando .mensajeria-conversacion-header > .btn,
        .mensajeria-cargando .mensajeria-conversacion-header > .badge { display: none !important; }
    }

    /* Tema oscuro: mismas zonas, con la paleta invertida. */
    [data-theme-version="dark"] .mensajeria-card {
        --msj-texto: #e7e9ec;
        --msj-suave: #adb8c6;
        --msj-borde: #39425a;
        --msj-superficie: #1c2338;
        --msj-lista: #1c2338;
        --msj-lista-activa: #1f4560;
        --msj-nueva: #4a3c12;
        --msj-chat: #131829;
        --msj-comprador: #2c3550;
        --msj-sug: #143a50;
        --msj-sug-titulo: #8fd6f5;
        --msj-persona: #43360f;
        --msj-persona-titulo: #ffd97a;
        --msj-gestion: #4a2916;
    }
    [data-theme-version="dark"] .mensajeria-tabla > tbody > tr:not(.mensajeria-fila-activa):hover > td { background: #26304a !important; }
    [data-theme-version="dark"] .mensajeria-card .btn-primary { background: #28ACE3; border-color: #28ACE3; color: #0F1237; }
    [data-theme-version="dark"] .mensajeria-input-pill { background: #131829; }
    [data-theme-version="dark"] .mensajeria-separador-fecha { background: #313b55; color: #dfe5ee; }
    [data-theme-version="dark"] .mensajeria-burbuja-automatica { color: #adb8c6; }
    [data-theme-version="dark"] .mensajeria-buscador .form-control { color: #1c2430; }
    [data-theme-version="dark"] .mensajeria-buscador .input-group-text,
    [data-theme-version="dark"] .mensajeria-buscador .form-control::placeholder { color: #4f5b6b; }
</style>
@endsection

@section('local-js')
<script>
    window.MensajeriaConfig = {
        rutas: {
            datatable: @json(route('mensajeria.datatable')),
            actualizaciones: @json(route('mensajeria.actualizaciones')),
            releer: @json(route('mensajeria.releer')),
            show: @json(url('mensajeria')),
            responder: @json(url('mensajeria')),
            sugerencia: @json(url('mensajeria')),
            estado: @json(url('mensajeria')),
            descartar: @json(url('mensajeria/sugerencias')),
            gestiones: @json(url('mensajeria/gestiones')),
        },
        leyendaAdjunto: @json(trim(\App\Services\MercadoLibre\Mensajeria\RecepcionMensajeMercadoLibre::LEYENDA_ADJUNTO)),
        puedeResponder: @json(auth()->user()->tienePermiso('mensajeria.responder')),
    };
</script>
@include('mensajeria.partials.reclamo-ficha')
@vite(['resources/js/reclamo-ficha.js', 'resources/js/mensajeria.js'])
@endsection
