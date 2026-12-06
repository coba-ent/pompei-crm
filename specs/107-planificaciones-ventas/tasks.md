# Tasks: Planificaciones de Venta (Instalación / Envío / Otro)

**Feature**: `107-planificaciones-ventas` | **Input**: [spec.md](./spec.md), [plan.md](./plan.md),
[data-model.md](./data-model.md), [contracts/](./contracts/), [research.md](./research.md)

**Tests**: SÍ se incluyen. El principio IV de la constitución no exige tests para CRUD simple, pero
SC-004 (ausencia de efectos sobre stock/tesorería/fiscal) **sólo es verificable con un test**, y es
la garantía central del módulo. Se agregan además los tests del M:N y de la regla de técnico
inactivo/no eliminable, que son las dos áreas de mayor riesgo.

---

## Phase 1: Setup

- [X] T001 Crear las migraciones vacías con el orden correcto de dependencias en `database/migrations/`: `2026_09_19_190001_create_tecnicos_table.php`, `2026_09_19_190002_create_planificaciones_table.php`, `2026_09_19_190003_create_planificacion_venta_table.php`
- [X] T002 [P] Registrar las entradas JS nuevas (`resources/js/planificaciones.js`, `resources/js/tecnicos.js`) en `vite.config.js`
- [X] T003 [P] Agregar el pagelevel de las vistas nuevas (select2 + datatables + toastr) en `config/dz.php`

---

## Phase 2: Foundational (bloquea todas las user stories)

**⚠️ Estas tareas deben completarse antes de cualquier user story.**

- [X] T004 Definir el esquema de `tecnicos` en `database/migrations/2026_09_19_190001_create_tecnicos_table.php` (nombre, telefono, especialidad, activo default true, timestamps) según [data-model.md](./data-model.md)
- [X] T005 Definir el esquema de `planificaciones` en `database/migrations/2026_09_19_190002_create_planificaciones_table.php` (tipo enum, fecha, hora nullable, estado enum default pendiente, direccion, notas, FKs tecnico/transportista/responsable/creado_por, índices en fecha/estado/tipo) — **sin soft delete**, ver [research.md](./research.md) Decisión 3
- [X] T006 Definir el esquema pivote de `planificacion_venta` en `database/migrations/2026_09_19_190003_create_planificacion_venta_table.php` con `cascadeOnDelete` en ambas FKs y **único compuesto** `(planificacion_id, venta_id)`
- [X] T007 [P] Crear el modelo `app/Models/Tecnico.php` con `$fillable` (nombre, telefono, especialidad, activo — FR-018), cast de `activo`, `scopeActivos()` (calco de `Vendedor::scopeActivos()`) y `hasMany(Planificacion)`
- [X] T008 [P] Crear el modelo `app/Models/Planificacion.php` con `$fillable`, casts (`fecha` date, `hora`), relaciones `belongsTo` a tecnico/transportista/**responsable (FR-009, usuario del sistema, distinto del técnico)**/creadoPor y **`belongsToMany(Venta::class, 'planificacion_venta')`**
- [X] T009 [P] Agregar la relación `hasMany(Planificacion::class)` a `app/Models/Transportista.php` — **sin modificar la estructura de la tabla** (FR-022)
- [X] T010 [P] Agregar la relación `belongsToMany(Planificacion::class, 'planificacion_venta')` a `app/Models/Venta.php` — sin columnas nuevas ni cambios de lógica
- [X] T011 Agregar los permisos `planificaciones.*` y `tecnicos.*` al catálogo de `database/seeders/PermisoSeeder.php` según [data-model.md](./data-model.md) (FR-030)
- [X] T012 Registrar las rutas de ambos módulos en `routes/web.php` siguiendo los contratos de [contracts/](./contracts/), con el middleware de permisos correspondiente — **la pantalla de Técnicos queda sujeta a `tecnicos.*` (FR-021)**

**Checkpoint**: `php artisan migrate` corre limpio y los modelos resuelven sus relaciones en tinker.

---

## Phase 3: User Story 1 — Agendar una instalación o un envío desde la Venta (P1) 🎯 MVP

**Goal**: desde el detalle de una venta, agendar un evento con tipo, fecha, dirección precargada,
técnico y notas, sin que la página se recargue.

**Independent Test**: entrar a una venta existente, agregar una planificación de tipo Instalación, y
verificar que queda listada en la sección con sus datos y la dirección precargada del cliente.

- [X] T013 [P] [US1] Test de alta y validación en `tests/Feature/Planificaciones/PlanificacionCrudTest.php` (campos obligatorios FR-002/FR-003, estado inicial pendiente FR-004, coherencia tipo↔asignado FR-008)
- [X] T014 [P] [US1] Crear `app/Http/Requests/Planificacion/StorePlanificacionRequest.php` con las reglas del contrato, incluida la **prohibición cruzada** (tecnico_id con tipo=envio, transportista_id con tipo=instalacion)
- [X] T015 [P] [US1] Crear `app/Http/Requests/Planificacion/UpdatePlanificacionRequest.php` (mismas reglas que el alta)
- [X] T016 [US1] Crear `app/Http/Controllers/PlanificacionController.php` con `data()` (DataTables server-side vía Yajra, filtros por venta_id/tipo/estado/fecha), siguiendo el patrón de `OrdenCompraController::data()`
- [X] T017 [US1] Implementar `store()` y `show()` en `PlanificacionController` según [contracts/planificaciones-api.md](./contracts/planificaciones-api.md), creando la planificación con todos sus campos (FR-001) y asociación de ventas **opcional y múltiple** (FR-006), incluyendo el alta al vuelo de transportista (FR-023) y el seteo de `creado_por_id`
- [X] T018 [US1] Implementar `update()`, `estado()` y `destroy()` en `PlanificacionController` — borrado **físico con confirmación en el frontend** (FR-010), y `sync()` de ventas en `update()`
- [X] T019 [US1] Implementar `opcionesVentas()` en `PlanificacionController` para el Select2 con `ajax` (catálogo grande, regla obligatoria #5)
- [X] T020 [P] [US1] Crear el modal compartido de alta/edición en `resources/views/planificaciones/_modal.blade.php` — **`<input type="text" data-fecha-ar>` para la fecha, nunca `type="date"`** (regla obligatoria #6)
- [X] T021 [US1] Agregar la sección **Planificaciones** a `resources/views/ventas/detalle.blade.php`, ubicada junto a Cobranzas y Remitos (FR-012), con botón de alta (FR-013), tabla **DataTables server-side** (FR-024; columnas Id · Fecha · Tipo · Estado · Responsable · Dirección · acciones) y acciones de fila editar/eliminar (FR-014) — no replicar el `@forelse` estático de Remitos, ver [research.md](./research.md) Decisión 5
- [X] T022 [US1] Crear `resources/js/planificaciones.js`: init de DataTables, apertura/envío del modal por AJAX **sin recargar la página** (FR-015, FR-025), Select2 con `dropdownParent` al modal (FR-027), lectura/escritura de fecha con `AppFecha.get/set` y envío con `AppFecha.serializeArray()` (FR-028), toasts de éxito/error (FR-026), errores de validación pintados en el modal (FR-029), `.ajax.reload()` para refrescar en el lugar
- [X] T023 [US1] Implementar en `planificaciones.js` la **precarga de dirección** al abrir el modal desde una venta (FR-007) y el mostrado/ocultado de Técnico vs Transportista según el tipo elegido (FR-008)

**Checkpoint**: US1 entregable de forma autónoma — ya hay valor real (queda registrado qué hay que
hacer y para cuándo).

---

## Phase 4: User Story 2 — Registrar que la instalación/envío ya se hizo (P1)

**Goal**: cerrar el ciclo del evento marcándolo Realizada o Cancelada, sin perder el registro.

**Independent Test**: sobre una planificación Pendiente, cambiarla a Realizada y verificar que
persiste y se distingue visualmente.

- [X] T024 [P] [US2] Test de transiciones de estado en `tests/Feature/Planificaciones/PlanificacionCrudTest.php` — incluir explícitamente la vuelta de Realizada a Pendiente (FR-005, los estados no son de una sola vía)
- [X] T025 [US2] Agregar el cambio rápido de estado desde la fila (`PATCH planificaciones/{id}/estado`) en `resources/js/planificaciones.js`, con toast de confirmación
- [X] T026 [US2] Implementar la distinción visual de estado en la tabla (FR-016) en `resources/views/ventas/detalle.blade.php` / `planificaciones.js`, y verificar que las canceladas **siguen visibles**

**Checkpoint**: el ciclo completo agendar→completar funciona; la lista sirve para saber qué falta.

---

## Phase 5: User Story 4 — Agrupar varias ventas en un mismo reparto (P2)

**Goal**: un evento de Envío agrupa varias ventas; aparece en el detalle de todas ellas; se pueden
agregar y quitar sin recrearlo.

**Independent Test**: crear un evento de Envío, asociarle varias ventas, verificar que aparece en el
detalle de todas, y quitar una comprobando que el resto queda intacto.

> Es la user story que justifica el M:N y la de mayor riesgo del módulo (ver checklist
> `diseno-y-dominio.md` CHK018–CHK025).

- [X] T027 [P] [US4] Test del M:N en `tests/Feature/Planificaciones/PlanificacionVentasMultiplesTest.php`: un evento con N ventas aparece en las N; quitar una deja el resto intacto; un evento sin ventas **sobrevive** y no se borra solo; la misma venta no se asocia dos veces
- [X] T028 [US4] Configurar el Select2 de ventas como **múltiple** con carga `ajax` en `resources/js/planificaciones.js`, poblándolo en edición desde `show()`
- [X] T029 [US4] Implementar la regla de precarga condicional de dirección en `planificaciones.js`: **sólo con exactamente una venta asociada**; con cero o varias queda vacía (FR-007, [research.md](./research.md) Decisión 6)
- [X] T030 [US4] Mostrar en la fila del listado cuántas ventas agrupa el evento y de qué clientes (FR-007a), usando `ventas_count` del contrato para no traer todas

**Checkpoint**: el reparto real (una salida, varias entregas) se registra como un solo evento.

---

## Phase 6: User Story 3 — Administrar el padrón de Técnicos (P2)

**Goal**: ABM propio de técnicos, con baja lógica que no rompe el histórico.

**Independent Test**: dar de alta un técnico, editarlo, desactivarlo; verificar que el desactivado no
se ofrece en eventos nuevos pero sigue visible en los viejos.

- [X] T031 [P] [US3] Test del ABM en `tests/Feature/Planificaciones/TecnicoAbmTest.php`: alta/edición; **un inactivo no se ofrece pero sigue visible en las planificaciones históricas** (FR-019); **no se puede eliminar con planificaciones asociadas** (FR-020)
- [X] T032 [P] [US3] Crear `app/Http/Requests/Tecnico/StoreTecnicoRequest.php` y `app/Http/Requests/Tecnico/UpdateTecnicoRequest.php`
- [X] T033 [US3] Crear `app/Http/Controllers/TecnicoController.php` con `index()` (pantalla de administración con listado, alta y edición — FR-017), `data()` (DataTables server-side con `planificaciones_count`), `store()`, `update()`, `estado()` y `opciones()` (sólo activos)
- [X] T034 [US3] Implementar `destroy()` en `TecnicoController` con el **bloqueo por asociaciones** y el mensaje que sugiere desactivar en vez de dejar sin salida (FR-020, [contracts/tecnicos-api.md](./contracts/tecnicos-api.md))
- [X] T035 [P] [US3] Crear `resources/views/tecnicos/index.blade.php` (extiende `layouts.default`) y `resources/views/tecnicos/_modal.blade.php`
- [X] T036 [US3] Crear `resources/js/tecnicos.js` con DataTables server-side, modal AJAX, toggle de activo y toasts
- [X] T037 [US3] Agregar la entrada a Técnicos en `resources/views/elements/sidebar.blade.php` (FR-031)
- [X] T038 [US3] Conectar el Select2 de Técnico de planificaciones al endpoint `tecnicos/opciones` (sólo activos) en `resources/js/planificaciones.js`

**Checkpoint**: el padrón de técnicos se administra solo, sin tocar planificaciones históricas.

---

## Phase 7: User Story 5 — Planificación suelta, sin venta asociada (P3)

**Goal**: crear eventos sin venta (visita comercial, instalación de garantía), habilitando el
Calendario de la spec 108.

**Independent Test**: crear una planificación sin venta y verificar que se guarda, lista y edita
igual que una asociada.

- [X] T039 [P] [US5] Test de evento sin venta en `tests/Feature/Planificaciones/PlanificacionVentasMultiplesTest.php`: se crea, se lista y se edita sin venta asociada
- [X] T040 [US5] Asegurar en `resources/views/planificaciones/_modal.blade.php` y `planificaciones.js` que sin venta asociada **no se muestran enlaces a venta ni datos de cliente vacíos** que confundan (edge case de la spec)

**Checkpoint**: el modelo ya soporta todo lo que el Calendario (spec 108) va a necesitar — SC-006.

---

## Phase 8: Polish & Cross-Cutting

- [X] T041 [P] Test de **ausencia de efectos** en `tests/Feature/Planificaciones/PlanificacionSinEfectosTest.php`: crear, editar, completar, cancelar y eliminar una planificación **no** genera filas en `movimientos_stock`, `movimientos_tesoreria` ni `comprobantes_fiscales` (FR-011, SC-004) — **es la garantía central del módulo**
- [X] T042 [P] Documentar el módulo implementado en `docs/documentacion_principal_crm.md §3.6ter`, reemplazando el placeholder `specs/<pendiente>-planificaciones-ventas/` por la ruta real
- [X] T043 Recorrer el checklist de reglas obligatorias de [quickstart.md](./quickstart.md) verificando **FR-024 a FR-029** una por una: ningún `<input type="date">`, ninguna tabla estática, ningún `alert()`, ningún select nativo de datos dinámicos, ninguna recarga de página
- [X] T044 Validar en el navegador los 6 escenarios de [quickstart.md](./quickstart.md) **en local**, confirmando los criterios de éxito: alta en <30 s sin recarga (SC-001), dirección precargada siempre que haya una sola venta (SC-002), trabajo pendiente visible de un vistazo (SC-003), técnico inactivo sin romper históricas (SC-005), reparto de 5 ventas como un solo evento (SC-007). Incluir el caso de fecha con día ≤ 12 (bug de locale) y la comparación de conteos del Escenario 6 (SC-004). **Nunca probar en el VPS** (está en uso real) — *hecho 05/12/2026; encontró los bugs corregidos en Phase 9a*
- [X] T045 Verificar el checklist de calidad de requisitos [checklists/diseno-y-dominio.md](./checklists/diseno-y-dominio.md) contra la implementación final, con foco en CHK018–CHK025 (la relación M:N, el área de mayor riesgo)

---

## Phase 9a: Correcciones de la validación manual (2026-12-05) — ✅ aplicadas

- [X] T046 [P] `resources/js/tecnicos.js`: mandar `activo` como 1/0 en alta/edición y toggle (422 "Activo debe ser verdadero o falso") + test form-encoded en `tests/Feature/Planificaciones/TecnicoAbmTest.php`
- [X] T047 `PlanificacionController::show()` devuelve `tecnico`/`transportista` asignados y `cliente_domicilio` por venta; `planificaciones.js` inyecta el asignado inactivo como opción histórica sólo para esa edición (FR-019 precisado) + test `test_show_incluye_el_tecnico_inactivo_y_editar_lo_conserva`
- [X] T048 `opcionesVentas()` devuelve `cliente_domicilio`; `planificaciones.js` re-aplica FR-007 en cada cambio de ventas, sin pisar una dirección escrita a mano ni tocar la guardada al editar
- [X] T049 [P] Hora como texto `HH:MM` con `normalizarHora()` en `resources/views/planificaciones/_modal.blade.php` y `planificaciones.js` (research Decisión 12)
- [X] T050 [P] Select2 de ventas en castellano y reapertura tras elegir (CLAUDE.md regla 5); `withTimestamps()` en ambas `belongsToMany`
- [X] T051 [P] Contraste del Calendario (spec 108): `#calendario-grilla` en `public/css/contagram-custom.css` + leyenda de colores en `resources/views/calendario/index.blade.php`

---

## Phase 9: User Story 6 — Planificar desde la emisión de la Venta (P2) — ✅ implementada 05/12/2026

**Goal**: dejar agendada la instalación/envío al emitir la venta, con un botón y el modal existente, sin tocar el resto del formulario.

**Independent Test**: Escenario 7 de [quickstart.md](./quickstart.md).

### Tests (primero, deben fallar)

- [X] T052 [P] [US6] Crear `tests/Feature/Planificaciones/PlanificacionDesdeVentaTest.php`: (a) `POST ventas` con bloque `planificacion` crea venta + planificación Pendiente asociada a esa venta (FR-036); (b) planificación inválida (`hora=25:99`, o `tecnico_id` con `tipo=envio`) ⇒ 422 con clave `planificacion.*` y **no** se crea la venta; (c) sin bloque ⇒ ninguna planificación y respuesta igual a la actual (FR-037); (d) reintento con el mismo `submit_token` ⇒ una sola planificación (FR-038); (e) usuario sin `planificaciones.crear` ⇒ 422 en `planificacion`, sin venta (FR-039); (f) `venta_ids`/`estado` dentro del bloque se ignoran: queda asociada sólo a la venta nueva y `pendiente`
- [X] T053 [P] [US6] *(quedó en `PlanificacionDesdeVentaTest::test_la_planificacion_no_agrega_efectos_a_los_de_la_venta`, junto al resto de US6)* los movimientos de stock/tesorería/comprobantes de una venta con planificación son **exactamente** los de la misma venta sin planificación (FR-040)

### Backend

- [X] T054 [US6] Crear `app/Services/Planificaciones/CrearPlanificacion.php` extrayendo la lógica de `PlanificacionController::store()` (alta al vuelo de transportista, `create` con `estado=pendiente` y `creado_por_id`, `sync` de ventas) y hacer que `store()` lo use — sin cambio de comportamiento (los tests de Phase 3 siguen verdes)
- [X] T055 [US6] Crear `app/Http/Requests/Planificacion/ReglasPlanificacion.php` con las reglas de alta parametrizadas por prefijo (`''` / `'planificacion.'`), incluyendo `prohibited_if` de FR-008 con el campo `tipo` prefijado; `StorePlanificacionRequest` pasa a usarlas
- [X] T056 [US6] `app/Http/Requests/StoreVentaRequest.php`: `planificacion` `nullable|array` + reglas prefijadas (sin `venta_ids` ni `estado`); en `withValidator()->after()`, si viene `planificacion` y `! auth()->user()->tienePermiso('planificaciones.crear')` ⇒ error en `planificacion` (FR-039)
- [X] T057 [US6] `app/Http/Controllers/VentaController.php::store()`: dentro de la `DB::transaction` existente, al final, `if (! empty($datos['planificacion']))` ⇒ `CrearPlanificacion` con `venta_ids = [$venta->id]` (FR-036). No tocar el atajo de `submit_token` (FR-038)
- [X] T058 [P] [US6] `ClienteController::opciones()`: agregar `domicilio` a cada cliente; y en `VentaController::create()` incluir `domicilio` en el cliente precargado de la vista (conversión desde Presupuesto) y pasar `usuarios` para el select de Responsable *(los usuarios se arman en la vista, igual que en el detalle de Venta; `create()` no cambió)*

### Frontend

- [X] T059 [US6] `resources/js/planificaciones.js`: `AppPlanificaciones.abrirBorrador({ datos, direccionSugerida, errores, onConfirmar })` — oculta `#pl-ventas-wrap`/`#pl-estado-wrap`, título "Agendar instalación / envío", botón "Confirmar"; valida tipo/fecha/hora en cliente; precarga dirección sólo si viene vacía (FR-035) — **después** de `limpiarForm()`, porque vaciar `#pl-ventas` dispara la regla de FR-007 y limpiaría una dirección asignada antes; pinta `errores` con `pintarErrores`; llama `onConfirmar(datos)` **sin AJAX** (FR-034). `abrirModal()` restaura el modo normal
- [X] T060 [US6] `resources/views/ventas/form.blade.php`: sólo si `! $venta` y `@can('planificaciones.crear')`, debajo de `#f-metodos-envio`: botón `#btn-agendar-planificacion` + contenedor `#planificacion-resumen` (oculto); `@include('planificaciones._modal')`, `window.PlanificacionesConfig` (rutas de catálogos, permisos, usuarios, **sin** `ventaId`) y `@vite('resources/js/planificaciones.js')` (FR-032, FR-039). Ningún otro cambio en la vista
- [X] T061 [US6] `resources/js/ventas.js`: estado `planificacionBorrador`; botón ⇒ `abrirBorrador` con el domicilio del cliente elegido (`$('#f-cliente').select2('data')[0].cliente.domicilio`); resumen "Tipo · dd/mm/aaaa HH:MM — Asignado" con Editar/Quitar (FR-034); `payload()` agrega `planificacion` sólo si hay borrador (FR-037); en el `fail` 422 con claves `planificacion.*` ⇒ reabrir el borrador con los errores sin prefijo (FR-036)
- [X] T062 [US6] `npm run build` y verificar que Editar Venta y Nueva Venta sin permiso no muestran el botón ni cargan el modal

### Cierre

- [X] T063 [US6] Validar en local el Escenario 7 de [quickstart.md](./quickstart.md) (incluye día ≤ 12, hora `930`, 422 que no guarda la venta, Cobrar, venta sin planificación) y el Escenario 8 de regresiones — **nunca en el VPS**
- [X] T064 [US6] Actualizar `docs/documentacion_principal_crm.md §3.6ter`: pasar US6 de "pendiente de implementar" a "implementado" con la fecha real

**Dependencias de Phase 9**: T052/T053 primero; T054 → T055 → T056 → T057; T058 en paralelo con T054–T057; T059 → T060 → T061 → T062; T063 al final, T064 después de T063.

---

## Dependencies

```
Phase 1 (Setup)
    ↓
Phase 2 (Foundational) ←── BLOQUEA TODO
    ↓
    ├─→ Phase 3 (US1, P1) ──→ Phase 4 (US2, P1)
    │        ↓                     ↓
    │        └──→ Phase 5 (US4, P2) ←── requiere el Select2 múltiple de US1
    │        ↓
    │        └──→ Phase 6 (US3, P2) ←── T038 requiere el Select2 de técnico de US1
    │        ↓
    │        └──→ Phase 7 (US5, P3)
    ↓
Phase 8 (Polish)
```

**Notas de dependencia**:

- **US2 depende de US1** (necesita eventos que cambiar de estado).
- **US4 depende de US1** (extiende el Select2 de ventas a múltiple).
- **US3 es casi independiente**: sólo T038 toca US1. El ABM en sí (T031–T037) puede hacerse en
  paralelo con US2/US4.
- **US5 depende de US1** (usa el mismo modal).
- **T041 (sin efectos) puede escribirse apenas termine Phase 2** — no espera a las user stories.
- **US6 (Phase 9) depende de US1** (reutiliza el modal y sus reglas) y de Phase 9a (el modal ya
  corregido). No depende de US4/US5.

## Parallel Opportunities

**Dentro de Phase 2** (modelos, archivos distintos): T007, T008, T009, T010 en paralelo.

**Dentro de Phase 3**: T013, T014, T015, T020 en paralelo (tests, requests y vista son archivos
distintos).

**Entre fases**: una vez cerrada Phase 3, un desarrollador puede tomar Phase 6 (Técnicos) mientras
otro hace Phase 4 + Phase 5 — sólo se cruzan en T038.

## Implementation Strategy

**MVP = Phase 1 + Phase 2 + Phase 3 (US1)**. Con eso ya se agenda trabajo desde la venta y queda
registrado, que es el problema que motivó el módulo.

**Incremento 2**: Phase 4 (US2) — cerrar el ciclo. Con esto la lista sirve para operar el día a día.

**Incremento 3**: Phase 5 (US4) — el reparto agrupado, que es como realmente se entrega.

**Incremento 4**: Phase 6 (US3) — el padrón de técnicos.

**Incremento 5**: Phase 7 (US5) + Phase 8 — deja el modelo listo para la spec 108 (Calendario).

> **No ejecutar `/speckit-implement` sin pedido explícito del usuario** (regla de CLAUDE.md: la
> cadena termina en `analyze`).
