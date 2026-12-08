# Tasks: Seguimientos por WhatsApp (presupuestos pendientes y recordatorio de recambio)

**Input**: Design documents from `specs/118-seguimientos-whatsapp/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/endpoints-crm.md, quickstart.md

**Tests**: obligatorios (constitución IV): cada mensaje es pago e irreversible. Se escriben antes de
cada implementación y deben fallar primero. SQLite en memoria + `Http::fake()` + `Carbon::setTestNow()`.

**Organization**: por historia de usuario (spec.md): US1 botón (P1), US2 regla (P2), US3 recambio
(P2), US4 pantalla (P2), US5 configuración (P3).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Crear rama `118-seguimientos-whatsapp` desde `main` y verificar que `php artisan test tests/Feature/Whatsapp tests/Unit/Whatsapp` está en verde antes de tocar nada
- [X] T002 [P] Registrar `resources/js/seguimientos.js` y `resources/js/seguimiento-programar.js` en `vite.config.js` (input) y la página `seguimientos` en el `pagelevel` de `config/dz.php` (DataTables, colReorder, Select2, igual que `presupuestos`)

---

## Phase 2: Foundational (bloquea a todas las historias)

- [X] T003 Migración `database/migrations/2026_12_08_000001_create_seguimientos_tables.php`: `seguimientos_configuracion` (+ fila única con defaults), `productos_recambio`, `recambio_clientes`, `seguimientos` (con `clave_programado` única nullable e índices de data-model.md) y columnas `no_enviar_seguimientos*` en `clientes`
- [X] T004 [P] Enums en `app/Enums/Seguimientos/`: `TipoSeguimiento`, `EstadoSeguimiento` (con `etiqueta()` y `badge()`), `OrigenSeguimiento`, `MotivoSeguimiento` (con `etiqueta()` legible, lista completa de data-model.md)
- [X] T005 [P] Modelos en `app/Models/Seguimientos/`: `Seguimiento` (casts, relaciones cliente/presupuesto/productoRecambio/venta/mensaje/respuesta/reintentoDe/creadoPor, scopes `programados()`, `vencidos($ahora)`, accesor `estadoVisible()` combinando `wa_mensajes.estado` y `respondido_en`), `SeguimientoConfiguracion::actual()`, `ProductoRecambio`, `RecambioCliente`; `Cliente` suma casts de `no_enviar_seguimientos*`
- [X] T006 [P] Ampliar `app/Enums/Whatsapp/UsoPlantilla.php` (casos `SeguimientoPresupuesto`, `RecordatorioRecambio`; `datos()`, `requiereDocumento()`, `cuerpoSugerido()`, `mapaSugerido()` y nuevo `categoriaSugerida()` = MARKETING para ambos, UTILITY para los de la spec 117) y `app/Enums/Whatsapp/DatoPlantilla.php` (`DiasDesdeEmision`, `ProductoNombre`, `FechaUltimaCompra` con etiqueta y reemplazo)
- [X] T007 Usar `categoriaSugerida()` al crear plantillas sugeridas en `app/Services/Whatsapp/PlantillasSugeridas.php` (hoy fija UTILITY) y crear sin encabezado DOCUMENT cuando el uso no `requiereDocumento()`; verificar que Configuración → WhatsApp → Usos lista los dos usos nuevos (itera `UsoPlantilla::cases()`; si no, ajustar `resources/js/whatsapp-configuracion.js`)
- [X] T008 Test `tests/Unit/Whatsapp/PlantillasSugeridasCategoriaTest.php`: payload a Meta de las dos sugeridas nuevas en categoría MARKETING; la de recambio sin componente HEADER; las de la spec 117 siguen UTILITY
- [X] T009 `app/Services/Whatsapp/EnviadorDocumentos.php`: si el uso no `requiereDocumento()` no genera ni sube PDF y arma componentes sin header; acepta `$usuario` nulo (envío del sistema). El origen del mensaje sigue saliendo de `tipo()`/`id()` del adaptador (el de recambio devuelve `recambio` + id del seguimiento), sin parámetros nuevos. Test en `tests/Feature/Whatsapp/EnvioSinDocumentoTest.php` (un solo POST a `/messages`, ninguno a `/media`)
- [X] T010 [P] `app/Services/Seguimientos/VentanaEnvio.php`: `abierta(Carbon $ahoraUtc)`, `proximaApertura(Carbon)`, `fechaDesdeDia(Carbon $dia)` (10:00 AR → UTC), `cupoRestanteHoy()` (envíos automáticos del día AR); test `tests/Unit/Seguimientos/VentanaEnvioTest.php` (bordes 8:59/9:00/20:00, domingo, cambio de día AR vs UTC a las 21:00)
- [X] T011 [P] `app/Services/Seguimientos/VerificadorVigencia.php`: devuelve null o el `MotivoSeguimiento` por el que ya no corresponde (presupuesto convertido/rechazado/aceptado/eliminado, cliente `no_enviar_seguimientos`, producto sin recambio, integrante excluido, venta eliminada); test `tests/Unit/Seguimientos/VerificadorVigenciaTest.php`
- [X] T012 `app/Services/Seguimientos/ProgramadorSeguimientos.php`: `programar()`, `reprogramar()`, `cancelar(motivo)`, `reintentar()` manejando `clave_programado` (fija al programar, null al salir de programado/enviando) y capturando la violación de unicidad como "ya hay uno programado"
- [X] T013 Adaptadores en `app/Services/Seguimientos/Enviables/`: `SeguimientoPresupuestoEnviable` (envuelve `PresupuestoEnviable`, uso `seguimiento_presupuesto`, suma `dias_desde_emision`) y `RecordatorioRecambioEnviable` (uso `recordatorio_recambio`, sin PDF, datos cliente/producto/fecha última compra, origen `recambio` + id del seguimiento)
- [X] T014 `app/Services/Seguimientos/EnviadorSeguimientos.php`: verificación de vigencia → cancelar; resolución de teléfono (elegido o `TelefonosCliente` propuesto seguro; si no → `omitido sin_telefono`); uso sin plantilla aprobada → sigue programado con aviso; reclamo atómico `programado→enviando` (R2); llamada a `EnviadorDocumentos`; resultado → `enviado`/`fallido` con `wa_mensaje_id`, `motivo_detalle`, liberando `clave_programado`; método `liberarInterrumpidos()` (>10 min en `enviando` → `fallido interrumpido`)
- [X] T015 Comando `app/Console/Commands/ProcesarSeguimientos.php` (`seguimientos:procesar {--sin-enviar}`): sale si función `whatsapp` inactiva o integración no conectada; corre reconciliadores (inyectados, vacíos hasta US2/US3), `liberarInterrumpidos()`, y envía vencidos en orden de `programado_para` mientras la ventana esté abierta y haya cupo. Registrar en `bootstrap/app.php` `everyMinute()->withoutOverlapping()`
- [X] T016 Permisos `seguimientos.ver` y `seguimientos.gestionar` (módulo `seguimientos`) en `database/seeders/PermisoSeeder.php`, sin asignarlos a roles
- [X] T017 Test `tests/Feature/Seguimientos/ProcesarSeguimientosTest.php`: vencido se envía una vez con payload exacto (PDF, uso, variables) y `wa_mensajes.origen_tipo = presupuesto`; dos corridas seguidas y "reclamo" concurrente simulado → un solo POST; fuera de ventana no sale; tope diario corre el resto; sin teléfono → omitido sin llamar a Meta; error de Meta → fallido sin reintento; integración caída → nada sale y queda programado; `enviando` viejo → fallido interrumpido

**Checkpoint**: motor probado sin UI.

---

## Phase 3: User Story 1 - Programar el seguimiento de un presupuesto con un botón (P1) 🎯 MVP

**Goal**: botón en fila/detalle del presupuesto que programa un seguimiento que sale solo y se cancela si el presupuesto deja de calificar.

**Independent Test**: quickstart.md, tests 1–3 y validación manual 1–2.

- [X] T018 [P] [US1] Test `tests/Feature/Seguimientos/ProgramarPresupuestoTest.php`: contexto (teléfonos, vista previa con marca de nombre, programado existente); programar 48h/72h/7d/fecha (hora exacta guardada en UTC); segundo → 409 con el existente; presupuesto con venta/rechazado/eliminado → 422; sin permiso `seguimientos.gestionar` o `presupuestos.ver` → 403; función inactiva → 404; teléfono con `+54 9` implícito
- [X] T019 [P] [US1] Test `tests/Feature/Seguimientos/CancelacionPresupuestoTest.php`: convertir en venta, rechazar, aceptar y eliminar el presupuesto cancelan el programado con su motivo (observer) y, con el observer deshabilitado, el comando igual lo cancela al vencer sin llamar a Meta
- [X] T020 [US1] `app/Http/Controllers/Seguimientos/SeguimientoPresupuestoController.php` (`contexto`, `programar`) según contracts/endpoints-crm.md, reutilizando `TelefonosCliente`, `NormalizadorTelefono::paraEnvio`, `NombreCliente` y el renderizado con marca de la spec 117
- [X] T021 [US1] `app/Observers/PresupuestoSeguimientoObserver.php` (`updated`: `venta_id` seteado o estado `rechazado`/`aceptado`; `deleted`) registrado en `app/Providers/AppServiceProvider.php`
- [X] T022 [US1] Rutas en `routes/web.php` (`seguimientos.presupuesto.contexto/programar`) con middleware `permiso:seguimientos.gestionar`; `presupuestos.ver` chequeado en el controlador
- [X] T023 [US1] Modal compartido `resources/views/seguimientos/_modal_programar.blade.php` (cuándo: 48 h / 72 h / 7 días / fecha con `data-fecha-ar` + hora `type="time"`; teléfono con `+54 9` fijo y lista de conocidos; nombre para el saludo; vista previa en vivo; bloque "ya programado" con Cambiar fecha / Cancelar) incluido en `layouts/default.blade.php` sólo con la función activa
- [X] T024 [US1] `resources/js/seguimiento-programar.js`: abre con `.js-seguimiento-programar[data-id]`, carga contexto, arma `fecha_hora` con `AppFecha.get` + hora, envía por AJAX, Toastr, maneja 409 mostrando el existente, refresca la tarjeta del detalle si está en pantalla; cargado globalmente con `@vite` en `resources/views/layouts/default.blade.php`, igual que `whatsapp-envio.js`
- [X] T025 [US1] "Programar seguimiento" en `resources/views/presupuestos/_row_actions.blade.php` y `resources/views/presupuestos/documento.blade.php` (con `@can('seguimientos.gestionar')` y función `whatsapp` activa; deshabilitado con tooltip si el presupuesto ya pasó a venta)
- [X] T026 [US1] Tarjeta "Seguimiento" en `resources/views/presupuestos/documento.blade.php`: programado (fecha, teléfono, quién) con Cambiar fecha / Cancelar, y la lista de seguimientos ya enviados/cancelados del presupuesto con su estado visible (FR-012) (endpoints de US4 `reprogramar`/`cancelar`, adelantados en T027)
- [X] T027 [US1] Endpoints `cancelar` y `reprogramar` de `app/Http/Controllers/Seguimientos/SeguimientoController.php` + rutas (`permiso:seguimientos.gestionar`), con test en `tests/Feature/Seguimientos/AccionesSeguimientoTest.php` (sólo sobre `programado`, 422 en otro estado)

**Checkpoint**: MVP usable: programar, salir solo, cancelarse solo.

---

## Phase 4: User Story 2 - Regla automática para presupuestos (P2)

**Goal**: "a los N días, si sigue pendiente y sin venta" sólo hacia adelante.

**Independent Test**: quickstart.md test 6.

- [X] T028 [P] [US2] Test `tests/Feature/Seguimientos/ReglaPresupuestosTest.php`: sólo presupuestos con `created_at >= regla_activada_en`; importe mínimo; programa a emisión + N a las 10:00 AR; emisión vieja → próxima apertura; no duplica el del botón ni re-crea si ya hubo uno de origen regla (aun cancelado); desactivar cancela sólo los de origen `regla`; reactivar renueva el corte
- [X] T029 [US2] `app/Services/Seguimientos/ReconciliadorRegla.php` (R7) inyectado en el comando de T015
- [X] T030 [US2] Al guardar la configuración: activar fija `regla_activada_en`; desactivar cancela con `regla_desactivada` (en `app/Services/Seguimientos/ConfiguracionSeguimientos.php`, usado por el controlador de US5)

---

## Phase 5: User Story 3 - Recordatorio de recambio (P2)

**Goal**: productos con recambio, recordatorios por compra y lista manual.

**Independent Test**: quickstart.md test 7 y validación manual 4.

- [X] T031 [P] [US3] Test `tests/Feature/Seguimientos/RecambioTest.php`: venta nueva (manual y de Mercado Libre) → programado a emisión + intervalo 10:00 AR; segunda compra reprograma (uno solo); venta eliminada recalcula desde la anterior o cancela; cliente comodín no genera; excluido no vuelve por compras; manual con fecha propia; tras enviar se programa el siguiente; cambiar intervalo recalcula sólo los de compra; desmarcar producto cancela; "incluir anteriores" programa futuros y marca vencidos `vencido_pendiente` sin programarlos; aceptar vencidos programa en la fecha elegida
- [X] T032 [US3] `app/Services/Seguimientos/ReconciliadorRecambio.php` (R8: última venta válida por cliente desde `desde`, integrantes, un programado por cliente-producto, comodín por `NombreCliente::esGenerico` hecho público) inyectado en el comando; `incluirAnteriores(ProductoRecambio)`, `aceptarVencidos()` y `recalcularIntervalo(ProductoRecambio)` (FR-021b: recalcula sólo los programados de origen compra)
- [X] T033 [US3] En `EnviadorSeguimientos` (T014): tras enviar un recordatorio, programar el siguiente a `enviado + intervalo` si el integrante sigue activo
- [X] T034 [US3] `app/Http/Controllers/Seguimientos/RecambioController.php` (productos, integrantes data/agregar/quitar/restaurar, vencidos/aceptar) + rutas con `admin`, según contracts
- [X] T035 [US3] Pestaña `resources/views/seguimientos/_tab_recambio.blade.php`: productos con recambio (Select2 con `ajax` a `productos.opciones`, intervalo, "Incluir compras anteriores"), tabla de integrantes por producto (DataTables server-side, stateSave/colvis/colReorder) con filtros activos/excluidos/vencidos, modal de agregar cliente (Select2 ajax, fecha `data-fecha-ar`, teléfono `+54 9`), acción de aceptar vencidos en lote; lógica en `resources/js/seguimientos.js`

---

## Phase 6: User Story 4 - Pantalla Seguimientos (P2)

**Goal**: ver y gestionar todo lo programado y enviado.

**Independent Test**: quickstart.md test 8–9 y validación manual 5.

- [X] T036 [P] [US4] Test `tests/Feature/Seguimientos/PantallaSeguimientosTest.php`: data con filtros estado/tipo/origen/cliente/fechas, estado visible combinado, KPIs; "Enviar ahora" ignora ventana y tope y respeta vigencia y reclamo (409 si otro lo envía); reintentar crea uno nuevo vinculado (y propone +24 h si fue `limite_marketing`); marcar "No enviar seguimientos" cancela programados; permisos ver/gestionar; función inactiva → 404
- [X] T037 [P] [US4] Test `tests/Feature/Seguimientos/WebhookSeguimientosTest.php`: `failed` 131050 marca al cliente y cancela sus programados; 131049 → motivo `limite_marketing`; entrante dentro de 7 días marca `Respondido` en el seguimiento más reciente a ese teléfono; fuera de 7 días no
- [X] T038 [US4] `app/Services/Seguimientos/RespuestasSeguimiento.php` (R9) y ganchos en `app/Services/Whatsapp/ProcesadorWebhook.php` (entrante → respuestas; estado `failed` con 131050/131049 → motivos y marca del cliente)
- [X] T039 [US4] Completar `app/Http/Controllers/Seguimientos/SeguimientoController.php`: `index`, `data` (Yajra, horas en AR, "sale el …" si fuera de ventana), `kpis`, `enviarAhora`, `reintentar`, `clientesNoEnviar` + rutas (`permiso:seguimientos.ver` / `.gestionar`)
- [X] T040 [US4] Vista `resources/views/seguimientos/index.blade.php` + `_tab_seguimientos.blade.php` + `_modales.blade.php` (KPIs, filtros con `data-fecha-ar` y Select2 de cliente ajax, tabla DataTables con `fixedColumnsLeft`, modales de reprogramar/reintentar/confirmar) extendiendo `layouts.default`
- [X] T041 [US4] `resources/js/seguimientos.js`: DataTable server-side (stateSave, colvis, colReorder sin referencias por índice), filtros, KPIs, acciones AJAX con Toastr, link al presupuesto/producto
- [X] T042 [US4] Sidebar `resources/views/elements/sidebar.blade.php`: Mensajería → Seguimientos con `FuncionAvanzada::activaEnRequest('whatsapp')` y `@can('seguimientos.ver')`

---

## Phase 7: User Story 5 - Configuración de Seguimientos (P3)

**Goal**: regla, ventana, tope y estado de los usos en un solo lugar.

**Independent Test**: quickstart.md test 5.

- [X] T043 [P] [US5] Test `tests/Feature/Seguimientos/ConfiguracionSeguimientosTest.php`: sólo Admin; validaciones (N 1–90, tope 1–2000, desde < hasta, al menos un día); guardar regla activa/inactiva dispara T030; GET devuelve estado de los dos usos (listo/motivo/categoría)
- [X] T044 [US5] `app/Http/Controllers/Seguimientos/SeguimientoConfiguracionController.php` + rutas con `admin`
- [X] T045 [US5] Pestaña `resources/views/seguimientos/_tab_configuracion.blade.php` (regla, ventana con `type="time"` y checks de días, tope, tarjeta de usos con link a Configuración → WhatsApp → Usos y botón de crear plantillas sugeridas) y su JS en `resources/js/seguimientos.js`
- [X] T046 [US5] Aviso visible en la pantalla Seguimientos cuando un uso no está listo o su plantilla no está aprobada / cambió de categoría (FR-042)

---

## Phase 8: Polish & Cross-Cutting

- [X] T047 [P] Actualizar `docs/documentacion_principal_crm.md` §5.5 (estado "implementada", hallazgos de la implementación) y `docs/modelo_datos.md` §8.quater si algo cambió
- [X] T048 [P] Actualizar la memoria del proyecto si aparece algún gotcha nuevo (no repetir lo del repo)
- [X] T049 Correr `php artisan test` completo y `npm run build`
- [X] T050 Validación manual (hecha en local sin envío real: faltan las plantillas Marketing aprobadas) en navegador contra MySQL local (quickstart.md §Validación manual), **enviando sólo al número del usuario**; revisar consola sin errores, colvis/colReorder/stateSave, Toastr, modales sin recarga
- [X] T051 Spec 118 status → "Implementada" en `specs/118-seguimientos-whatsapp/spec.md`; commit en la rama sin deploy (el deploy lo pide el usuario; en el VPS: `migrate --force`, `db:seed --class=PermisoSeeder`, `npm run build`, caches)

---

## Dependencies & Execution Order

- Phase 1 → Phase 2 (bloqueante) → US1 (MVP) → US2, US3, US4 en cualquier orden → US5 → Polish.
- US1 adelanta `cancelar`/`reprogramar` de US4 (T027) porque la tarjeta del presupuesto los usa.
- US2 (T030) y US5 (T044) comparten `ConfiguracionSeguimientos`: si US5 va antes, T030 se hace ahí.
- T033 modifica `EnviadorSeguimientos` (T014): hacerlo después de T014.
- T038 toca `ProcesadorWebhook` de la spec 117: correr `tests/Feature/Whatsapp` después.

## Parallel Example

```text
Phase 2: T004, T005, T006, T010, T011 en paralelo (archivos distintos); luego T012 → T013 → T014 → T015.
US1: T018 y T019 (tests) en paralelo; luego T020–T027.
US2/US3/US4: sus tests (T028, T031, T036, T037) en paralelo entre sí.
```

## Implementation Strategy

1. **MVP** = Phase 1 + 2 + US1: el vendedor programa el seguimiento de un presupuesto grande y sale solo.
2. Después US4 (control: sin pantalla, lo automático es una caja negra), US2 (regla) y US3 (recambio).
3. US5 al final: los defaults (9–20 h, lunes a sábado, tope 100) permiten operar sin tocarla.
4. Producción con clientes reales recién con la línea propia de Pompei y las plantillas Marketing aprobadas.
