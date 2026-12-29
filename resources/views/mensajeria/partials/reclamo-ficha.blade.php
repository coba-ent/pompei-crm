{{--
    Spec 134 — ficha de un reclamo de Mercado Libre (la pinta resources/js/reclamo-ficha.js). Se usa en la bandeja
    (conversación bloqueada por el reclamo, aviso de la barra superior) y en la pantalla Reclamos.
--}}
<div class="modal fade" id="modal-reclamo-ficha" tabindex="-1" aria-hidden="true" aria-labelledby="modal-reclamo-ficha-titulo">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-reclamo-ficha-titulo">Reclamo de Mercado Libre</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="modal-reclamo-ficha-cuerpo">
                <p class="text-muted text-center py-4 mb-0"><i class="fas fa-spinner fa-spin me-1"></i> Cargando el reclamo…</p>
            </div>
        </div>
    </div>
</div>

{{-- Spec 136: confirmación de lo que mueve plata (aceptar devolución, reembolso, revisión). --}}
<div class="modal fade" id="modal-reclamo-accion" tabindex="-1" aria-hidden="true" aria-labelledby="modal-reclamo-accion-titulo">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-reclamo-accion-titulo">Confirmar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body small" id="modal-reclamo-accion-cuerpo"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-sm btn-primary" id="btn-reclamo-accion-confirmar">Confirmar</button>
            </div>
        </div>
    </div>
</div>

<script>
    window.ReclamoFichaConfig = {
        base: @json(url('mensajeria/reclamos')),
        bandeja: @json(route('mensajeria.index')),
    };
</script>

<style>
    .reclamo-ficha-datos { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: .5rem 1rem; margin-bottom: .75rem; }
    .reclamo-ficha-datos dt { font-size: .7rem; text-transform: uppercase; letter-spacing: .03em; color: #6c757d; font-weight: 600; margin: 0; }
    .reclamo-ficha-datos dd { margin: 0; font-size: .85rem; }
    .reclamo-ficha-ml { background: #fff8e1; border: 1px solid #ffe08a; border-radius: .5rem; padding: .6rem .75rem; font-size: .85rem; margin-bottom: .75rem; }
    .reclamo-ficha-ml strong { display: block; }
    .reclamo-ficha-mensajes { display: flex; flex-direction: column; gap: .5rem; margin: .5rem 0 1rem; }
    .reclamo-msj { max-width: 85%; padding: .5rem .75rem; border-radius: .6rem; font-size: .85rem; background: #f1f3f5; align-self: flex-start; white-space: pre-wrap; word-break: break-word; }
    .reclamo-msj-pompei { background: #e3f2fd; align-self: flex-end; }
    .reclamo-msj-ml { background: #fff3cd; align-self: center; max-width: 95%; }
    .reclamo-msj-meta { font-size: .7rem; color: #6c757d; margin-bottom: .2rem; white-space: normal; }
    .reclamo-msj-adjuntos { display: flex; flex-wrap: wrap; gap: .35rem; margin-top: .35rem; white-space: normal; }
    .reclamo-ficha-responder { border-top: 1px solid #e9ecef; padding-top: .75rem; }
    .reclamo-ficha-archivos .badge { font-weight: 500; }
    .reclamo-ficha-aviso { background: #f1f3f5; border-radius: .5rem; padding: .6rem .75rem; font-size: .85rem; color: #495057; }
    .reclamo-resumen { background: #fdecea; border: 1px solid #f5c2c0; border-radius: .5rem; padding: .6rem .75rem; margin: 0 1rem .5rem; font-size: .85rem; }
    .reclamo-resumen-titulo { font-weight: 600; color: #c62828; }
    .reclamo-ficha-bot { background: #dff2fc; border: 1px solid #9fd8f2; color: #0b4f73; border-radius: .5rem; padding: .5rem .75rem; font-size: .85rem; margin-bottom: .75rem; }
    .reclamo-ficha-bot-no { background: #f1f3f5; border-color: #dee2e6; color: #495057; }
    .reclamo-propuesta { border: 1px solid #28ACE3; background: rgba(40, 172, 227, .07); border-radius: .5rem; padding: .6rem .75rem; margin-bottom: .75rem; font-size: .85rem; }
    .reclamo-propuesta-texto { font-weight: 600; color: #0b4f73; }
    .reclamo-propuesta-nota { color: #6c757d; }
    .reclamo-badge-bot { background: #dff2fc; color: #0b4f73; font-weight: 600; }
    .reclamo-panel-titulo { font-weight: 700; margin-bottom: .5rem; }
    [data-theme-version="dark"] .reclamo-ficha-bot, [data-theme-version="dark"] .reclamo-badge-bot { background: #173a52; border-color: #28597a; color: #cfe9f7; }
    [data-theme-version="dark"] .reclamo-ficha-bot-no { background: #2a2f37; border-color: #3a404a; color: #ced4da; }
    [data-theme-version="dark"] .reclamo-propuesta { background: rgba(40, 172, 227, .12); }
    [data-theme-version="dark"] .reclamo-propuesta-texto { color: #9fd8f2; }
    [data-theme-version="dark"] .reclamo-propuesta .btn-outline-primary { color: #9fd8f2; border-color: #4a9cc4; }
    [data-theme-version="dark"] .reclamo-propuesta .btn-outline-primary:hover { background: #28597a; color: #fff; }
    [data-theme-version="dark"] .reclamo-propuesta-nota { color: #adb5bd; }
    [data-theme-version="dark"] .reclamo-msj { background: #2a2f37; }
    [data-theme-version="dark"] .reclamo-msj-pompei { background: #1d3a57; }
    [data-theme-version="dark"] .reclamo-msj-ml, [data-theme-version="dark"] .reclamo-ficha-ml { background: #4a3f1a; border-color: #6b5a1f; }
    [data-theme-version="dark"] .reclamo-resumen { background: #3a1f1f; border-color: #6b2b2b; }
    [data-theme-version="dark"] .reclamo-ficha-aviso { background: #2a2f37; color: #ced4da; }
</style>
<style>
    /* El visor de archivos se abre encima de la ficha. */
    #modal-pdf { z-index: 1065; }
    .modal-backdrop + .modal-backdrop { z-index: 1060; }
</style>
