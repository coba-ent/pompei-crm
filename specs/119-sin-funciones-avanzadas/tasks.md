# Tasks: Quitar "Funciones Avanzadas"

**Input**: Design documents from `specs/119-sin-funciones-avanzadas/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/condiciones-y-rutas.md, quickstart.md

**Tests**: sí — la constitución (principio IV) exige tests en lo que toca facturación; el resto se
cubre reescribiendo los tests existentes que dependían de los switches.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Correr la suite completa en `main` (`php artisan test`) y guardar la lista de tests que ya fallan en `specs/119-sin-funciones-avanzadas/linea-base-tests.txt` (línea base para SC-004, research R9)

---

## Phase 2: Foundational (bloquea todas las historias)

- [X] T002 Crear la migración `database/migrations/2026_12_09_000001_eliminar_funciones_avanzadas.php` según research R6 y data-model: agrega `ml_bot_configuracion.activo` (boolean, default false) copiando la fila `mercadolibre_bot`; imprime por consola las funciones con `disponible=1 AND activa=0`; borra el permiso `configuracion.funciones`; `dropIfExists('funciones_avanzadas')`; `down()` recrea tabla (8 filas construidas activas, bot con el valor de la columna), quita la columna y recrea el permiso
- [X] T003 [P] Crear `app/Support/FacturacionElectronica.php` con `habilitada(): bool` (= `CertificadoFiscal::activo() !== null`, memo en `request()->attributes`)
- [X] T004 [P] Agregar `WhatsappConfiguracion::configuradaEnRequest(): bool` en `app/Models/Integraciones/WhatsappConfiguracion.php` (usa `query()->find(1)?->configurada() ?? false`, no crea la fila; memo por request)
- [X] T005 [P] Agregar `activo` a `$fillable` y cast `boolean` en `app/Models/Integraciones/MercadoLibreBotConfiguracion.php`
- [X] T006 Crear `app/Http/Middleware/RequiereWhatsappConfigurada.php` (404 si no `configuradaEnRequest()`), registrar alias `whatsapp.configurada` y quitar el alias `funcion` en `bootstrap/app.php`; borrar `app/Http/Middleware/RequiereFuncionAvanzada.php`

**Checkpoint**: `php artisan migrate` aplica; las condiciones nuevas existen.

---

## Phase 3: User Story 1 — Configuración sin panel de funciones (P1) 🎯 MVP

**Goal**: no existe más la pantalla/pestaña ni el permiso; todas las pestañas visibles.

**Independent Test**: Configuración & Ajustes abre en Depósitos, sin pestaña Funciones Avanzadas; `/configuracion/funciones` → 404; `?tab=whatsapp` funciona.

- [X] T007 [US1] Quitar el grupo de rutas `configuracion.funciones.*` y el `use FuncionAvanzadaController` en `routes/web.php`
- [X] T008 [US1] Borrar `app/Http/Controllers/Configuracion/FuncionAvanzadaController.php` (el modelo y el seeder se borran en T035, cuando ya no quedan usos)
- [X] T009 [US1] Borrar `resources/views/configuracion/funciones.blade.php`, `resources/views/configuracion/funciones/_tab.blade.php`, `resources/views/configuracion/_modal_confirmar_desactivar_ml.blade.php` y `resources/js/funciones-avanzadas.js`; quitarlo de `vite.config.js` y el pagelevel `configuracion-funciones-avanzadas` de `config/dz.php`
- [X] T010 [US1] `app/Http/Controllers/Configuracion/ConfiguracionController.php`: quitar `$funciones`/`FuncionAvanzada` del `index()` y del `compact`, y actualizar el docblock
- [X] T011 [US1] `resources/views/configuracion/index.blade.php`: quitar el bloque `@php` de `$funcion*`, la pestaña y el pane de Funciones Avanzadas, los `d-none` condicionales (íconos fijos), dejar Depósitos `active`/`show active`, quitar `clavesFuncionConTab` y `funciones-avanzadas.js` del `@vite`
- [X] T012 [US1] `resources/js/configuracion-tabs.js`: dejar sólo la apertura por `?tab=<clave>` (sin `.not('.d-none')`) y borrar el listener `configuracion:funcion-actualizada`; actualizar el docblock
- [X] T013 [US1] Quitar `'funciones' => 'Administrar Funciones Avanzadas'` de `database/seeders/PermisoSeeder.php` y "Funciones Avanzadas" del texto del módulo `configuracion` en `resources/js/configuracion-roles.js`
- [X] T014 [US1] Reescribir `tests/Feature/Configuracion/TabsConfiguracionTest.php` (Depósitos por defecto, todas las pestañas visibles, `?tab=` funciona) y borrar `tests/Feature/FuncionesAvanzadasControllerTest.php` y `tests/Feature/Integraciones/FuncionesAvanzadasTest.php`; agregar test de 404 en `/configuracion/funciones` y de que el permiso `configuracion.funciones` no existe tras migrar

**Checkpoint**: US1 funcional.

---

## Phase 4: User Story 2 — Módulos propios siempre activos (P1)

**Goal**: facturación depende del certificado activo; CAE de proveedor siempre registrado.

**Independent Test**: venta B sin CAE ofrece "Enviar a ARCA" sólo con certificado activo.

- [X] T015 [P] [US2] Tests nuevos en `tests/Feature/FacturacionElectronicaHabilitadaTest.php`: `Venta::puedeEnviarseAArca()` true con certificado activo y false sin él; ídem `NotaCreditoDebito::puedeEnviarseAArca()`; Compra con `cae_proveedor` registra el `ComprobanteFiscal` del proveedor sin ninguna otra condición
- [X] T016 [US2] `app/Models/Venta.php` y `app/Models/NotaCreditoDebito.php`: reemplazar `FuncionAvanzada::activa('facturacion_electronica')` por `FacturacionElectronica::habilitada()` y actualizar los docblocks
- [X] T017 [US2] `app/Http/Controllers/NotaCreditoDebitoController.php` (`emitirComprobanteFiscalNota`): mismo reemplazo
- [X] T018 [US2] `app/Http/Controllers/CompraController.php` (`registrarComprobanteFiscalProveedor`): condición sólo `empty($datos['cae_proveedor'])`
- [X] T019 [US2] En los tests de ARCA/NC-ND/Compras/envío masivo que activaban `facturacion_electronica`, reemplazar por la creación de un `CertificadoFiscal` activo (helper en el trait o `setUp` existente)

**Checkpoint**: US2 funcional; tests fiscales en verde.

---

## Phase 5: User Story 3 — Integraciones gobernadas por su conexión (P2)

**Goal**: ML/TN sin guard de función; WhatsApp según configuración; links siempre visibles.

**Independent Test**: sincronización ML sin cuenta → "No hay ninguna cuenta… conectada"; WhatsApp sin credenciales → sin botón y `/seguimientos` 404.

- [X] T020 [P] [US3] `app/Services/MercadoLibre/ClienteMercadoLibre.php`: borrar el guard de función, `funcionMercadoLibreActiva()` y la opción `omitir_guard_funcion` (y su uso en `MercadoLibreConfiguracionController::probar`), actualizar docblocks
- [X] T021 [P] [US3] `app/Services/MercadoLibre/{SincronizadorOrdenes,SincronizadorStock,SincronizadorStockFull,SincronizadorPrecios,SincronizadorTiposPublicacion,ConversorOrdenAVenta}.php`: quitar el chequeo de función (conservar el de cuenta conectada) y los `use`
- [X] T022 [P] [US3] `app/Services/Tiendanube/{ClienteTiendanubeRest,SincronizadorOrdenes,SincronizadorStock,SincronizadorPrecios,ConversorOrdenAVenta}.php`: ídem (conservar conexión completa/no caída y sólo lectura)
- [X] T023 [P] [US3] Actualizar los comentarios "o la función desactivada en Funciones Avanzadas" en `app/Console/Commands/{SincronizarOrdenesMercadoLibre,SincronizarOrdenesTiendanube,SincronizarStockMercadoLibre,SincronizarStockTiendanube}.php`
- [X] T024 [US3] WhatsApp: `app/Http/Controllers/Integraciones/WhatsappEnvioController.php` y `app/Console/Commands/ProcesarSeguimientos.php` (mensaje "WhatsApp no está configurado.") con `configuradaEnRequest()`; `routes/web.php` grupos de Seguimientos con `whatsapp.configurada`
- [X] T025 [US3] Vistas WhatsApp con `WhatsappConfiguracion::configuradaEnRequest()`: `resources/views/layouts/default.blade.php`, `resources/views/elements/sidebar.blade.php` (`$seguimientosVisible`), `resources/views/presupuestos/documento.blade.php`, `resources/views/presupuestos/_row_actions.blade.php`, `resources/views/ventas/detalle.blade.php`, `resources/views/ventas/_row_actions.blade.php`
- [X] T026 [US3] `resources/views/elements/sidebar.blade.php`: links Ingresos → Mercado Libre y Tiendanube sin condición de función (dentro del `@can('ventas.ver')`)
- [X] T027 [US3] Aviso "La cuenta de … no está conectada — Configurar" en `resources/views/ingresos/mercadolibre/index.blade.php` y `resources/views/ingresos/tiendanube/index.blade.php` (datos desde sus controladores: `MercadoLibreCuenta::conectada()->exists()` / `TiendanubeConexionRest::actual()` completa y no caída), link a `configuracion.index` con `?tab=`
- [X] T028 [US3] Limpieza de tests de integraciones (`tests/Feature/Integraciones/*`, `tests/Feature/MercadoLibre/*`, `tests/Feature/Tiendanube/*`, `tests/Feature/Ingresos/*`, `tests/Unit/Services/*`, `tests/Feature/*`): quitar `FuncionAvanzada`/`FuncionAvanzadaSeeder` del `setUp` y de los `use`; los tests "función desactivada ⇒ bloqueo" se reescriben como "sin cuenta conectada ⇒ bloqueo" o se borran si ese caso ya está cubierto
- [X] T029 [US3] Tests WhatsApp/Seguimientos (`tests/Feature/Whatsapp/*`, `tests/Feature/Seguimientos/ConSeguimientos.php` y afines): activar vía credenciales en `wa_configuracion` en vez del switch; agregar test "sin credenciales ⇒ sin botón, `/seguimientos` 404, comando no envía"

**Checkpoint**: US3 funcional.

---

## Phase 6: User Story 4 — Bot de ML desde su pantalla (P3)

**Goal**: interruptor "Bot activo" en la pantalla del bot.

**Independent Test**: prender, guardar, recargar: sigue prendido.

- [X] T030 [US4] `app/Http/Requests/Mensajeria/GuardarConfiguracionBotMercadoLibreRequest.php`: `authorize()` → `$this->user()->esAdmin()`; regla `activo` `['sometimes','boolean']`
- [X] T031 [US4] `app/Http/Controllers/Integraciones/MercadoLibreBotConfiguracionController.php`: guardar `activo`; actualizar docblock
- [X] T032 [US4] `resources/views/configuracion/mercadolibre/bot.blade.php`: reemplazar el aviso de Funciones Avanzadas por un form-switch "Bot activo" en el formulario existente; ajustar el JS inline de esa misma vista (`#form-bot-mercadolibre`) para mandar `activo` como `1/0` (gotcha de booleanos de jQuery)
- [X] T033 [US4] `app/Http/Controllers/Integraciones/MercadoLibreMensajeriaWebhookController.php`: el bloque comentado lee `MercadoLibreBotConfiguracion::actual()->activo` y se quita el `use FuncionAvanzada`
- [X] T034 [US4] `tests/Feature/MercadoLibreBotConfiguracionTest.php` y `tests/Feature/MercadoLibreSugerenciaTest.php`: usar `ml_bot_configuracion.activo`; test de guardado del interruptor

**Checkpoint**: US4 funcional.

---

## Phase 7: Polish

- [X] T035 Borrar `app/Models/FuncionAvanzada.php`, `database/seeders/FuncionAvanzadaSeeder.php` y su línea en `database/seeders/DatabaseSeeder.php`; verificar con `grep -rn "FuncionAvanzada\|funciones_avanzadas\|funcion:whatsapp\|activaEnRequest\|Funciones Avanzadas" app resources routes config tests database/seeders` que sólo quedan referencias en migraciones (SC-003)
- [X] T036 `npm run build`, `php artisan view:clear`; suite completa y comparación con `linea-base-tests.txt` (SC-004)
- [X] T037 Validación en navegador local según `quickstart.md` §2–§5 (Chrome DevTools)
- [X] T038 Actualizar `specs/118-seguimientos-whatsapp/` (spec Clarifications y FR-050, edge case de integración caída, research §sidebar, `contracts/endpoints-crm.md`: "función avanzada WhatsApp activa" → "WhatsApp configurado", middleware `whatsapp.configurada`) y marcar en `docs/documentacion_principal_crm.md` §5.1 el estado "implementada" con fecha; borrar `linea-base-tests.txt` si no se versiona

## Dependencies & Execution Order

- Phase 1 → Phase 2 → (US1, US2, US3, US4 en cualquier orden; US1 y US3 tocan `routes/web.php` y
  `sidebar.blade.php`: hacerlas en secuencia) → Polish.
- **La migración T002 borra la tabla**: desde que se corre, todo código que todavía consulte
  `FuncionAvanzada` falla. Las fases 3–6 se implementan de corrido y la suite recién se evalúa en
  T036. El borrado del modelo/seeder queda en T035, al final.

## Parallel Example

```text
T003, T004, T005 en paralelo (archivos distintos).
T020, T021, T022, T023 en paralelo.
```

## Implementation Strategy

**No hay deploy parcial**: la migración elimina la tabla, así que las cuatro historias van juntas en
un mismo deploy. Orden sugerido de trabajo: Phase 2 → US2 (lo fiscal primero, con sus tests) → US1 →
US3 → US4 → Polish. Post-deploy: validación de sólo lectura en producción según `quickstart.md` §7
(no hay pruebas funcionales en producción).
