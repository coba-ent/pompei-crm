# Implementation Plan: Planificaciones — trabajos a realizar y rangos de fecha/hora

**Branch**: `120-planificaciones-rangos-trabajos` | **Date**: 2026-12-09 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/120-planificaciones-rangos-trabajos/spec.md`

## Summary

Se amplía el módulo Planificaciones (specs 107/108) con tres cosas pedidas por el negocio: un catálogo
editable de **Trabajos** (selección múltiple, sólo Instalación/Otro), **rango de fechas** (desde/hasta,
máx. 31 días) y **horario desde/hasta** con casilla **"Todo el día"**. Enfoque: migración aditiva que
conserva `fecha`/`hora` como "desde" y agrega `fecha_hasta`/`hora_hasta` (backfill `fecha_hasta = fecha`),
tablas `trabajos` + `planificacion_trabajo`, "todo el día" derivado de `hora IS NULL`, filtros por
solapamiento de rangos, y cambios en el modal compartido, Ver, tabla del detalle de Venta, Calendario
(eventos multi-día y arrastre que corre el rango completo) y el borrador de Nueva Venta.

## Technical Context

**Language/Version**: PHP 8.2 (Laravel 12), JavaScript (jQuery, ES2015+ compilado por Vite)

**Primary Dependencies**: Eloquent, Yajra DataTables, Select2 y FullCalendar 5.5.1 del template NexaDash, `AppFecha` (`resources/js/fecha-ar.js`)

**Storage**: MySQL (producción y local); SQLite en memoria para la suite de tests

**Testing**: PHPUnit (Feature tests en `tests/Feature/Planificaciones`, `tests/Feature/Calendario`); validación manual en Chrome DevTools contra MySQL local

**Target Platform**: Web (VPS Linux, php-fpm)

**Project Type**: web app monolítica (Laravel + Blade)

**Performance Goals**: sin cambios perceptibles; el filtro por solapamiento usa índice `(fecha, fecha_hasta)`

**Constraints**: CLAUDE.md reglas 1–6 (DataTables server-side, modales AJAX sin recarga, toasts, Select2 en selects dinámicos con reapertura en carga en lote, fechas `data-fecha-ar`, horas en texto 24 h); migración segura sobre datos productivos

**Scale/Scope**: decenas a cientos de planificaciones; catálogo de trabajos de decenas de filas

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principio | Evaluación |
|---|---|
| I. Documentación como fuente de verdad | ✅ Se actualizan `documentacion_principal_crm.md` §3.6ter (trabajos, rango, horario) y `modelo_datos.md` (`planificaciones` ampliada, `trabajos`, `planificacion_trabajo`) antes de `tasks`. |
| II. Spec-driven | ✅ Esta spec (cadena completa hasta analyze). |
| III. Corrección fiscal (ARCA) | ✅ No aplica: el módulo no toca comprobantes (FR-022, test existente se amplía). |
| IV. Testing donde hay dinero/impacto fiscal | ✅ Sin dinero; igual se testean migración de existentes (riesgo de perder citas), validaciones de rango/horario, filtros por solapamiento, catálogo (unicidad, 409 en uso) y la garantía sin efectos. |
| V. Convenciones Laravel + español | ✅ `Trabajo`, `TrabajoController`, `fecha_hasta`, `hora_hasta`, `scopeQueSolapa`. |
| Reglas de UI (CLAUDE.md) | ✅ Select2 múltiple con reapertura (regla 5), `data-fecha-ar` para fecha hasta (regla 6), horas en texto 24 h, modales + AJAX + toasts. Tabla del detalle sin columnas nuevas (colReorder/stateSave intactos). |
| Fidelidad a Contagram | ✅ No aplica: Planificaciones es funcionalidad propia (política del 19/09/2026). |

Re-check post-diseño: sin violaciones.

## Project Structure

### Documentation (this feature)

```text
specs/120-planificaciones-rangos-trabajos/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── planificaciones-api.md
│   └── trabajos-api.md
├── checklists/
└── tasks.md
```

### Source Code (repository root)

```text
database/migrations/2026_12_09_100001_rango_y_trabajos_en_planificaciones.php   # nueva
app/Models/Planificacion.php                     # fecha_hasta, hora_hasta, trabajos(), scopeQueSolapa, textoFecha/textoHorario
app/Models/Trabajo.php                           # nuevo
app/Http/Controllers/TrabajoController.php       # nuevo (opciones/store/update/destroy)
app/Http/Controllers/PlanificacionController.php # data/show/detalle/update: campos nuevos, solapamiento, trabajos
app/Http/Controllers/CalendarioController.php    # eventos multi-día, solapamiento, título con trabajos
app/Http/Requests/Planificacion/ReglasPlanificacion.php  # fecha_hasta, todo_el_dia, hora_hasta, trabajo_ids
app/Http/Requests/StoreVentaRequest.php          # attributes de los campos nuevos del bloque planificacion
app/Services/Planificaciones/CrearPlanificacion.php      # fecha_hasta ?? fecha, todo_el_dia, sync trabajos
routes/web.php                                   # grupo trabajos dentro de planificaciones
resources/views/planificaciones/_modal.blade.php # campos nuevos + modal "Editar lista" + bloque trabajos en Ver
resources/js/planificaciones.js                  # formulario, Select2 trabajos, Editar lista, tabla, Ver, borrador
resources/js/calendario.js                       # eventDrop con delta, eventDurationEditable:false
resources/js/ventas.js                           # resumen del borrador (si arma el texto ahí)
tests/Feature/Planificaciones/*                  # nuevos + ajustes
tests/Feature/Calendario/CalendarioRangoTest.php # nuevo
docs/documentacion_principal_crm.md, docs/modelo_datos.md
```

**Structure Decision**: se extiende el módulo existente en su lugar; la lógica de alta sigue
centralizada en `CrearPlanificacion` + `ReglasPlanificacion::alta($prefijo)` (dos caminos de alta, una
regla). `update` del controlador reutiliza un helper común con el servicio para normalizar
rango/horario/trabajos (no duplicar la regla "envío ⇒ sin trabajos").

## Complexity Tracking

Sin violaciones de la constitución. Única desviación de un patrón existente: "Editar lista" en lugar
de lápiz/tacho junto a la etiqueta (research D7), justificada por la selección múltiple.
