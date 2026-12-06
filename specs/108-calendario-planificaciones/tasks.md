# Tasks: Calendario de Planificaciones

**Feature**: `108-calendario-planificaciones` | **Input**: [spec.md](./spec.md), [plan.md](./plan.md),
[contracts/](./contracts/), [research.md](./research.md)

> ⚠️ **Bloqueada por la spec 107.** Ninguna de estas tareas puede completarse sin las planificaciones
> implementadas. T001 verifica esa precondición antes de empezar.

**Tests**: SÍ, acotados al endpoint de eventos. La interacción del calendario (arrastre, navegación)
se valida en el navegador con [quickstart.md](./quickstart.md) — no se testea la librería del
template, se testea el dato que se le entrega.

---

## Phase 1: Setup

- [X] T001 Verificar la precondición: la spec 107 está implementada y el modal de planificaciones es **invocable desde afuera** del detalle de Venta (`window.AppPlanificaciones.abrirModal(...)`). Si está acoplado al DOM de la venta, **refactorizarlo primero** en `resources/js/planificaciones.js` — ver [research.md](./research.md) Decisión 2
- [X] T002 [P] Agregar el pagelevel de la vista de calendario en `config/dz.php` reutilizando los assets ya declarados en `app-calender` (`vendor/fullcalendar/css/main.min.css`, `vendor/fullcalendar/js/main.min.js`) más el locale `vendor/fullcalendar/lib/locales/es.js`, select2 y toastr
- [X] T003 [P] Registrar `resources/js/calendario.js` como entrada nueva en `vite.config.js`

---

## Phase 2: Foundational (bloquea las user stories)

- [X] T004 Crear `app/Http/Controllers/CalendarioController.php` con `index()` (devuelve la vista, exige permiso `planificaciones.ver` — FR-020)
- [X] T005 Implementar `eventos()` en `CalendarioController` según [contracts/calendario-api.md](./contracts/calendario-api.md): filtra por rango `start`/`end` (FR-007), devuelve **una entrada por planificación** aunque agrupe N ventas (FR-006), y setea `allDay` según haya hora o no (FR-005)
- [X] T006 Registrar las rutas `calendario` y `calendario/eventos` en `routes/web.php` con el middleware de permisos (FR-019, FR-020)
- [X] T007 [P] Test del endpoint en `tests/Feature/Calendario/CalendarioEventosTest.php`: rango visible, **agrupación única** (un evento con 5 ventas → 1 entrada, FR-006/SC-005), `allDay` correcto, filtros, y bloqueo por permiso

**Checkpoint**: el endpoint devuelve datos correctos, verificable sin UI.

---

## Phase 3: User Story 1 — Ver qué hay planificado (P1) 🎯 MVP

**Goal**: la grilla muestra todos los eventos en sus fechas, en español, distinguibles por tipo y
estado, con vistas mes/semana/día.

**Independent Test**: con planificaciones cargadas, abrir el Calendario y verificar que aparecen
correctamente y que la navegación funciona.

- [X] T008 [P] [US1] Crear `resources/views/calendario/index.blade.php` que extienda `layouts.default`, con el contenedor de la grilla y el `@include` del **modal reutilizado** de la spec 107 (FR-026)
- [X] T009 [US1] Crear `resources/js/calendario.js`: init de FullCalendar v5.5.1 mostrando las planificaciones en sus fechas (FR-001), con `locale: 'es'` (FR-003), vistas mes/semana/día (FR-002) y carga de eventos desde `calendario/eventos` por rango visible (FR-007)
- [X] T010 [US1] Implementar en `calendario.js` el **descarte de respuestas tardías** (FR-008): toda respuesta cuyo rango no coincida con el visible se ignora — ver [research.md](./research.md) Decisión 3
- [X] T011 [P] [US1] Definir los estilos de evento por **tipo** (color) y por **estado** (apariencia; cancelados atenuados) en `public/css/contagram-custom.css` (FR-004), asegurando que el tipo también se lea en el texto del evento y no dependa sólo del color ([research.md](./research.md) Decisión 6)
- [X] T012 [US1] Agregar la entrada **Calendario** en `resources/views/elements/sidebar.blade.php` (FR-019)

**Checkpoint**: ya se responde "qué trabajo hay esta semana" desde una sola pantalla (SC-001).

---

## Phase 4: User Story 2 — Gestionar desde el calendario (P1)

**Goal**: abrir, editar, cambiar estado, eliminar y crear eventos sin salir del calendario.

**Independent Test**: abrir un evento desde el calendario, editarlo y marcarlo Realizado;
verificar que se refleja también en el detalle de la venta.

- [X] T013 [US2] Implementar `eventClick` en `resources/js/calendario.js`: abre el modal reutilizado de la 107 con los datos del evento, sin recargar la página (FR-009, FR-026), habilitando **editar, cambiar de estado y eliminar con los mismos campos y reglas que en el detalle de la Venta** (FR-010)
- [X] T014 [US2] Implementar `dateClick` en `calendario.js`: abre el modal de alta con la fecha del día clickeado **precargada con `AppFecha.set()`**, nunca asignación cruda (FR-011, FR-024)
- [X] T015 [US2] Refrescar la grilla en el lugar tras cada alta/edición/borrado/cambio de estado, **siempre por modal + AJAX y sin recargar la página** (FR-021), con toast de resultado (FR-012, FR-022)
- [X] T016 [US2] Verificar que las operaciones usan los endpoints de la spec 107 y operan sobre **el mismo dato** que el detalle de la Venta, sin copia ni espejo (FR-013) — comprobar el ida y vuelta en ambos sentidos: un cambio en el calendario se ve en la venta y uno en la venta se ve en el calendario (SC-003)

**Checkpoint**: el calendario es operativo, no sólo informativo — que era el pedido explícito.

---

## Phase 5: User Story 3 — Filtrar el calendario (P2)

**Goal**: acotar la grilla por tipo, estado, técnico y transportista.

**Independent Test**: aplicar un filtro y verificar que la grilla muestra sólo lo que corresponde,
incluso al navegar de mes.

- [X] T017 [P] [US3] Agregar el panel de filtros (tipo, estado, técnico, transportista) en `resources/views/calendario/index.blade.php` usando **Select2** (FR-016, FR-023)
- [X] T018 [US3] Implementar en `calendario.js` el envío de los filtros al endpoint y el refresco de la grilla, **manteniéndolos al navegar de período y al cambiar de vista** (FR-017)
- [X] T019 [US3] Agregar el borrado de todos los filtros de una vez (FR-018)

**Checkpoint**: el calendario sigue siendo legible con volumen alto.

---

## Phase 6: User Story 4 — Reprogramar arrastrando (P3)

**Goal**: mover un evento a otra fecha arrastrándolo.

**Independent Test**: arrastrar un evento y verificar la fecha nueva desde el detalle de la venta;
además, forzar un error y comprobar la reversión.

- [X] T020 [US4] Habilitar `editable` y implementar `eventDrop` en `resources/js/calendario.js`: envía **sólo** fecha (y hora si se soltó en una franja) al endpoint de edición de la 107 (FR-014)
- [X] T021 [US4] Implementar la **reversión ante error** con `info.revert()` más el toast de error (FR-015) — sin esto, un fallo de red deja el evento pintado en una fecha que no se guardó, que es el peor error posible en una agenda ([research.md](./research.md) Decisión 5)

**Checkpoint**: reprogramar toma segundos (SC-002) y nunca miente sobre lo que se guardó.

---

## Phase 7: Polish & Cross-Cutting

- [X] T022 [P] Verificar el comportamiento de un **día con muchos eventos** (~15): la celda no desborda ni rompe la grilla, y ofrece ver los que no entran (edge case)
- [X] T023 [P] Verificar el rendimiento con ~100 eventos en un mes (SC-004)
- [X] T024 Actualizar `docs/documentacion_principal_crm.md §3.6ter` reemplazando el placeholder `specs/<pendiente>-calendario/` por la ruta real, y dejando constancia de que la vista **no altera el esquema de datos**
- [X] T025 Recorrer el checklist de reglas obligatorias de [quickstart.md](./quickstart.md): ninguna recarga, ningún `alert()`, selects de filtro con Select2, ningún `<input type="date">`, modal reutilizado y **cero dependencias nuevas** (FR-025)
- [X] T026 Validar en el navegador los 6 escenarios de [quickstart.md](./quickstart.md) **en local** — con foco en el Escenario 4 punto 3 (reversión del arrastre) y el Escenario 5 punto 3 (navegación rápida entre meses). **Nunca probar en el VPS**
- [X] T027 Confirmar que ninguna operación hecha desde el calendario produjo movimientos de stock, tesorería ni comprobantes fiscales (SC-006), comparando conteos antes/después como en el Escenario 6 del quickstart de la spec 107 — la garantía se hereda, pero se verifica también desde esta pantalla

---

## Dependencies

```
        spec 107 IMPLEMENTADA
                 ↓
Phase 1 (Setup + verificación de precondición)
                 ↓
Phase 2 (Foundational: endpoint + rutas + test)
                 ↓
        Phase 3 (US1, P1) ←── MVP
                 ↓
        Phase 4 (US2, P1)
                 ↓
        ├─→ Phase 5 (US3, P2)
        └─→ Phase 6 (US4, P3)
                 ↓
        Phase 7 (Polish)
```

**Notas**:

- **US2 depende de US1** (necesita la grilla dibujada).
- **US3 y US4 son independientes entre sí**; ambas dependen de US2 (comparten el refresco y los
  toasts).
- **T007 (test del endpoint) puede hacerse apenas termine T005**, antes de tocar el frontend.

## Parallel Opportunities

- **Phase 1**: T002 y T003 en paralelo.
- **Phase 3**: T008 y T011 en paralelo (vista y estilos son archivos distintos).
- **Entre fases**: cerrada la Phase 4, un desarrollador puede tomar Phase 5 y otro Phase 6.

## Implementation Strategy

**MVP = Phase 1 + 2 + 3 (US1)**: un calendario de sólo lectura ya responde la pregunta operativa
central y se puede mostrar al usuario para validar la dirección antes de invertir en la gestión.

**Incremento 2**: Phase 4 (US2) — lo vuelve operativo. Acá se cumple el pedido explícito del usuario
("gestionar todo esto desde el calendario").

**Incremento 3**: Phase 5 (US3) — filtros, cuando el volumen lo pida.

**Incremento 4**: Phase 6 (US4) — arrastrar, la comodidad final.

> **No ejecutar `/speckit-implement` sin pedido explícito del usuario.**
