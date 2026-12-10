# Tasks: Planificaciones — trabajos a realizar y rangos de fecha/hora

**Input**: Design documents from `/specs/120-planificaciones-rangos-trabajos/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/, quickstart.md

**Tests**: incluidos (constitución IV + riesgo de datos productivos: migración, validaciones, filtros
por solapamiento, catálogo, garantía sin efectos).

**Organización**: US4 (existentes) y la base de datos van en Foundational porque bloquean a todas.
US1 (trabajos) y US2 (rango) son P1; US3 (horario) P2.

## Phase 1: Setup

- [X] T001 Revisar que `docs/documentacion_principal_crm.md` §3.6ter y `docs/modelo_datos.md` (`planificaciones`, `trabajos`, `planificacion_trabajo`) reflejen spec/plan (ya actualizados en la cadena; ajustar si la implementación cambia algo)

---

## Phase 2: Foundational (bloquea todas las historias)

- [X] T002 Crear la migración `database/migrations/2026_12_09_100001_rango_y_trabajos_en_planificaciones.php`: `fecha_hasta` (date nullable → backfill `UPDATE planificaciones SET fecha_hasta = fecha` → not null), `hora_hasta` (time nullable, after `hora`), índice `(fecha, fecha_hasta)`; tablas `trabajos` (nombre unique) y `planificacion_trabajo` (planificacion_id cascade, trabajo_id restrict, unique compuesto, timestamps); insertar "Colocación de vanitory" y "Cambio de filtro"; `down()` revierte todo (research D1, D3; data-model.md)
- [X] T003 [P] Crear `app/Models/Trabajo.php` (`$fillable = ['nombre']`, `planificaciones(): BelongsToMany` con `withTimestamps`)
- [X] T004 Ampliar `app/Models/Planificacion.php`: fillable `fecha_hasta`/`hora_hasta`, cast `fecha_hasta => date`, `trabajos(): BelongsToMany` (`withTimestamps`, orden por nombre), `scopeQueSolapa($q, $desde, $hasta, bool $hastaExclusivo = false)`, `esTodoElDia()`, `textoFecha()` ("14/12/2026" o "14/12/2026 al 15/12/2026"), `textoHorario()` ("09:00 a 13:00" / "desde las 09:00" / "Todo el día") (research D9); evento `saving` que completa `fecha_hasta = fecha` si viene vacía (red para cualquier camino de alta, incluidos tests y seeders existentes)
- [X] T005 Ampliar `app/Http/Requests/Planificacion/ReglasPlanificacion.php::alta($prefijo)`: `fecha_hasta` (`nullable|date|after_or_equal:{p}fecha` + closure máx. 31 días), `todo_el_dia` (`nullable|boolean`), `hora` (`exclude_if:{p}todo_el_dia,1|required_if_declined:{p}todo_el_dia|nullable|date_format:H:i`), `hora_hasta` (`exclude_if:{p}todo_el_dia,1|nullable|date_format:H:i|after:{p}hora`, requiere hora), `trabajo_ids` (`nullable|array`), `trabajo_ids.*` (`integer|exists:trabajos,id`); mensajes en español del contrato (`contracts/planificaciones-api.md`); verificar que `StorePlanificacionRequest` y `UpdatePlanificacionRequest` heredan las reglas
- [X] T006 Agregar en `app/Http/Requests/StoreVentaRequest.php` los `attributes()`/mensajes legibles de `planificacion.fecha_hasta`, `planificacion.hora_hasta`, `planificacion.todo_el_dia`, `planificacion.trabajo_ids`
- [X] T007 Extraer en `app/Services/Planificaciones/CrearPlanificacion.php` un método público `normalizar(array $datos): array` (fecha_hasta ?? fecha; todo_el_dia=1 ⇒ hora y hora_hasta null) y `sincronizarTrabajos(Planificacion $p, array $datos)` (tipo envio ⇒ `sync([])`, si no `sync(trabajo_ids ?? [])`) y usarlos en `ejecutar()` (research D2, D4)
- [X] T008 Usar `normalizar()` y `sincronizarTrabajos()` en `PlanificacionController::update` (`app/Http/Controllers/PlanificacionController.php`), guardando `fecha_hasta` y `hora_hasta`
- [X] T009 [P] Test `tests/Feature/Planificaciones/MigracionRangoPlanificacionesTest.php`: con `RefreshDatabase`, ejecutar `down()` de la migración (`(require base_path('database/migrations/2026_12_09_100001_...php'))->down()`), insertar con `DB::table` filas del esquema viejo (una con hora, una sin hora), ejecutar `up()` y verificar `fecha_hasta = fecha`, `hora` intacta, `hora_hasta` null, 2 trabajos sembrados; y que `down()` deja el esquema anterior (US4, FR-021, SC-003)
- [X] T010 Correr `tests/Feature/Planificaciones/` y `tests/Feature/Calendario/` sin cambios: deben seguir verdes gracias al default de T004 (los que insertan con `DB::table` sin `fecha_hasta`, si los hay, se ajustan)

**Checkpoint**: migración aplicada, alta/edición siguen funcionando igual con el contrato viejo (suite de planificaciones verde).

---

## Phase 3: User Story 1 — Trabajos a realizar (P1) 🎯

**Goal**: elegir uno o más trabajos de una lista editable en Instalación/Otro y verlos en todas las vistas.
**Independent Test**: instalación con dos trabajos (uno creado al vuelo) visible en Ver, Calendario y tabla.

### Tests

- [X] T011 [P] [US1] `tests/Feature/Planificaciones/TrabajoAbmTest.php`: opciones (orden alfabético), alta, alta de nombre repetido sin distinguir mayúsculas/espacios devuelve el existente, renombrar, renombrar a nombre de otro ⇒ 422, eliminar sin uso, eliminar en uso ⇒ 409, permisos (sin `planificaciones.crear` ⇒ 403) (contracts/trabajos-api.md)
- [X] T012 [P] [US1] `tests/Feature/Planificaciones/PlanificacionTrabajosTest.php`: alta con `trabajo_ids` en instalación y otro; envío ignora/limpia trabajos; editar de instalación a envío borra los trabajos; `show`/`detalle`/`data` devuelven trabajos ordenados; bloque `planificacion.trabajo_ids` en `POST ventas`
- [X] T013 [US1] Ampliar `tests/Feature/Planificaciones/PlanificacionSinEfectosTest.php` con alta/renombre/borrado de trabajos y asignación a una planificación: cero movimientos de stock, tesorería y comprobantes (FR-022)

### Implementación

- [X] T014 [US1] Crear `app/Http/Controllers/TrabajoController.php` (`opciones`, `store` con nombre recortado (`trim`) y búsqueda `LOWER(nombre)`, `update` con unicidad case-insensitive excluyendo el propio id, `destroy` con 409 si `planificaciones()->exists()`) (research D3)
- [X] T015 [US1] Registrar rutas en `routes/web.php` dentro del grupo `planificaciones` (URLs `planificaciones/trabajos/...`, nombres `planificaciones.trabajos.*`): `GET trabajos/opciones` (ver), `POST trabajos`, `PATCH trabajos/{trabajo}`, `DELETE trabajos/{trabajo}` (crear) — rutas fijas ANTES de `{planificacion}`
- [X] T016 [US1] Exponer trabajos en `PlanificacionController` (`show`: `trabajos:[{id,nombre}]`; `detalle`: `trabajos`; `data`: `trabajos:[nombre…]`) con eager loading `trabajos:id,nombre`
- [X] T017 [US1] `CalendarioController::aEvento`: agregar " · Trabajo1, Trabajo2" al título después del técnico y `extendedProps.trabajos`; eager load
- [X] T018 [US1] Modal (`resources/views/planificaciones/_modal.blade.php`): bloque `#pl-trabajos-wrap` con `<select id="pl-trabajos" multiple>` y link "Editar lista"; nuevo modal `#modal-trabajos-lista` (tabla de trabajos con renombrar inline / eliminar con confirmación); bloque `#vp-trabajos-wrap` en el modal Ver
- [X] T019 [US1] `resources/js/planificaciones.js`: Select2 múltiple de trabajos (`dropdownParent` = modal, opción "＋ Crear…" reutilizando `#modal-nuevo-catalogo-planificacion` con catálogo `trabajo`, reapertura con `setTimeout(() => $el.select2('open'), 0)` tras elegir); mostrar/ocultar `#pl-trabajos-wrap` según tipo (Instalación/Otro); `trabajo_ids` en `payload()` (vacío si envío); precarga al editar; "Editar lista" con refresco de opciones y quitar de la selección los eliminados; re-agregar `modal-open` al cerrar el modal apilado
- [X] T020 [US1] `resources/js/planificaciones.js`: trabajos en el modal Ver y debajo del tipo (letra chica) en la columna Tipo de la tabla del detalle de Venta; trabajos en el resumen del borrador (`_trabajos` con los nombres) y su render en `resources/js/ventas.js` (`#planificacion-resumen-texto`)

**Checkpoint**: US1 completa y testeable sola.

---

## Phase 4: User Story 2 — Varios días (P1)

**Goal**: una planificación con fecha desde/hasta, visible como un evento multi-día y arrastrable entero.
**Independent Test**: planificación 14–15/12 visible como una barra y en la vista del 15 sola; arrastre la corre entera.

### Tests

- [X] T021 [P] [US2] `tests/Feature/Planificaciones/PlanificacionRangoHorarioTest.php` (parte rango): fecha_hasta vacía ⇒ = fecha; anterior ⇒ 422 con mensaje; 32 días ⇒ 422; 31 ⇒ ok; `data` con filtro `desde/hasta` incluye por solapamiento (empieza antes, termina dentro); `detalle.fecha_ar` con "al"; bloque `planificacion.fecha_hasta` inválido en `POST ventas` ⇒ la venta no se guarda
- [X] T022 [P] [US2] `tests/Feature/Calendario/CalendarioRangoTest.php`: evento multi-día con `allDay` y `end = fecha_hasta + 1`; aparece pidiendo un rango que sólo contiene su último día; no aparece si termina antes del rango

### Implementación

- [X] T023 [US2] `PlanificacionController::data`: filtros `desde/hasta` con `queSolapa`; `fecha_ar` = `textoFecha()`; `show` devuelve `fecha_hasta`; `detalle` devuelve `fecha_ar` (rango) y `fecha_hasta_ar`
- [X] T024 [US2] `CalendarioController::eventos`: filtro por solapamiento con `end` exclusivo; `aEvento`: multi-día ⇒ `allDay`, `end = fecha_hasta + 1 día`; `extendedProps.fecha_hasta`
- [X] T025 [US2] Modal: renombrar "Fecha" a "Fecha desde" y agregar `#pl-fecha-hasta` (`data-fecha-ar`) en `_modal.blade.php`; en `planificaciones.js`: `fecha_hasta` en `payload()` con `AppFecha.get`, precarga con `AppFecha.set`, autoajuste al cambiar fecha desde (vacía o anterior ⇒ = desde), validación del borrador (`validarBorrador`: anterior / > 31 días), limpieza en alta nueva
- [X] T026 [US2] `resources/js/calendario.js`: `eventDurationEditable: false`; `eventDrop` con `info.delta` corre `fecha` y `fecha_hasta` del dato de `show()`, reenvía `fecha_hasta`, `trabajo_ids`, `hora_hasta`, `todo_el_dia` (franja de día completo ⇒ 1) además de lo actual; revierte si falla (research D6)
- [X] T027 [US2] Rango en tabla del detalle de Venta, modal Ver y resumen del borrador (`textoRango()` en JS para el borrador; tabla/Ver usan `fecha_ar` del backend)

**Checkpoint**: US1 + US2 funcionando.

---

## Phase 5: User Story 3 — Horario y "Todo el día" (P2)

**Goal**: hora desde/hasta o "Todo el día".
**Independent Test**: una de 09:00 a 13:00 y otra todo el día, bien mostradas en Calendario, Ver y tabla.

### Tests

- [X] T028 [P] [US3] `PlanificacionRangoHorarioTest` (parte horario): `todo_el_dia=1` descarta horas; `todo_el_dia=0` sin hora ⇒ 422 "Ingresá la hora desde…"; hora_hasta ≤ hora ⇒ 422; hora_hasta sin hora ⇒ 422; sin `todo_el_dia` y sin hora ⇒ ok (compatibilidad); `detalle.horario_ar` en los tres formatos; `show.todo_el_dia`
- [X] T029 [P] [US3] `CalendarioRangoTest` (parte horario): un día con hora y hora_hasta ⇒ `start`/`end` con hora, `allDay=false`; multi-día con horario ⇒ título empieza con "09:00–17:00 ·"

### Implementación

- [X] T030 [US3] `PlanificacionController`: `show` (`hora_hasta`, `todo_el_dia`), `detalle` (`hora_hasta`, `todo_el_dia`, `horario_ar`), `data` (`horario_ar`, `hora_hasta` recortada a HH:MM)
- [X] T031 [US3] `CalendarioController::aEvento`: `end` con hora_hasta en eventos de un día; prefijo de horario en el título de multi-día
- [X] T032 [US3] Modal: casilla `#pl-todo-el-dia` + `#pl-hora` (rotulado "Hora desde") + `#pl-hora-hasta` en `_modal.blade.php`; en `planificaciones.js`: mostrar/ocultar horas con la casilla, marcada por defecto en alta y según `todo_el_dia` al editar, `normalizarHora()` también en hora hasta, `todo_el_dia`/`hora_hasta` en `payload()` y en `validarBorrador()` (hora desde obligatoria sin la casilla, hasta > desde)
- [X] T033 [US3] `calendario.js` `eventDrop`: soltado en franja horaria ⇒ `todo_el_dia=0`, `hora` = hora de la franja, `hora_hasta` corrida lo mismo (vacía si pasa de 23:59); soltado en día completo ⇒ `todo_el_dia=1`
- [X] T034 [US3] Horario en tabla del detalle de Venta (`fecha_ar` + `horario_ar`), Ver (`vp-fecha` con `horario_ar`) y resumen del borrador

**Checkpoint**: las cuatro historias completas.

---

## Phase 6: Polish & Cross-Cutting

- [X] T035 `npm run build` y correr `php artisan test tests/Feature/Planificaciones tests/Feature/Calendario tests/Feature/TransportistaAbmTest.php tests/Feature/Ventas` (o el filtro equivalente de venta con planificación); suite completa y comparación contra `main` (0 fallas nuevas)
- [X] T036 Recorrido manual de `quickstart.md` §3–§5 en Chrome DevTools contra MySQL local (incluye consola sin errores y el gotcha de modales apilados)
- [X] T037 Actualizar `docs/documentacion_principal_crm.md` §3.6ter: pasar la spec 120 de "pendiente de implementar" a "implementada" con fecha y cualquier corrección del recorrido manual (regla: documentar cada arreglo)
- [X] T038 Marcar tareas [X] y actualizar la memoria del proyecto con el estado (sin commit ni deploy hasta que el usuario lo pida)

---

## Dependencies & Execution Order

- Phase 2 (T002–T010) bloquea todo. T003 en paralelo con T004–T008.
- US1 (Phase 3), US2 (Phase 4) y US3 (Phase 5) dependen sólo de Phase 2, pero tocan los mismos archivos
  (`PlanificacionController`, `CalendarioController`, `_modal.blade.php`, `planificaciones.js`,
  `calendario.js`): ejecutarlas **en secuencia** US1 → US2 → US3. Los tests marcados [P] de cada
  historia sí son paralelizables entre sí (archivos distintos).
- T026 (arrastre del rango) y T033 (arrastre con horario) tocan la misma función: T033 extiende T026.
- Phase 6 al final.

## Parallel Example

```text
# Phase 3, tests juntos:
T011 TrabajoAbmTest.php   |   T012 PlanificacionTrabajosTest.php
# Phase 4, tests juntos:
T021 PlanificacionRangoHorarioTest.php (rango)   |   T022 CalendarioRangoTest.php
```

## Implementation Strategy

MVP = Phase 2 + US1 (trabajos), que es lo primero que pidió el negocio. Después US2 (varios días) y
US3 (horario). Se entrega todo junto en un solo deploy (la migración es una sola).
