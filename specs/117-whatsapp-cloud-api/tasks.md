# Tasks: Integración con WhatsApp (Meta) y envío del PDF de Ventas y Presupuestos

**Input**: Design documents from `specs/117-whatsapp-cloud-api/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/ (endpoints-crm.md, webhook-meta.md, graph-api-meta.md), quickstart.md

**Tests**: OBLIGATORIOS (Constitución IV + plan): cada mensaje cuesta y no se puede retirar, y las
credenciales dan control del número. Van antes de la implementación de cada historia y tienen que
fallar primero. Todo contra `Http::fake()`: **nunca** contra Meta real en la suite.

**Organization**: por historia. US1 (conexión) y US2 (envío) son P1; US2 necesita un uso listo, que en
sus tests se siembra directo en la base (no depende de la UI de US3). US3 y US4 son P2 e independientes
entre sí. US5 depende de US1 (estado de conexión).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Migración `database/migrations/2026_12_06_000001_create_wa_configuracion_table.php` según data-model §`wa_configuracion` (FK `actualizada_por` → `users` nullOnDelete).
- [X] T002 [P] Migración `…_000002_create_wa_plantillas_table.php` (unique `meta_id`, unique `(nombre, idioma)`).
- [X] T003 [P] Migración `…_000003_create_wa_usos_plantilla_table.php` (unique `uso`, FK `plantilla_id` nullOnDelete).
- [X] T004 [P] Migración `…_000004_create_wa_mensajes_table.php` (unique `wamid` nullable; índices `(direccion, created_at)`, `estado`, `telefono`, `cliente_id`, `(origen_tipo, origen_id)`; FKs nullOnDelete).
- [X] T005 [P] Migración `…_000005_create_wa_operaciones_log_table.php` (mismas columnas que `tn_rest_operaciones_log`).
- [X] T006 Migración `…_000006_insert_funcion_avanzada_whatsapp.php`: `updateOrInsert` por `clave='whatsapp'` sin pisar `activa` (nombre, descripción, ícono, `orden` = máximo+1, `disponible=true`); `down()` borra la fila. Agregar la misma fila al seeder de funciones avanzadas (`database/seeders/*Funcion*`).
- [X] T007 [P] Enums en `app/Enums/Whatsapp/`: `UsoPlantilla` (`envio_venta`, `envio_presupuesto`; `etiqueta()`, `datos()`, `requiereDocumento()`, `origenTipo()`), `DatoPlantilla` (catálogo + `etiqueta()` + `reemplazo()` neutro), `EstadoMensaje` (`rango()`, `etiqueta()`, `badge()`), `EstadoConexionWhatsapp`.
- [X] T008 Modelos en `app/Models/Integraciones/`: `WhatsappConfiguracion` (`instancia()` crea la fila 1 con `verify_token` aleatorio de 40; casts `encrypted` en `app_secret`/`access_token`/`verify_token`; `$hidden`; `mascara(string $campo)` = `****` + últimos 4; `configurada()`), `WhatsappPlantilla` (casts json), `WhatsappUsoPlantilla` (`listo(): ?string` motivo o null), `WhatsappMensaje` (relaciones cliente/usuario/plantilla; `aplicarEstado(EstadoMensaje, Carbon, array $extra): bool` con la máquina de estados de data-model), `WhatsappOperacionLog` (copia del patrón `TiendanubeRestOperacionLog`: `registrar()`, `sanear()` con `access_token`, `app_secret`, `pin`, `Authorization`, `file`; retención 30 días/5.000).

## Phase 2: Foundational (bloquea todas las historias)

- [X] T009 [P] Test `tests/Unit/Whatsapp/NormalizadorTelefonoTest.php` con los casos de research R9 (incluye ambiguo `seguro=false`, sin área → null, `+54 11…` → inserta 9, extranjero `+34…`, basura → null).
- [X] T010 [P] Test `tests/Feature/Whatsapp/GeneradorPdfTest.php`: `GeneradorPdf::venta()` / `presupuesto()` devuelven bytes que empiezan con `%PDF` y el nombre `Venta-{nro_comprobante}.pdf` / `Presupuesto-{nro_presupuesto}.pdf`; `GET ventas.pdf` y `presupuestos.pdf` siguen respondiendo `inline` con PDF (no cambió la salida existente).
- [X] T011 [P] Test `tests/Unit/Whatsapp/WhatsappMensajeEstadosTest.php`: orden normal, desorden (`read` antes que `delivered`), duplicado, `failed` tras `delivered` ignorado, `failed` tras `sent` aplicado, fechas por transición.
- [X] T012 Implementar `app/Services/Whatsapp/NormalizadorTelefono.php` (R9) hasta que T009 pase.
- [X] T013 Extraer `app/Services/Documentos/GeneradorPdf.php` + `PdfGenerado.php` desde `VentaController::pdf` y `PresupuestoController::pdf` (mismos `load()`, QR, `DatosEmpresa`, vistas); los controladores pasan a usarlo para `stream`. T010 en verde y la suite de PDFs (`--filter=Pdf`) igual que antes.
- [X] T014 Implementar `app/Services/Whatsapp/ClienteWhatsapp.php` + `RespuestaWhatsapp.php` + `Excepciones/WhatsappNoConfigurado.php`: `VERSION_POR_DEFECTO` (confirmar en el changelog oficial la versión vigente al implementar, research R3), métodos de contracts/graph-api-meta.md (`numero()`, `registrar(pin)`, `plantillas()` con paginado, `crearSesionSubida()`, `subirEjemplo()`, `crearPlantilla()`, `subirMedia(bytes, nombre)`, `enviarPlantilla(payload)`), `timeout(30)->connectTimeout(10)` sin reintentos, log saneado por llamada, y detección de caída (`code` 190/10/200 o HTTP 401 → `estado=caida` + `ultimo_error`). Captura `ConnectionException` → respuesta de error "Meta no respondió".
- [X] T015 [P] Implementar `app/Services/Whatsapp/TraductorErroresWhatsapp.php` (códigos de research R12, fallback a `error_data.details`/`message` + código).
- [X] T016 Rutas en `routes/web.php`: grupo `configuracion/whatsapp` (`configuracion.whatsapp.*`) dentro del grupo de Configuración existente; grupo `whatsapp/documentos/{tipo}/{id}` (`whatsapp.documentos.*`) autenticado; `GET|POST webhooks/whatsapp` (`webhooks.whatsapp`) fuera de `auth` con `throttle:240,1`. En `bootstrap/app.php` sumar `'webhooks/whatsapp'` al `except` de CSRF.
- [X] T017 Implementar `WhatsappMensaje::aplicarEstado()` hasta que T011 pase.

**Checkpoint**: migraciones corridas; T009–T011 verdes; PDFs existentes sin cambios.

---

## Phase 3: User Story 1 - Conectar el número (P1) 🎯 MVP

**Goal**: pestaña WhatsApp con credenciales, webhook, guía, probar conexión y registrar número.

**Independent Test**: quickstart §2–3.

### Tests

- [X] T018 [P] [US1] `tests/Feature/Whatsapp/ConfiguracionTest.php`: (a) pestaña visible sólo con la función activa; no-Admin → 403 en todas las rutas `configuracion.whatsapp.*`. (b) guardar credenciales → cifradas en DB (valor crudo ≠ texto plano), `estado` JSON trae `****1234` y **nunca** el token ni el secret completos (buscar el string en toda la respuesta). (c) guardar con secretos vacíos conserva los anteriores. (d) `probar` con `Http::fake` de `GET /{phone_id}` → `conectada` y datos del número guardados. (e) `probar` con error code 190 → `caida` + `ultimo_error` traducido, sin token en el mensaje. (f) `registrar-numero` envía `{"messaging_product":"whatsapp","pin":"123456"}` y el PIN no aparece en `wa_operaciones_log`. (g) PIN inválido (no 6 dígitos) → 422. (h) `regenerar` cambia el `verify_token`.

### Implementation

- [X] T019 [US1] `app/Http/Requests/Whatsapp/GuardarConfiguracionRequest.php` y `RegistrarNumeroRequest.php` (mensajes en castellano; `version_api` regex `^v\d+\.\d+$`).
- [X] T020 [US1] `app/Http/Controllers/Integraciones/WhatsappConfiguracionController.php`: `estado`, `guardar`, `probar`, `regenerarVerifyToken`, `registrarNumero` según contracts/endpoints-crm.md.
- [X] T021 [US1] Vista `resources/views/configuracion/whatsapp/_tab.blade.php` + parciales `_guia.blade.php` (pasos de `docs/investigacion_whatsapp_cloud_api.md` §2, colapsable), `_estado.blade.php` (badge de estado, datos del número, calidad, límite, último webhook), `_credenciales.blade.php` (formulario en modal Bootstrap + AJAX; secretos con placeholder enmascarado), `_webhook.blade.php` (URL `route('webhooks.whatsapp')` + verify token con botones copiar y regenerar), modal "Registrar número". Pestaña y pane en `resources/views/configuracion/index.blade.php` con `data-tab-clave="whatsapp"` (mismo mecanismo de visibilidad que Tiendanube).
- [X] T022 [US1] `resources/js/whatsapp-configuracion.js` (entrada en `vite.config.js`, cargado por la vista de configuración): carga de estado, guardar, probar, regenerar, registrar, copiar; Toastr para todo; sin recargas.

**Checkpoint**: T018 verde; quickstart §2–3 en navegador local.

---

## Phase 4: User Story 2 - Enviar el PDF por WhatsApp (P1)

**Goal**: modal compartido desde fila y detalle de Ventas y Presupuestos.

**Independent Test**: quickstart §6 y §9.

### Tests

- [X] T023 [P] [US2] `tests/Feature/Whatsapp/EnvioDocumentoTest.php` (con uso `envio_presupuesto`/`envio_venta` sembrado listo y `Http::fake` de `/media` y `/messages`): (a) `contexto` devuelve teléfonos conocidos normalizados en orden celular→teléfono→contactos, `telefono_propuesto`, vista previa con datos reales y `envios_anteriores`. (b) `enviar` hace **exactamente** 1 POST a `/media` (multipart con el PDF) y 1 POST a `/messages` con el payload de contracts/graph-api-meta.md (nombre, idioma, header document con `id` y `filename`, parámetros del body en orden del mapa) y crea `wa_mensajes` `aceptado` con `wamid`, `origen_tipo/id`, `origen_etiqueta`, `cuerpo` renderizado, `usuario_id`. (c) Meta responde error 131026 → `ok:false`, mensaje traducido, registro `fallido`. (d) `ConnectionException` → `fallido` "Meta no respondió", sin segundo intento. (e) lock tomado → 409 y ningún POST a Meta. (f) teléfono inválido → 422 sin llamadas. (g) uso sin plantilla aprobada → `contexto.listo=false` con motivo y `enviar` 422. (h) `guardar_en_cliente` actualiza `clientes.telefono_celular` con el E.164; sin tildar no lo toca. (i) permisos: sin `ventas.ver` → 403 para `venta`; con `ventas.ver` sin `presupuestos.ver` → 403 para `presupuesto`; tipo desconocido → 404; función inactiva → 404. (j) variable con dato vacío usa el reemplazo neutro (nunca string vacío). (k) plantilla `named` → parámetros con `parameter_name`.

### Implementation

- [X] T024 [P] [US2] `app/Services/Whatsapp/Documentos/DocumentoEnviable.php` (interfaz: `tipo()`, `id()`, `uso()`, `cliente()`, `etiqueta()`, `url()`, `pdf(): PdfGenerado`, `datos(): array<DatoPlantilla→string>`, `permiso()`), `VentaEnviable.php`, `PresupuestoEnviable.php` (usan `GeneradorPdf`; formato de fecha d/m/Y y total "$ 1.234,56"), `DocumentosEnviables.php` (registro `tipo → clase`, `resolver(tipo, id)` 404 si no existe).
- [X] T025 [P] [US2] `app/Services/Whatsapp/RenderizadorPlantilla.php`: a partir de uso + plantilla + datos devuelve `vistaPrevia()` (cuerpo con variables reemplazadas) y `componentes(mediaId, nombreArchivo)` para el payload; sanea valores (sin saltos de línea/tabs, máx. 4 espacios seguidos); aplica reemplazos neutros.
- [X] T026 [US2] `app/Services/Whatsapp/EnviadorDocumentos.php`: validar conexión/uso/teléfono, `Cache::lock("whatsapp:envio:{tipo}:{id}", 10)`, PDF, `subirMedia`, `enviarPlantilla`, registrar `wa_mensajes` (aceptado/fallido) y, si corresponde, actualizar el celular del cliente.
- [X] T027 [US2] `app/Http/Requests/Whatsapp/EnviarDocumentoRequest.php` y `app/Http/Controllers/Integraciones/WhatsappEnvioController.php` (`contexto`, `enviar`; chequeo de permiso según `DocumentoEnviable::permiso()`; `url_configuracion` sólo para Admin).
- [X] T028 [US2] Vista `resources/views/whatsapp/_modal_enviar_documento.blade.php` (teléfono con Select2 `tags` + `dropdownParent`, aviso si la propuesta no es segura, check "Guardar como celular del cliente", vista previa con el nombre del PDF, tabla de envíos anteriores, bloque "qué falta" cuando `listo=false`) incluido en `layouts/default.blade.php` sólo si la función `whatsapp` está activa.
- [X] T029 [US2] `resources/js/whatsapp-envio.js` (entrada Vite, cargado desde el layout junto al modal): delegación sobre `.js-whatsapp-enviar`, `contexto`, render, envío con botón bloqueado y spinner, toast con el resultado, 409 → toast de "ya se está enviando".
- [X] T030 [US2] Menús y detalle: `resources/views/ventas/_row_actions.blade.php` y `resources/views/presupuestos/_row_actions.blade.php` suman "Enviar por WhatsApp" en el bloque Ver/Imprimir; `resources/views/ventas/detalle.blade.php` y `resources/views/presupuestos/documento.blade.php` suman el botón. Visibles sólo con la función activa (helper `FuncionAvanzada::activa('whatsapp')` cacheado por request).

**Checkpoint**: T023 verde; quickstart §6 y §9 con el número de prueba de Meta.

---

## Phase 5: User Story 3 - Plantillas y usos (P2)

**Goal**: sincronizar, crear sugeridas y asignar plantilla + variables por uso.

**Independent Test**: quickstart §4–5.

### Tests

- [X] T031 [P] [US3] `tests/Feature/Whatsapp/PlantillasTest.php`: (a) sincronizar con paginado `paging.next` guarda/actualiza plantillas, extrae variables positional y named, tipo de encabezado; una que ya no viene queda `ELIMINADA`. (b) crear sugerida: hace sesión de subida + subida (`Authorization: OAuth`, `file_offset: 0`) + `POST message_templates` con el JSON de contracts y la asigna al uso con el mapa 1–4. (c) falla de la subida → `ok:false` con la indicación de crearla a mano. (d) sugerida ya existente → 422. (e) asignar: plantilla no aprobada / sin DOCUMENT / variable sin mapear / dato que no pertenece al uso → 422; válida → `listo`. (f) plantilla `MARKETING` → el uso muestra advertencia de costo. (g) una plantilla asignada que pasa a `PAUSED`/`DISABLED`/`ELIMINADA` por sincronización deja el uso no listo con el motivo, y `enviar` responde 422 (FR-012).

### Implementation

- [X] T032 [US3] `app/Services/Whatsapp/SincronizadorPlantillas.php` (upsert por `meta_id`, parseo de `components`, variables por regex `\{\{\s*([\w]+)\s*\}\}`, marca `ELIMINADA`, `plantillas_sincronizadas_en`).
- [X] T033 [US3] `app/Services/Whatsapp/PlantillasSugeridas.php` (textos de research R8, PDF de ejemplo generado con datos ficticios marcados "EJEMPLO", resumable upload, creación, asignación automática al uso).
- [X] T034 [US3] Acciones en `WhatsappConfiguracionController`: `plantillas`, `sincronizarPlantillas`, `crearSugerida`, `usos`, `asignarUso` + `AsignarUsoRequest.php`.
- [X] T035 [US3] Vistas `configuracion/whatsapp/_plantillas.blade.php` (tabla con estado/categoría/idioma/encabezado/variables/motivo, botón Sincronizar, botones "Crear plantilla sugerida" por uso) y `_usos.blade.php` (una tarjeta por uso con su estado "Listo"/motivo y botón Asignar → modal con Select2 de plantillas aprobadas con DOCUMENT y un Select2 de dato por variable, vista previa con datos de ejemplo). JS en `whatsapp-configuracion.js`.

**Checkpoint**: T031 verde; quickstart §4–5.

---

## Phase 6: User Story 4 - Webhook, estados, entrantes e historial (P2)

**Goal**: recibir eventos firmados, actualizar estados, guardar entrantes, historial de envíos.

**Independent Test**: quickstart §7–8 con eventos simulados firmados.

### Tests

- [X] T036 [P] [US4] `tests/Feature/Whatsapp/WebhookTest.php` (helper que firma el cuerpo crudo con el App Secret): (a) GET con token correcto → 200 `text/plain` con el challenge; incorrecto → 403. (b) POST sin firma / firma inválida / sin App Secret configurado → 403 y nada cambia. (c) statuses `sent`/`delivered`/`read` actualizan con fechas y `pricing`; repetido o desordenado no retrocede; `failed` guarda código y mensaje traducido. (d) status de `wamid` desconocido → 200 sin error. (e) mensaje entrante de texto → `wa_mensajes` entrante `recibido` con `cliente_id` del único cliente cuyo celular coincide; repetido → no duplica; dos clientes con el mismo celular → `cliente_id` null; respuesta a un saliente (`context.id`) hereda el cliente. (f) entrante con imagen/documento guarda `media_id`, `media_mime`, `archivo_nombre`, caption, sin descargar (ninguna llamada HTTP). (g) `message_template_status_update` y `template_category_update` actualizan la plantilla; un `PAUSED` sobre la plantilla asignada deja el uso no listo (FR-012, FR-023). (h) `field` desconocido → 200. (i) se acepta con la función `whatsapp` inactiva. (j) `ultimo_webhook_en` se actualiza sólo con firma válida.
- [X] T037 [P] [US4] `tests/Feature/Whatsapp/HistorialTest.php`: DataTables server-side sólo salientes, filtros por estado y fechas ISO, link al documento de origen, etiqueta snapshot cuando el documento fue eliminado; no-Admin → 403.

### Implementation

- [X] T038 [US4] `app/Services/Whatsapp/ResolutorClientePorTelefono.php` (research R10).
- [X] T039 [US4] `app/Services/Whatsapp/ProcesadorWebhook.php` (contracts/webhook-meta.md; cada ítem en try/catch con `Log::warning`, nunca corta).
- [X] T040 [US4] `app/Http/Controllers/Integraciones/WhatsappWebhookController.php` (`verificar`, `recibir`: firma sobre `getContent()` con `hash_equals`, siempre 200 tras firma válida).
- [X] T041 [US4] Acción `historialData` en `WhatsappConfiguracionController` y vista `configuracion/whatsapp/_historial.blade.php`: DataTables AJAX server-side, responsive, `stateSave`, colvis, `colReorder` (registrar `dataTables.colReorder.min.js` + css en el pagelevel de `config/dz.php` para la pantalla de Configuración), filtros de fecha `data-fecha-ar` con `AppFecha.get`, badges de estado, columna de error.

**Checkpoint**: T036–T037 verdes; quickstart §7–8.

---

## Phase 7: User Story 5 - Mensaje de prueba y aviso de caída (P3)

**Goal**: probar el circuito y avisar cuando la integración se cae.

**Independent Test**: quickstart §3 (alerta) y mensaje de prueba.

### Tests

- [X] T042 [P] [US5] `tests/Feature/Whatsapp/PruebaYCaidaTest.php`: (a) mensaje de prueba con plantilla sin variables envía el payload mínimo y registra `es_prueba=true`, `origen_tipo='prueba'`; con variables completa "Prueba"; con encabezado DOCUMENT sube el PDF de ejemplo. (b) plantilla no aprobada → 422. (c) un envío de documento que recibe code 190 deja la integración `caida`. (d) con `caida`, el resumen de Monitoreo incluye la alerta "WhatsApp: conexión caída" para un usuario con `monitoreo.ver`; tras un `probar` exitoso desaparece.

### Implementation

- [X] T043 [US5] Acción `mensajePrueba` + `MensajePruebaRequest.php` + modal en la pestaña.
- [X] T044 [US5] Alerta en `app/Support/Monitoreo/Alertas.php` / `MonitoreoResumenController` (derivada del estado vigente, mismo mecanismo de "leído" que spec 073: se borra la marca al resolverse).

**Checkpoint**: T042 verde.

---

## Phase 8: Polish & Cross-Cutting

- [X] T045 Correr la suite completa `php artisan test` y comparar con la línea de base de `main` (mismas fallas preexistentes, ninguna nueva).
- [X] T046 Validación en navegador local (Chrome DevTools) de quickstart §1–10 con el número de prueba de Meta; sin errores de consola; Select2 dentro de modales; fechas dd/mm/aaaa; toasts.
- [X] T047 [P] Verificar `docs/documentacion_principal_crm.md` §5.4 y `docs/modelo_datos.md` §8.ter contra lo implementado; anotar cualquier desvío (p. ej. versión final de la API).
- [X] T048 [P] Grep de seguridad: ningún `access_token`/`app_secret`/`pin` en vistas, respuestas JSON, `wa_operaciones_log` ni `storage/logs` tras la validación manual.
- [X] T049 `npm run build` y revisar que `whatsapp-envio.js` sólo se cargue con la función activa.

## Notas de implementación (06/12/2026)

- Validación con `$request->validate()` en los controladores en vez de FormRequests separados (T019,
  T027, T034, T043): son pocas reglas cortas y así quedan junto a la lógica que las usa.
- Agregado no previsto: `App\Services\Whatsapp\NombreCliente` — el teléfono está escrito dentro
  del nombre en ~11.300 de ~19.800 clientes (ver docs §5.4). El modal lo propone, el saludo lo quita y el
  webhook lo usa para reconocer al cliente.
- T046: validado en navegador local sin mandar datos reales a Meta: credenciales falsas → Meta respondió
  190 y la integración quedó "Caída" con el mensaje traducido; asignación de plantilla; modal de envío
  desde Presupuestos y Ventas (teléfono propuesto desde el nombre, vista previa, "qué falta"); webhook
  firmado simulado con `curl` → mensaje entrante asociado al cliente. El envío exitoso real queda para la
  primera prueba con el número de prueba de Meta.

## Dependencies & Execution Order

- Phase 1 → Phase 2 → historias. T013 (generador PDF) antes de T024.
- US1 y US2 en paralelo una vez terminada la Phase 2 (US2 siembra el uso en sus tests).
- US3 y US4 independientes entre sí; ambas tocan `WhatsappConfiguracionController` (no en paralelo dentro del mismo archivo).
- US5 después de US1 (estado de conexión) y US2 (envío que puede caer).
- Polish al final.

## Parallel Example

```text
T002, T003, T004, T005, T007 en paralelo (archivos distintos).
T009, T010, T011 en paralelo (tests).
T024 y T025 en paralelo.
```

## Implementation Strategy

MVP técnico = Phases 1–4 (conexión + envío), validable en local sembrando el uso. **Para producción hacen
falta además US3 y US4**: sin US3 no hay forma de asignar la plantilla desde la pantalla, y sin US4 los
envíos quedan "Enviado" para siempre y los mensajes entrantes se pierden (decisión del negocio: se
guardan). US5 puede ir en el mismo deploy o inmediatamente después.
