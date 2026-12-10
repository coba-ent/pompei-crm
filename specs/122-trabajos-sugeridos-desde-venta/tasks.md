# Tasks: Trabajos y técnico sugeridos desde la venta

**Input**: `/specs/122-trabajos-sugeridos-desde-venta/` (spec, plan, research, data-model, contracts, quickstart)
**Tests**: incluidos (migración sobre datos reales + reglas de sugerencia).

## Phase 1: Setup

- [X] T001 Revisar que `docs/documentacion_principal_crm.md` §3.6ter y `docs/modelo_datos.md` (`trabajos`) reflejen spec/plan (ya actualizados en la cadena)

## Phase 2: Foundational

- [X] T002 Migración `database/migrations/2026_12_10_100001_vincular_trabajos_a_productos.php`: `trabajos.producto_id` (FK productos, nullable, unique, nullOnDelete) y `trabajos.tecnico_id` (FK tecnicos, nullable, nullOnDelete); vincular los trabajos existentes usando `Trabajo::nombreDesdeProducto()` sobre productos activos con "Mauricio" en el nombre (sólo si el trabajo no tiene producto y el producto no está vinculado), técnico = el único técnico activo llamado "Mauricio" si existe; `down()` quita columnas (research D2)
- [X] T003 `app/Models/Trabajo.php`: fillable `producto_id`, `tecnico_id`; `producto()`, `tecnico()`; `static nombreDesdeProducto(string): string` (regla exacta del script del 10/12/2026); `static sugeridos(array $productoIds): array` (trabajos ordenados + técnico común activo o null) (research D2, D3)
- [X] T004 [P] Test `tests/Feature/Planificaciones/VinculoTrabajosMauricioMigracionTest.php`: `down()`, crear productos "… Mauricio" (activo/inactivo), técnico Mauricio y trabajos con nombres limpios + uno sin match, `up()`, verificar vínculos y técnico, que el inactivo y el sin match no se vinculan; casos de `nombreDesdeProducto` ("Colocacion vanitory simple Mauricio 30517 30517" → "Colocación vanitory simple", "Visita Mauricio p/presupuesto Mauricio 43135 43135" → "Visita para presupuesto")

## Phase 3: US3 — Vincular trabajos a producto y técnico (P1)

- [X] T005 [P] [US3] Test `tests/Feature/Planificaciones/TrabajoVinculoProductoTest.php`: `opciones` devuelve producto/técnico; `PATCH` con sólo `producto_id`/`tecnico_id` (sin nombre) guarda; quitar (null); producto ya vinculado a otro ⇒ 422 con el nombre del otro; técnico inexistente ⇒ 422; borrar el producto deja el trabajo sin vínculo
- [X] T006 [US3] `TrabajoController::opciones` (eager `producto:id,nombre`, `tecnico:id,nombre`) y `update` (`nombre` sometimes; `producto_id`/`tecnico_id` nullable exists; unicidad con mensaje "Ese producto ya está vinculado a «X»") en `app/Http/Controllers/TrabajoController.php`
- [X] T007 [US3] (después de T008) "Editar lista": `#modal-trabajos-lista` a `modal-lg` en `resources/views/planificaciones/_modal.blade.php`; en `resources/js/planificaciones.js` cada fila suma Select2 de producto (`ajax` a `rutas.productosOpciones`, `dropdownParent` el modal de la lista, preselección con el producto actual) y de técnico (catálogo `tecnicos` activo, allowClear), guardado inmediato por `PATCH` con toast; error 422 revierte el select y muestra el mensaje
- [X] T008 [US3] Agregar `trabajosSugeridos` y `productosOpciones` a `PlanificacionesConfig.rutas` en `resources/views/calendario/index.blade.php`, `resources/views/ventas/detalle.blade.php`, `resources/views/ventas/form.blade.php`

## Phase 4: US1 — Trabajos tildados según la venta (P1) 🎯

- [X] T009 [P] [US1] Test `tests/Feature/Planificaciones/TrabajosSugeridosTest.php`: por `venta_ids` y por `producto_ids`; producto repetido ⇒ una vez; venta sin productos vinculados ⇒ vacío; sin parámetros ⇒ vacío; orden alfabético; permiso `planificaciones.ver`
- [X] T010 [US1] `TrabajoController::sugeridos` + ruta `GET planificaciones/trabajos/sugeridos` (antes de `{planificacion}`) en `routes/web.php`
- [X] T011 [US1] `resources/js/planificaciones.js`: `aplicarSugerencias({ventaIds, productoIds})` — sólo en alta (sin `#pl-id`), tipo ≠ envío; une la selección de `#pl-trabajos` (agrega al catálogo en memoria si falta), muestra `#pl-trabajos-sugeridos`; falla silenciosa; llamado tras `precargarVentaActual()` y en `select2:select` de `#pl-ventas` con la venta agregada; aviso `<div class="form-text d-none" id="pl-trabajos-sugeridos">Tildados según la venta</div>` en `_modal.blade.php`, oculto en `limpiarForm()`
- [X] T012 [US1] Nueva Venta: `resources/js/ventas.js` pasa `productoIds` (ítems con `producto_id`) a `abrirBorrador`; en `planificaciones.js` `abrirBorrador` llama `aplicarSugerencias({productoIds})` sólo si no hay `opciones.datos`

## Phase 5: US2 — Técnico precargado (P2)

- [X] T013 [P] [US2] En `TrabajosSugeridosTest`: técnico común ⇒ devuelto; técnicos distintos ⇒ null; técnico inactivo ⇒ null; trabajos sin técnico no impiden el común
- [X] T014 [US2] `aplicarSugerencias` precarga `#pl-tecnico` con `tecnicoCatalogo.render(id)` sólo si está vacío y el tipo no es envío

## Phase 6: Polish

- [X] T015 Ampliar `tests/Feature/Planificaciones/PlanificacionSinEfectosTest.php` con vincular producto/técnico y pedir sugerencias: cero efectos (FR-010)
- [X] T016 `npm run build`; tests de Planificaciones/Calendario; suite completa vs `main` (0 fallas nuevas)
- [X] T017 Recorrido de `quickstart.md` en Chrome DevTools contra MySQL local
- [X] T018 Pasar §3.6ter de "pendiente de implementar" a "implementada" con lo que surja del recorrido; marcar tareas y actualizar memoria (sin commit ni deploy hasta que el usuario lo pida)

## Dependencies

Phase 2 → US3 → US1 → US2 → Polish (mismos archivos JS/controlador: en secuencia). Tests [P] entre sí.
MVP: Phase 2 + US3 + US1.
