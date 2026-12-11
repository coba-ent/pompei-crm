# Implementation Plan: Agenda — horario de trabajo y bloqueos (feriados)

**Branch**: `123-agenda-horario-y-bloqueos` | **Date**: 2026-12-10 | **Spec**: [spec.md](spec.md)

## Summary

Dos tablas nuevas (`agenda_franjas` con el horario semanal en franjas, sembrado lun–sáb 08:00–13:30;
`agenda_bloqueos` con días/franjas bloqueadas) y un servicio `DisponibilidadAgenda` que la regla de
alta/edición de planificaciones (`ReglasPlanificacion`) usa para rechazar lo que cae fuera del horario o
sobre un bloqueo (bloqueo duro), sin revalidar lo que no se movió. El Calendario sombrea el horario no
laborable (`businessHours`), pinta los bloqueos en rojo (eventos de fondo), permite crear/editar/borrar
bloqueos y cargar los feriados nacionales desde la API pública ArgentinaDatos (proxy del servidor).
Configuración suma la pestaña "Agenda" para editar las franjas.

## Technical Context

**Language/Version**: PHP 8.2 (Laravel 12), JavaScript (jQuery, Vite)
**Primary Dependencies**: FullCalendar 5.5.1 del template (businessHours, background events), Laravel HTTP client (`Http::fake` en tests), Select2/AppFecha existentes
**Storage**: MySQL; SQLite en tests
**Testing**: PHPUnit Feature; recorrido en Chrome DevTools
**Target Platform**: VPS Linux
**Project Type**: web app Laravel + Blade
**Performance Goals**: la validación consulta franjas (≤ 14 filas) y bloqueos del rango (índice por fechas)
**Constraints**: CLAUDE.md reglas 2, 3, 6 (modales AJAX, toasts, fechas `data-fecha-ar`, horas en texto 24 h); migración aditiva; dependencia externa con falla controlada
**Scale/Scope**: decenas de bloqueos por año

## Constitution Check

| Principio | Evaluación |
|---|---|
| I. Docs como fuente de verdad | ✅ `documentacion_principal_crm.md` §3.6ter y `modelo_datos.md` (dos tablas nuevas) antes de `tasks`. |
| II. Spec-driven | ✅ Cadena completa. |
| III. Corrección fiscal | ✅ No aplica (FR-016). |
| IV. Testing donde hay impacto | ✅ Regla de disponibilidad (todos los casos), no revalidar sin movimiento, bloque de Nueva Venta, feriados con `Http::fake` (éxito/falla/duplicados), horario por defecto. |
| V. Convenciones + español | ✅ `AgendaFranja`, `AgendaBloqueo`, `DisponibilidadAgenda`. |
| Reglas de UI | ✅ Modales + AJAX + toasts; fechas con `data-fecha-ar`; horas en texto HH:MM con `normalizarHora`. |

Sin violaciones.

## Project Structure

```text
database/migrations/2026_12_10_300001_create_agenda_tables.php
app/Models/AgendaFranja.php, app/Models/AgendaBloqueo.php
app/Services/Planificaciones/DisponibilidadAgenda.php
app/Http/Requests/Planificacion/ReglasPlanificacion.php       # closure de disponibilidad
app/Http/Requests/Planificacion/UpdatePlanificacionRequest.php  # pasa la planificación actual (FR-013)
app/Http/Controllers/AgendaBloqueoController.php               # CRUD + eventos + feriados
app/Http/Controllers/Configuracion/AgendaConfiguracionController.php
app/Http/Controllers/CalendarioController.php                 # businessHours a la vista
routes/web.php
resources/views/calendario/index.blade.php                    # botones + modales de bloqueo y feriados
resources/views/configuracion/index.blade.php + configuracion/agenda/_tab.blade.php
resources/js/calendario.js                                    # businessHours, fuente de bloqueos, modales
resources/js/configuracion-agenda.js (+ vite.config.js)
tests/Feature/Agenda/{DisponibilidadAgendaTest,AgendaBloqueoTest,FeriadosNacionalesTest,HorarioAgendaConfigTest}.php
docs/documentacion_principal_crm.md, docs/modelo_datos.md
```

## Complexity Tracking

Sin violaciones. Dependencia externa (API de feriados) aislada en un endpoint proxy con falla controlada.
