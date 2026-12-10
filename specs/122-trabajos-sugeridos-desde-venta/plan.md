# Implementation Plan: Trabajos y técnico sugeridos desde la venta

**Branch**: `122-trabajos-sugeridos-desde-venta` | **Date**: 2026-12-10 | **Spec**: [spec.md](spec.md)

## Summary

Cada Trabajo (spec 120) suma un producto vinculado (único) y un técnico. Una migración vincula los 44
trabajos de Mauricio cargados el 10/12/2026 con la misma regla de nombres con que se crearon. Un
endpoint `trabajos/sugeridos` devuelve los trabajos de los productos de una o varias ventas (o de una
lista de productos, para Nueva Venta) y el técnico común. El modal de planificación los tilda al dar de
alta (nunca al editar), sin quitar lo elegido, y precarga el técnico si está vacío. "Editar lista" suma
buscadores de producto y técnico por trabajo.

## Technical Context

**Language/Version**: PHP 8.2 (Laravel 12), JavaScript (jQuery, Vite)
**Primary Dependencies**: Eloquent, Select2 (template NexaDash), endpoint existente `productos.opciones`
**Storage**: MySQL (producción/local), SQLite en memoria (tests)
**Testing**: PHPUnit Feature tests; recorrido en Chrome DevTools contra MySQL local
**Target Platform**: Web (VPS)
**Project Type**: web app Laravel + Blade
**Performance Goals**: la sugerencia es una consulta por `whereIn` sobre `venta_items`; sin impacto
**Constraints**: CLAUDE.md reglas 2, 3 y 5 (modales AJAX, toasts, Select2 con `dropdownParent`/`ajax`);
migración aditiva sobre datos productivos
**Scale/Scope**: decenas de trabajos; ventas con pocos renglones

## Constitution Check

| Principio | Evaluación |
|---|---|
| I. Docs como fuente de verdad | ✅ `documentacion_principal_crm.md` §3.6ter y `modelo_datos.md` (`trabajos`) se actualizan antes de `tasks`. |
| II. Spec-driven | ✅ Cadena completa. |
| III. Corrección fiscal | ✅ No aplica (sin comprobantes; FR-010 cubierto por test existente ampliado). |
| IV. Testing donde hay impacto | ✅ Migración sobre datos reales (vinculación 44/44), unicidad producto↔trabajo, regla de técnico común, no-edición. |
| V. Convenciones + español | ✅ `producto_id`, `tecnico_id`, `sugeridos`, `nombreDesdeProducto`. |
| Reglas de UI | ✅ Select2 con `ajax` para productos (catálogo grande) y `dropdownParent` al modal de la lista; guardado AJAX + toast. |

Sin violaciones.

## Project Structure

```text
database/migrations/2026_12_10_100001_vincular_trabajos_a_productos.php   # nueva
app/Models/Trabajo.php                       # producto(), tecnico(), nombreDesdeProducto(), sugeridos()
app/Http/Controllers/TrabajoController.php   # opciones (+producto/tecnico), update (+producto_id/tecnico_id), sugeridos()
routes/web.php                               # GET planificaciones/trabajos/sugeridos (antes de {planificacion})
resources/views/planificaciones/_modal.blade.php  # aviso "Tildados según la venta"; modal lista modal-lg
resources/js/planificaciones.js              # sugerir en alta + al sumar ventas; Editar lista con producto/técnico
resources/js/ventas.js                       # pasar productoIds a abrirBorrador
resources/views/{calendario/index,ventas/detalle,ventas/form}.blade.php  # rutas trabajosSugeridos, productosOpciones
tests/Feature/Planificaciones/TrabajosSugeridosTest.php
tests/Feature/Planificaciones/TrabajoVinculoProductoTest.php
tests/Feature/Planificaciones/VinculoTrabajosMauricioMigracionTest.php
docs/documentacion_principal_crm.md, docs/modelo_datos.md
```

**Structure Decision**: extender el catálogo y el modal de la spec 120 en su lugar.

## Complexity Tracking

Sin violaciones.
