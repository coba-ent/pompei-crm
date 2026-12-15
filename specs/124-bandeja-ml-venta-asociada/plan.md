# Implementation Plan: Bandeja de Mercado Libre con venta asociada

**Branch**: `124-bandeja-ml-venta-asociada` | **Date**: 2026-12-14 | **Spec**: [spec.md](spec.md)

## Summary

Prender la bandeja de Mensajería de ML (spec 032) que estaba apagada, hacer que se actualice sola cada
5 s sin perder mensajes, registrar las respuestas dadas fuera del CRM para que el estado sea real, y
agregar un panel lateral que despliega la venta asociada (post-venta) o el producto (preguntas). Más un
comando para traer los últimos 30 días. La IA queda oculta.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JS jQuery (NexaDash) compilado con Vite

**Primary Dependencies**: `ClienteMercadoLibre` (único punto de salida a la API de ML), Yajra DataTables, Bootstrap 5 offcanvas, Toastr

**Storage**: MySQL; 1 columna nueva (`ml_ordenes.ml_pack_id`) y 2 índices

**Testing**: PHPUnit (SQLite en memoria) con `Http::fake`

**Target Platform**: VPS (nginx + php-fpm + worker de colas)

**Project Type**: web (Laravel monolito)

**Performance Goals**: novedades visibles ≤ 5 s; panel < 2 s (p95), envío se completa después

**Constraints**: no marcar nada como leído en ML; no enviar nada a compradores en pruebas; no tocar producción sin OK

**Scale/Scope**: ~3 preguntas/día + mensajes de compras; pocas pestañas abiertas a la vez

## Constitution Check

- **I. Documentación de dominio**: se actualizan `documentacion_principal_crm.md` §6.5 y `modelo_datos.md`
  (`ml_ordenes.ml_pack_id`, índices, `ml_id` de respuestas) antes de tasks. ✅
- **II. Spec-driven**: cadena completa. ✅
- **III. Fiscal (ARCA)**: sólo se **lee** el comprobante fiscal para mostrarlo. ✅
- **IV. Testing**: no hay dinero ni fiscal en juego, pero sí integración externa: tests con `Http::fake`
  para recepción, importación, contexto, envío y respuesta por agente. ✅
- **V. Convenciones Laravel + español**: servicios en `App\Services\MercadoLibre\Mensajeria`, nombres en
  español. ✅
- Reglas de diseño obligatorias: listado con DataTables/AJAX (ya existe); toasts; sin recargas; el panel
  es de lectura (no ABM) → offcanvas. Sin selects ni fechas nuevas. ✅

## Project Structure

```text
specs/124-bandeja-ml-venta-asociada/
├── plan.md, research.md, data-model.md, quickstart.md
├── contracts/bandeja-api.md
├── checklists/requirements.md, checklists/tiempo-real-datos.md
└── tasks.md
```

### Source Code

```text
database/migrations/2026_12_14_000001_add_ml_pack_id_to_ml_ordenes_table.php     # columna + backfill
database/migrations/2026_12_14_000002_add_indices_novedades_mensajeria.php        # índices
app/Services/MercadoLibre/TraductorOrdenes.php                                    # completa ml_pack_id
app/Services/MercadoLibre/Mensajeria/RecepcionMensajeMercadoLibre.php             # respuestas, estado, pack, nombre
app/Services/MercadoLibre/Mensajeria/EnvioRespuestaMercadoLibre.php               # ml_id "{q}-r", ruta de agente
app/Services/MercadoLibre/Mensajeria/ContextoConversacion.php                     # NUEVO: arma el JSON del panel
app/Services/MercadoLibre/Mensajeria/ImportadorHistorialMensajeria.php            # NUEVO
app/Console/Commands/ImportarHistorialMensajeria.php                              # NUEVO
app/Http/Controllers/Integraciones/MercadoLibreMensajeriaWebhookController.php    # reactivar
app/Http/Controllers/Mensajeria/ConversacionController.php                        # actualizaciones, contexto, envio, botActivo
routes/web.php                                                                    # 2 rutas
resources/views/elements/sidebar.blade.php                                        # visible + nombre
resources/views/mensajeria/index.blade.php                                        # botón + offcanvas, IA condicional
resources/js/mensajeria.js                                                        # polling 5 s, append, toast, título, panel
tests/Feature/Mensajeria/*.php                                                    # tests
docs/documentacion_principal_crm.md, docs/modelo_datos.md
```

**Structure Decision**: se extiende el módulo existente; la lógica nueva va en dos servicios
(`ContextoConversacion`, `ImportadorHistorialMensajeria`) para que el controlador quede delgado y el
importador reutilice exactamente la misma normalización que el webhook.

## Riesgos

- Prender el webhook en producción hace que cada notificación de `questions`/`messages` haga una lectura
  a ML (ya era así en el diseño). Volumen bajo.
- El asistente automático de la cuenta sigue contestando; el CRM sólo lo muestra.
- La ruta de agente (R8) no se puede probar contra ML real sin contestar a un comprador: se prueba con
  `Http::fake`; en producción no se contesta nada sin OK.
