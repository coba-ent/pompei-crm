# Implementation Plan: Integración con WhatsApp (Meta) y envío del PDF de Ventas y Presupuestos

**Branch**: `117-whatsapp-cloud-api` | **Date**: 2026-12-06 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `specs/117-whatsapp-cloud-api/spec.md`

## Summary

Integración directa con la WhatsApp Cloud API de Meta, armada como **base de WhatsApp de la
plataforma** y con Venta/Presupuesto como primeros consumidores:

1. **Configuración** (pestaña WhatsApp de Configuración & Ajustes, función avanzada `whatsapp`):
   credenciales cifradas, URL/token del webhook, guía de Meta, probar conexión, registrar número,
   historial de operaciones saneado.
2. **Plantillas y usos**: sincronización de plantillas de la WABA, creación de las 2 plantillas
   sugeridas (resumable upload para el ejemplo del encabezado), y asignación de plantilla + mapa
   variable→dato por **uso** (enum extensible para Seguimientos).
3. **Envío de documentos**: modal compartido "Enviar por WhatsApp" desde fila y detalle de Venta y
   Presupuesto; PDF del generador común, subido a `/media`, enviado como plantilla con encabezado
   DOCUMENT; registro en `wa_mensajes`.
4. **Webhook** público firmado: estados (máquina de estados sin retroceso), mensajes entrantes
   guardados (sin bandeja), cambios de plantillas.
5. **Prueba, historial y caída**: mensaje de prueba, historial server-side, alerta en la campanita de
   Monitoreo cuando la integración está caída.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JS ES2015+ (jQuery) compilado con Vite

**Primary Dependencies**: `Http` de Laravel (cliente propio `ClienteWhatsapp`), DomPDF ya usado por los PDFs (`Barryvdh\DomPDF\Facade\Pdf`), Yajra DataTables (historial), Select2 (selects del modal y de la asignación), Toastr

**Storage**: MySQL. Tablas nuevas `wa_configuracion`, `wa_plantillas`, `wa_usos_plantilla`, `wa_mensajes`, `wa_operaciones_log`; fila nueva en `funciones_avanzadas` (clave `whatsapp`). Ver [data-model.md](data-model.md)

**Testing**: PHPUnit Feature/Unit con `Http::fake()` (SQLite en memoria): normalizador de teléfonos, firma y verificación del webhook, máquina de estados, idempotencia, envío (payload exacto a Meta), enmascarado de credenciales, permisos. Validación manual local con el **número de prueba de Meta** (sólo envía a números autorizados por el negocio) y eventos de webhook simulados firmados

**Target Platform**: VPS Linux (producción, HTTPS público — imprescindible para el webhook), XAMPP local

**Project Type**: Web app monolítica Laravel + Blade

**Performance Goals**: envío completo (PDF + upload + mensaje) < 10 s típico, timeout 30 s; webhook responde < 1 s

**Constraints**: nunca exponer token/App Secret/PIN (UI, JSON, logs); webhook rechaza firma inválida; sin reintentos automáticos del envío (riesgo de duplicado); procesamiento del webhook tolerante a desorden y duplicados; **no probar contra el número real del negocio sin OK** (las pruebas usan el número de prueba de Meta)

**Scale/Scope**: 5 tablas, ~8 servicios en `app/Services/Whatsapp`, 3 controladores, 1 pestaña de configuración, 1 modal compartido + JS, ~2 menús/vistas tocados por documento, 1 refactor de PDF (generador común)

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principio | Cumple | Nota |
|---|---|---|
| I. Docs de dominio como fuente de verdad | ✅ | Leídos §3.1/§3.2 (menús de fila de Presupuestos/Ventas, "Enviar WhatsApp" deshabilitado en Contagram), §5 (Configuración & Ajustes, tabs por función avanzada), §5.1, §5.2/§5.3 (patrón de integraciones), Monitoreo, y `modelo_datos.md` §2 (teléfonos de `clientes`/`cliente_contactos`), §8 y §11 (tablas de integraciones). Antes de `tasks` se agregan §5.4 (WhatsApp, divergencia deliberada) a la doc principal y §8.ter (`wa_*`) al modelo. |
| II. Spec-driven | ✅ | Cadena completa specify→analyze. |
| III. Corrección fiscal | ✅ N/A | No toca comprobantes, CAE ni numeración: sólo envía el PDF ya existente. El refactor del PDF a un generador común se cubre con un test de igualdad de bytes/vista para no alterar el documento fiscal. |
| IV. Testing donde hay dinero | ✅ | No hay importes calculados, pero cada mensaje **cuesta** y es irreversible: tests obligatorios de payload enviado, no-duplicación (doble clic, webhook repetido) y validación de teléfono/variables. |
| V. Convenciones Laravel + español | ✅ | Tablas `wa_` (mismo criterio que `ml_`/`tn_`), modelos en `App\Models\Integraciones`, servicios en `App\Services\Whatsapp`, nombres en español. |

Reglas de diseño de `CLAUDE.md`: historial con DataTables server-side + stateSave + colvis + colReorder;
alta/edición/envío por modales + AJAX sin recargar; Toastr para notificaciones; Select2 para los
selects dinámicos (teléfonos conocidos, plantillas, datos por variable) con `dropdownParent`; fechas
del filtro del historial con `data-fecha-ar`; la vista previa del PDF (si se ofrece) con
`window.AppPdf.abrir`.

**Divergencia deliberada**: Contagram tiene "Enviar WhatsApp" deshabilitado y sin pantalla relevable;
toda esta integración es diseño propio (igual que §5.2/§5.3), documentado en §5.4.

**Resultado**: PASA.

## Project Structure

### Documentation (this feature)

```text
specs/117-whatsapp-cloud-api/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── endpoints-crm.md        # rutas internas (config, envío, historial)
│   ├── webhook-meta.md         # GET/POST /webhooks/whatsapp
│   └── graph-api-meta.md       # llamadas salientes a Meta (payloads exactos)
├── checklists/
│   ├── requirements.md
│   └── integracion.md
└── tasks.md
```

### Source Code (repository root)

```text
app/
├── Enums/Whatsapp/
│   ├── UsoPlantilla.php           # envio_venta, envio_presupuesto (+ datos permitidos por uso)
│   ├── DatoPlantilla.php          # catálogo cerrado de datos + reemplazo neutro
│   ├── EstadoMensaje.php          # aceptado/enviado/entregado/leido/fallido/recibido + rango
│   └── EstadoConexionWhatsapp.php # no_configurada/conectada/caida
├── Models/Integraciones/
│   ├── WhatsappConfiguracion.php  # fila única, casts encrypted, enmascarado
│   ├── WhatsappPlantilla.php
│   ├── WhatsappUsoPlantilla.php
│   ├── WhatsappMensaje.php
│   └── WhatsappOperacionLog.php   # registrar()/sanear()/depurar (patrón TiendanubeRestOperacionLog)
├── Services/Documentos/
│   ├── GeneradorPdf.php           # venta()/presupuesto() → PdfGenerado (refactor de los controladores)
│   └── PdfGenerado.php
├── Services/Whatsapp/
│   ├── ClienteWhatsapp.php        # HTTP a Graph + log + detección de caída
│   ├── RespuestaWhatsapp.php / Excepciones/
│   ├── TraductorErroresWhatsapp.php
│   ├── NormalizadorTelefono.php
│   ├── SincronizadorPlantillas.php
│   ├── PlantillasSugeridas.php    # textos + resumable upload + creación + asignación
│   ├── RenderizadorPlantilla.php  # vista previa y components[] a partir de uso + datos
│   ├── Documentos/
│   │   ├── DocumentoEnviable.php  # interfaz
│   │   ├── VentaEnviable.php
│   │   ├── PresupuestoEnviable.php
│   │   └── DocumentosEnviables.php# resolver tipo+id → DocumentoEnviable (+ permiso requerido)
│   ├── EnviadorDocumentos.php     # orquesta: validar, PDF, /media, /messages, registrar
│   ├── ProcesadorWebhook.php      # statuses, messages, template updates
│   └── ResolutorClientePorTelefono.php
├── Http/Controllers/Integraciones/
│   ├── WhatsappConfiguracionController.php  # config, probar, registrar, plantillas, usos, prueba, historial
│   ├── WhatsappEnvioController.php          # contexto + enviar documento
│   └── WhatsappWebhookController.php
├── Http/Requests/Whatsapp/ (GuardarConfiguracion, RegistrarNumero, AsignarUso, EnviarDocumento, MensajePrueba)
database/migrations/ (5 tablas + fila funciones_avanzadas)
resources/views/configuracion/whatsapp/_tab.blade.php (+ parciales: guía, estado, plantillas, usos, historial, modales)
resources/views/whatsapp/_modal_enviar_documento.blade.php
resources/js/whatsapp-configuracion.js
resources/js/whatsapp-envio.js         # modal compartido; ventas/presupuestos sólo disparan `data-*`
routes/web.php                         # grupo configuracion.whatsapp.*, whatsapp.documentos.*, webhook
bootstrap/app.php                      # CSRF except 'webhooks/whatsapp'
app/Support/Monitoreo/Alertas.php + MonitoreoResumenController  # alerta "WhatsApp caído"
tests/Feature/Whatsapp/*, tests/Unit/Whatsapp/NormalizadorTelefonoTest.php
```

**Structure Decision**: monolito Laravel existente; la integración vive en su propio namespace
(`Whatsapp`) y **no** conoce Ventas/Presupuestos salvo por los adaptadores `*Enviable`. Seguimientos
reutilizará `ClienteWhatsapp`, `WhatsappMensaje`, `UsoPlantilla`, `RenderizadorPlantilla` y el webhook
sin modificarlos estructuralmente.

## Flujo de envío (resumen)

1. `GET whatsapp/documentos/{tipo}/{id}` → `DocumentosEnviables` resuelve y chequea permiso → devuelve
   teléfonos conocidos normalizados, propuesta, vista previa (`RenderizadorPlantilla`), envíos
   anteriores, `listo` + motivo si falta algo.
2. `POST whatsapp/documentos/{tipo}/{id}/enviar` `{telefono, guardar_en_cliente}` → `EnviadorDocumentos`:
   valida conexión/uso/teléfono → **lock** `whatsapp:envio:{tipo}:{id}` (10 s, contra doble clic) →
   `GeneradorPdf` → `POST /media` → `POST /messages` con `components` → crea `wa_mensajes`
   (`aceptado` con `wamid`, o `fallido` con error traducido) → JSON para el toast.
3. Webhook actualiza el estado después (R6).

## Complexity Tracking

| Violation | Why Needed | Simpler Alternative Rejected Because |
|---|---|---|
| Catálogo de usos/datos en vez de plantillas fijas | SC-007: Seguimientos debe sumar usos sin rehacer la pantalla ni migrar | Plantillas con nombre fijo en código: obliga a crear exactamente esas en Meta y no sirve para otros usos |
| Resumable Upload para crear plantillas | Meta exige un ejemplo del encabezado DOCUMENT al crear la plantilla | Sólo creación manual: posible y documentada como fallback, pero deja al negocio el paso más propenso a error |
