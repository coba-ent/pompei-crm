# Implementation Plan: Calendario de Planificaciones

**Branch**: `108-calendario-planificaciones` | **Date**: 2026-09-19 | **Spec**: [spec.md](./spec.md)

**Depends on**: `specs/107-planificaciones-ventas/` — **debe estar implementada antes**.

## Summary

Vista nueva de **Calendario** que muestra las Planificaciones de la spec 107 sobre una grilla
mensual/semanal/diaria y permite gestionarlas desde ahí (abrir, editar, cambiar estado, eliminar,
crear en un día vacío, reprogramar arrastrando), con filtros por tipo/estado/técnico/transportista.

Usa **FullCalendar v5.5.1 ya incluido en el template** (verificado en el repo), en español. No
introduce entidades nuevas ni dependencias nuevas: es una **vista** sobre datos existentes.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12
**Primary Dependencies**: FullCalendar v5.5.1 (`public/vendor/fullcalendar`, ya registrado en
`config/dz.php` como pagelevel `app-calender`), Select2, Toastr, Bootstrap 5 (NexaDash)
**Storage**: MySQL — **sin tablas nuevas**. Lee `planificaciones`, `planificacion_venta`,
`tecnicos`, `transportistas` (spec 107)
**Testing**: PHPUnit (Feature) para el endpoint de eventos; validación manual en navegador para la
interacción del calendario
**Target Platform**: Web (Blade + Vite)
**Project Type**: Monolito Laravel
**Performance Goals**: un mes con ≥100 eventos sin degradación (SC-004); carga por rango visible
**Constraints**: sin dependencias nuevas; sin recarga de página; reutilizar el modal de la 107
**Scale/Scope**: 1 pantalla, 1 endpoint nuevo, 0 entidades nuevas

## Constitution Check

| Principio | Estado | Justificación |
|---|---|---|
| **I. Documentación de dominio como fuente de verdad** | ✅ Cumple | `docs/documentacion_principal_crm.md §3.6ter` ya describe el Calendario como parte del alcance. Al no haber entidades nuevas, `modelo_datos.md` no requiere cambios — se deja constancia de que la vista no altera el esquema. |
| **II. Desarrollo spec-driven** | ✅ Cumple | Spec previa al código; cadena completa ejecutada. |
| **III. Corrección fiscal innegociable (ARCA)** | ✅ No aplica / Cumple | Vista de lectura/gestión sobre planificaciones, que no son documentos fiscales. SC-006 exige la misma garantía de no-efectos que la 107. |
| **IV. Testing donde hay dinero o impacto fiscal** | ✅ Cumple | Sin cálculo de importes ni fiscalidad. Se testea el endpoint de eventos (rango, agrupación única, filtros) por ser donde puede haber errores silenciosos de datos. |
| **V. Convenciones Laravel + dominio en español** | ✅ Cumple | Ruta/vista/controlador en español; calendario en locale `es`. Single-tenant. |

**Gate**: PASA.

### Cumplimiento de las especificaciones de diseño obligatorias (CLAUDE.md)

| Regla | Aplicación |
|---|---|
| 1. DataTables server-side | **No aplica**: la pantalla no tiene tabla, tiene una grilla de calendario. La regla aplica a *listados tabulares*, y forzar una tabla acá sería absurdo. Los listados del módulo viven en la spec 107 y sí cumplen. |
| 2. Modales + AJAX, sin recarga | Alta/edición/borrado por el modal **reutilizado de la 107**. Nunca se recarga la página (FR-021). |
| 3. Toastr | Éxito/error de cada operación, incluido el fallo de arrastre (FR-022). |
| 4. Modal PDF compartido | **No aplica**: esta spec no genera documentos imprimibles. |
| 5. Select2 | Selectores de filtro (tipo, estado, técnico, transportista) y los del modal reutilizado (FR-023). |
| 6. `data-fecha-ar` / `AppFecha` | En el modal reutilizado. **Además**: las fechas que viajan hacia y desde FullCalendar son ISO; al precargar la fecha de un día clickeado se usa `AppFecha.set()`, nunca asignación cruda (FR-024). |

**Nota sobre la regla 1**: es la única regla del listado que no se aplica, y es por inaplicabilidad
del tipo de pantalla, no por conveniencia. Queda registrada acá para que no se lea como un
incumplimiento silencioso.

## Project Structure

### Documentation (this feature)

```
specs/108-calendario-planificaciones/
├── spec.md
├── plan.md              # Este archivo
├── research.md          # FullCalendar 5.5.1 verificado, decisiones de UX y carrera de datos
├── quickstart.md
├── contracts/
│   └── calendario-api.md
├── checklists/
│   └── requirements.md
└── tasks.md             # (lo genera /speckit-tasks)
```

### Source Code (repository root)

```
app/Http/Controllers/
└── CalendarioController.php        # NUEVO — index() + eventos()
resources/
├── views/calendario/
│   └── index.blade.php             # NUEVO — grilla + panel de filtros + @include del modal de la 107
├── js/
│   └── calendario.js               # NUEVO — init FullCalendar, filtros, drag&drop
└── views/elements/sidebar.blade.php # MOD — entrada Calendario
routes/web.php                      # MOD — rutas calendario
config/dz.php                       # MOD — pagelevel de la vista (fullcalendar + select2 + toastr)
vite.config.js                      # MOD — entrada calendario.js
tests/Feature/Calendario/
└── CalendarioEventosTest.php       # NUEVO
```

**Cambios esperados en artefactos de la spec 107** (dependencia hacia atrás):

- `resources/js/planificaciones.js` debe exponer su modal de forma reutilizable
  (`window.AppPlanificaciones.abrirModal(...)`) en vez de acoplarlo al DOM del detalle de Venta.
  Ver `research.md` Decisión 2. **Si la 107 ya se implementó acoplada, acá hay un refactor.**

**Structure Decision**: monolito Laravel existente. Un controlador de vista + un endpoint de datos,
patrón mínimo porque la lógica de negocio ya vive en la 107.

## Complexity Tracking

Sin desviaciones de la constitución.

Dos puntos merecen registro:

1. **La regla obligatoria #1 (DataTables) no se aplica** — por inaplicabilidad del tipo de pantalla
   (una grilla de calendario no es un listado tabular), no por conveniencia. Documentado arriba.
2. **Acoplamiento con la spec 107**: esta spec exige que el modal de la 107 sea reutilizable. Es una
   restricción de diseño que atraviesa dos specs; está declarada en ambos lados para que no se
   descubra tarde.
