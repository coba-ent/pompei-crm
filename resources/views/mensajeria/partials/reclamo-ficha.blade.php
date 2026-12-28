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
