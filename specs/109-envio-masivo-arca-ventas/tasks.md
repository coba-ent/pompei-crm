# Tasks: Envío masivo de Ventas a ARCA

**Feature**: 109-envio-masivo-arca-ventas | **Fecha**: 2026-09-20
**Input**: [spec.md](./spec.md) · [plan.md](./plan.md) · [research.md](./research.md) · [data-model.md](./data-model.md) · [contracts/](./contracts/envio-masivo-arca-api.md) · [quickstart.md](./quickstart.md)

**Tests**: incluidos y **obligatorios**. No es opcional acá: la constitución (Principio IV) exige
tests para toda lógica con impacto fiscal, y esta feature emite comprobantes irreversibles ante ARCA.

---

## Convenciones

- `[P]` = puede ejecutarse en paralelo (archivos distintos, sin dependencias pendientes).
- `[US1]`/`[US2]`/`[US3]` = user story de `spec.md`. Setup, Foundational y Polish no llevan etiqueta.
- Cada tarea indica la ruta exacta del archivo.

---

## Phase 1: Setup

Sin instalación de dependencias: la feature usa el stack existente. Sólo preparación del entorno.

- [X] T001 Verificar que la branch activa es `109-envio-masivo-arca-ventas` y que `.specify/feature.json` apunta a `specs/109-envio-masivo-arca-ventas`
- [X] T002 Correr la suite de regresión de spec 040 y **guardar el resultado como línea base**: `php artisan test --filter=EnvioManualArca`

> **T002 no es ceremonia.** Es la línea base contra la que se valida la extracción de `EnvioArcaVenta`
> (Phase 2). Si no se sabe que estaban verdes antes, no se puede afirmar que la extracción no rompió
> nada fiscal.

---

## Phase 2: Foundational — extracción del servicio de envío individual

**⚠️ BLOQUEANTE**: todas las user stories dependen de esta fase. Toca código fiscal en producción.

- [X] T003 Crear el value object `ResultadoEnvio` en `app/Services/Arca/ResultadoEnvio.php` con los campos `id`, `estado`, `cae`, `cae_vencimiento`, `numero`, `mensaje` y constructores nombrados (`aprobado`, `rechazado`, `omitida`, `noEnviada`) según [contracts §estado](./contracts/envio-masivo-arca-api.md)
- [X] T004 Crear `app/Services/Arca/EnvioArcaVenta.php` con `enviar(Venta $venta): ResultadoEnvio`, **moviendo tal cual** (sin reescribir) el armado del payload y el manejo de excepciones de `VentaController::enviarArca()` (líneas ~780-818)
- [X] T005 Refactorizar `VentaController::enviarArca()` en `app/Http/Controllers/VentaController.php` para delegar en `EnvioArcaVenta`, preservando **exactamente** el contrato JSON actual (mismas claves, mismos códigos HTTP, mismos textos)
- [X] T006 Volver a correr `php artisan test --filter=EnvioManualArca` y confirmar que pasa **sin haber modificado ningún test**

> **T006 es un gate, no una tarea más.** Si algún test de spec 040 necesita cambiar, la extracción
> dejó de ser mecánica y alteró comportamiento fiscal: hay que revisar T004/T005 antes de seguir.
> Ver [quickstart §Regresión obligatoria](./quickstart.md).

---

## Phase 3: User Story 1 — Selección múltiple en el listado (P1)

**Objetivo**: llevar a Ventas la mecánica de selección de Productos.

**Test independiente**: se valida entera sin tocar ARCA — marcar, seleccionar todo, extender al
filtro, cerrar, y comprobar que paginar/filtrar limpia la selección. Ver
[quickstart §Flujo 1](./quickstart.md).

- [X] T007 [US1] Agregar la columna de checkbox como primera columna del `<thead>` de `resources/views/ventas/index.blade.php`, con `id="chk-seleccionar-todo"` en la cabecera
- [X] T008 [US1] Agregar la barra de selección (`#barra-seleccion` con cantidad, **link "Enviar a ARCA"** como acción masiva, link "seleccionar todas" y botón de cerrar) en `resources/views/ventas/index.blade.php`, calcando la de `resources/views/productos/index.blade.php` líneas 185-194 (FR-003, FR-009)
- [X] T009 [US1] Agregar la columna de checkbox al array `columns` de la DataTable en `resources/js/ventas.js` (render con `js-chk-venta` + `data-id`), y **correr en uno** los índices de `order` y del botón `colvis` que hoy referencian la columna 0
- [X] T010 [US1] Implementar la mecánica de selección en `resources/js/ventas.js`: `Set` de ids, flag `seleccionarTodos`, `actualizarBarraSeleccion()`, `limpiarSeleccion()`, y los handlers de checkbox de fila, checkbox de cabecera, link "seleccionar todas" y botón de cerrar (FR-001..FR-004, FR-006, FR-007)
- [X] T011 [US1] Enganchar `tabla.on('preXhr.dt', limpiarSeleccion)` en `resources/js/ventas.js` para que cualquier recarga limpie la selección, **incluida la extendida** (FR-005)

> **Cuidado con T009**: la tabla de Ventas tiene `order: [[3, 'desc']]`, `stateSave: true` y un `colvis`
> que excluye la columna 0 por ser "Acciones". Al insertar la columna de checkbox al principio, todos
> esos índices se desplazan. Además `stateSave` guarda el estado viejo en `localStorage`: hay que
> invalidarlo (cambiar `stateSaveWebStorage` o la versión del state) o los usuarios existentes verán
> columnas desalineadas.

**Checkpoint**: el listado permite seleccionar igual que Productos. Sin acción masiva todavía.

---

## Phase 4: User Story 3 — Clasificación previa (P2, pero precede a US2 técnicamente)

**Objetivo**: saber antes de confirmar qué se envía y qué se omite.

**Nota de orden**: US3 es P2 en prioridad de negocio, pero su endpoint es el que congela el conjunto
que US2 consume. Se implementa antes por dependencia técnica, no por prioridad.

**Test independiente**: seleccionar una mezcla de facturables y no facturables y verificar la
clasificación con sus motivos. Ver [quickstart §Flujo 2](./quickstart.md).

- [X] T012 [P] [US3] Crear `app/Http/Requests/Venta/EnvioMasivoArcaRequest.php` validando `ids` (array de enteros) y `todos_del_filtro` (booleano), con la regla de que al menos uno debe venir
- [X] T013 [US3] Crear `app/Services/Arca/EnvioMasivoVentas.php` con la constante `TAMANO_TANDA = 10` y el método `clasificar(array $ids): array` que separa enviables de omitidas usando **`Venta::puedeEnviarseAArca()`** (nunca un `whereHas` propio — ver [data-model §comprobantes_fiscales](./data-model.md))
- [X] T014 [US3] Implementar `motivoOmision(Venta $venta): string` en `EnvioMasivoVentas` devolviendo el texto por causa (ya tiene CAE aprobado / tipo de comprobante no fiscal / facturación electrónica desactivada)
- [X] T015 [US3] Agregar `previsualizarEnvioMasivo()` a `app/Http/Controllers/VentaController.php`: resuelve el conjunto (ids explícitos, o `queryFiltrada($request)->pluck('id')` si `todos_del_filtro`), verifica `CertificadoFiscal::activo()` devolviendo 422 si falta, y responde según [contracts §1](./contracts/envio-masivo-arca-api.md)
- [X] T016 [US3] Registrar la ruta `POST ventas/arca/masivo/previsualizar` como `ventas.arca.masivo.previsualizar` en `routes/web.php`, **dentro del grupo `Route::middleware('permiso:ventas.ver')->prefix('ventas')`** (línea ~388) y **antes** de cualquier ruta `ventas/{venta}` (FR-010)
- [X] T017 [US3] Crear `resources/views/ventas/_modales_arca_masivo.blade.php` con el modal de confirmación: totales a enviar/omitir, lista de omitidas con motivo, advertencia de irreversibilidad y botón de confirmar (FR-012, FR-013)
- [X] T018 [US3] Incluir el partial en `resources/views/ventas/index.blade.php`
- [X] T019 [US3] En `resources/js/ventas.js`, enganchar la acción de la barra: llamar a `previsualizar`, pintar la clasificación en el modal, y desactivar el botón de confirmar si `total_enviables === 0` (FR-014); el 422 va por **toast** (FR-015)

**Checkpoint**: el usuario ve qué se va a enviar y qué no, y puede cancelar. Todavía no se contacta ARCA.

---

## Phase 5: User Story 2 — Envío por tandas con resultado por Venta (P1)

**Objetivo**: emitir y mostrar el desenlace de cada Venta.

**Test independiente**: confirmar un lote y verificar que cada Venta reporta su resultado y que las
aprobadas quedan facturadas. Ver [quickstart §Flujo 3](./quickstart.md).

- [X] T020 [US2] Implementar `procesarTanda(array $ids): array` en `app/Services/Arca/EnvioMasivoVentas.php`: recorre los ids **secuencialmente** (FR-024a), recarga cada Venta fresca, **reevalúa `puedeEnviarseAArca()` antes de emitir** (FR-027) y delega en `EnvioArcaVenta::enviar()`
- [X] T021 [US2] En `procesarTanda`, capturar `ArcaRechazoException` como resultado individual (el bucle continúa) y `ArcaNoDisponibleException` como **corte** de la tanda, marcando las restantes como `no_enviada` y devolviendo `arca_no_disponible: true` (FR-021, FR-023)
- [X] T022 [US2] Agregar `enviarArcaMasivoTanda()` a `app/Http/Controllers/VentaController.php`, validando el máximo de ids **contra `EnvioMasivoVentas::TAMANO_TANDA`** (no un `10` hardcodeado: el tamaño vive en un solo lugar) y respondiendo según [contracts §2](./contracts/envio-masivo-arca-api.md) (FR-024b)
- [X] T023 [US2] Registrar la ruta `POST ventas/arca/masivo/tanda` como `ventas.arca.masivo.tanda` en `routes/web.php`, **dentro del mismo grupo con `permiso:ventas.ver`** que T016 (FR-010)

> **Por qué se insiste con el grupo (T016/T023)**: estos dos endpoints emiten comprobantes fiscales
> irreversibles. El grupo `ventas` ya aplica `permiso:ventas.ver`, así que declararlas **dentro** basta
> — pero declararlas fuera por descuido las dejaría accesibles a cualquier usuario autenticado. Es la
> diferencia entre heredar la protección y no tener ninguna.
- [X] T024 [US2] Agregar al partial `resources/views/ventas/_modales_arca_masivo.blade.php` el modal de progreso: barra de avance, tabla de resultados por Venta y zona de resumen final
- [X] T025 [US2] Implementar en `resources/js/ventas.js` el encadenado de tandas: consumir **únicamente** la lista congelada de enviables que devolvió la previsualización (nunca la selección cruda), de a 10, pintar cada resultado al llegar, y detener el encadenado si `arca_no_disponible` (FR-016, FR-017, FR-018)
- [X] T026 [US2] Pintar el resultado por Venta: aprobadas con número y CAE; rechazadas con el mensaje **literal** de ARCA, sin reformular ni truncar (FR-019, FR-020)
- [X] T027 [US2] Mostrar el resumen final (exitosas / fallidas) y mantener el modal abierto hasta cierre explícito del usuario (FR-022)
- [X] T028 [US2] Implementar la guarda contra doble disparo en `resources/js/ventas.js`: deshabilitar la acción mientras hay tandas en vuelo (FR-024)
- [X] T029 [US2] Al cerrar el modal tras emitir al menos un comprobante, disparar `tabla.ajax.reload()` y el refresco de KPIs **sin recargar la página** (FR-025)
- [X] T030 [US2] Implementar "Reintentar las no enviadas": rearmar la lista de pendientes con las `no_enviada` y `rechazado`, excluyendo las `aprobado`, y reiniciar el encadenado con confirmación explícita (FR-023a, FR-023b, FR-023c)

**Checkpoint**: feature funcionalmente completa.

---

## Phase 6: Tests (obligatorios — Principio IV)

- [X] T031 [P] Crear `tests/Feature/EnvioMasivoArcaTest.php` cubriendo los 10 escenarios de [quickstart §EnvioMasivoArcaTest](./quickstart.md): clasificación, `todos_del_filtro`, 422 sin certificado, ninguna enviable, límite de tanda, aislamiento de rechazo, corte por caída, mensaje textual, permisos y trazabilidad
- [X] T032 [P] Crear `tests/Feature/EnvioMasivoArcaNoDuplicaTest.php` cubriendo los 5 escenarios de la barrera antidoble-emisión, **incluido el caso de la Venta con rechazo + aprobación** (Venta 24447) que el `morphOne` mal ordenado rompía
- [X] T033 Correr la suite completa: `php artisan test --filter=EnvioMasivoArca` y `php artisan test --filter=EnvioManualArca`

> **T032 es el test más importante de la feature.** Mockea `EnvioArcaVenta` y verifica que **no se
> invoca** para una Venta que obtuvo CAE entre la previsualización y la tanda. Sin este test, la
> barrera de FR-027 puede desaparecer en una refactorización futura sin que nada lo note.

---

## Phase 7: Polish & validación

- [X] T034 [P] Compilar assets (`npm run build`) y verificar que no hay errores de JS en consola
- [~] T035 **BLOQUEADA por decisión del usuario (20/09/2026)**: no se ejecutan los flujos que contactan ARCA. Los Flujos 1 y 2 (selección múltiple y clasificación previa) **sí son seguros** —no emiten nada— y quedan disponibles para cuando se valide. Los Flujos 3, 4 y 5 emiten comprobantes reales: requieren un entorno de prueba con certificado de homologación propio, o se validan recién en el uso real
- [X] T036 Correr la consulta SQL de doble emisión de [quickstart §Verificación en base de datos](./quickstart.md) y confirmar **0 filas** — ✅ 0 filas
- [~] T037 [P] **BLOQUEADA junto con T035**: verificar el responsive del modal de progreso requiere un lote real en curso
- [X] T038 Repasar los 41 ítems de [checklists/fiscal.md](./checklists/fiscal.md) contra la implementación final, con foco en CHK001, CHK004 y CHK037 — ✅ los tres verificados: reevaluación dentro del bucle (`EnvioMasivoVentas` L121), cero consultas ad-hoc a `comprobantes_fiscales` para decidir elegibilidad, y tests de spec 040 sin modificar (17/17, 101 assertions)

---

## Phase 8: Ampliación 2026-12-06 — integración a main y pedidos del usuario

**Contexto**: la rama original quedó 76 commits atrás de main. Se armó `109-envio-masivo-arca` desde
main con sólo la spec 109, y en la revisión previa al merge el usuario pidió que la selección no se
pierda al paginar y que la confirmación muestre todas las ventas. El relevamiento de datos encontró
además ~15.700 ventas importadas que el sistema ve como "sin facturar".

- [X] T039 Integrar la 109 sobre main: servicios, requests, rutas, modales y `enviarArca()` delegando en `EnvioArcaVenta` (el payload de main era idéntico al de la rama)
- [X] T040 Columna de checkbox con `colReorder: { fixedColumnsLeft: 2 }` y colvis por clase `.no-colvis` (main agregó colReorder después de la rama; ya no se referencian columnas por índice)
- [X] T041 Selección persistente entre páginas/orden/búsqueda/filtros (FR-005 nuevo): `Set` de ids + sincronización en `draw.dt`, indicador "N en esta página y M en otras"
- [X] T042 Endpoint `POST ventas/arca/masivo/ids` + `VentaController::tablaListado()` compartido con `data()` (FR-007 nuevo); el link suma los ids a la selección
- [X] T043 Previsualización sólo con ids explícitos (JSON), tope 1.000 (FR-035), ids inexistentes como omitidas (FR-036)
- [X] T044 `EnvioMasivoVentas::enviable()` excluye `legacy_id` / `sin_comprobante_fiscal` en clasificación y en la tanda (FR-029); orden por fecha de emisión (FR-030)
- [X] T045 Confirmación con todas las enviables (id, N°, emisión, cliente, total, letra) e importe total; botón "Emitir N comprobante(s)" (FR-012 ampliado)
- [X] T046 Progreso con todas las filas "En cola" desde el arranque, estado en el lugar, contadores en vivo, filtro de resultados, aviso `beforeunload`, aprobadas salen de la selección (FR-031..FR-034)
- [X] T047 Tests nuevos: ids del filtro con buscador, importadas omitidas (clasificación y tanda), orden por fecha, id inexistente, tope — `EnvioMasivoArcaTest` 15/15, `EnvioMasivoArcaNoDuplicaTest` 5/5
- [X] T048 Recorrido en el navegador con un emisor **simulado** local (nunca ARCA): selección en 2 páginas + búsqueda, "Seleccionar las 23", confirmación (3 enviables / 20 importadas omitidas), 2 emitidas + 1 rechazada con texto literal, caída simulada → "No enviada", reintento, cierre → selección de 23 a 21. Datos simulados borrados
- [~] T035/T037 siguen pendientes: el envío real contra ARCA se valida en el primer uso (1 o 2 ventas que igual había que facturar)

---

## Dependencias

```
Phase 1 (Setup)
   └─> Phase 2 (Foundational: EnvioArcaVenta)  ⚠️ BLOQUEANTE + gate T006
          ├─> Phase 3 (US1: selección)          ─┐
          └─> Phase 4 (US3: clasificación)       │ US1 y US3 son independientes
                 └─> Phase 5 (US2: envío)       ─┘  entre sí; US2 depende de ambas
                        └─> Phase 6 (Tests)
                               └─> Phase 7 (Polish)
```

**Orden de las user stories**: US1 y US3 pueden desarrollarse en paralelo tras Phase 2. US2 necesita
la selección (US1) para tener entrada y la clasificación (US3) para tener el conjunto congelado.

---

## Oportunidades de paralelización

| Grupo | Tareas | Motivo |
|---|---|---|
| A | T012 con T013/T014 | FormRequest vs. servicio: archivos distintos |
| B | Phase 3 completa ∥ Phase 4 completa | US1 es front puro; US3 es backend + su modal |
| C | T031 ∥ T032 | Archivos de test independientes |
| D | T034 ∥ T037 | Build vs. verificación visual |

**Nota**: dentro de Phase 5 hay poca paralelización real — T020→T021→T022 es una cadena, y el front
(T025-T030) depende del contrato que fija T022.

---

## Estrategia de implementación

### MVP mínimo

**Phase 1 + Phase 2 + Phase 3** ya entregan valor: el listado de Ventas queda a la par de Productos
en selección múltiple, y la extracción de `EnvioArcaVenta` deja el terreno preparado. Es deployable
por sí solo y no cambia comportamiento fiscal.

### Incremento completo

**+ Phase 4 + Phase 5** entrega la feature pedida. **Phase 6 no es opcional** (Principio IV): sin los
tests, un cambio futuro puede eliminar la barrera antidoble-emisión en silencio.

### Riesgo a vigilar

El riesgo no está distribuido: se concentra en **T004/T005** (tocar código fiscal en producción) y en
**T020** (la reevaluación previa). El resto es UI y orquestación. Si hay poco tiempo para revisar,
revisar esas tres tareas y T032.

---

## Resumen

| Fase | Tareas | Story |
|---|---|---|
| 1. Setup | T001-T002 | — |
| 2. Foundational | T003-T006 | — |
| 3. Selección múltiple | T007-T011 | US1 (P1) |
| 4. Clasificación previa | T012-T019 | US3 (P2) |
| 5. Envío por tandas | T020-T030 | US2 (P1) |
| 6. Tests | T031-T033 | — |
| 7. Polish | T034-T038 | — |

**Total: 38 tareas.** Sin migraciones. 4 archivos nuevos de código, 2 de test, 4 modificados.
