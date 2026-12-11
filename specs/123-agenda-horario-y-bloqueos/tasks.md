# Tasks: Agenda — horario de trabajo y bloqueos (feriados)

**Input**: `/specs/123-agenda-horario-y-bloqueos/`
**Tests**: incluidos (regla de negocio central + dependencia externa).

## Phase 1: Setup

- [X] T001 Revisar que `docs/documentacion_principal_crm.md` §3.6ter y `docs/modelo_datos.md` (`agenda_franjas`, `agenda_bloqueos`) reflejen spec/plan

## Phase 2: Foundational

- [X] T002 Migración `database/migrations/2026_12_10_300001_create_agenda_tables.php`: `agenda_franjas` (dia_semana tinyint, hora_desde, hora_hasta, índice dia_semana) sembrada lun–sáb 08:00–13:30; `agenda_bloqueos` (fecha_desde, fecha_hasta, hora_desde/hora_hasta nullable, motivo, origen enum manual|feriado_nacional default manual, creado_por_id nullable FK users nullOnDelete, índice fechas); `down()` dropea ambas
- [X] T003 [P] `app/Models/AgendaFranja.php` (`horarioPorDia()` memoizado por request, devuelve `[1..7 => [[desde,hasta],…]]` en `HH:MM`) y `app/Models/AgendaBloqueo.php` (`scopeQueSolapa`, `scopeQueCubre`, `esTodoElDia()`, `textoHorario()`)
- [X] T004 `app/Services/Planificaciones/DisponibilidadAgenda.php`: `problemas($fecha, $fechaHasta, $hora, $horaHasta)` con el algoritmo de research D3 (día no laborable, fuera de franja, bloqueo día entero, bloqueo de franja superpuesto, "Todo el día" vs bloqueos de franja; horario vacío ⇒ sin regla de horario; máx. 3 mensajes) y `planificacionesAfectadas($desde, $hasta, $horaDesde, $horaHasta)` (pendientes que se superponen); textos de FR-012 con nombre de día en español
- [X] T005 [P] Test `tests/Feature/Agenda/DisponibilidadAgendaTest.php`: todos los casos de US1/US2 y Edge Cases sobre el servicio (dentro/fuera de franja, cruza mediodía con dos franjas, sin hora hasta, domingo, bloqueo entero, bloqueo de franja con superposición y sin ella, "Todo el día" con bloqueo parcial, rango de varios días que toca un bloqueo, horario vacío)

## Phase 3: US1 + US2 — regla en planificaciones (P1) 🎯

- [X] T006 [US1] `ReglasPlanificacion::alta($prefijo, ?Planificacion $actual = null)`: closure sobre `{p}fecha` que normaliza con `CrearPlanificacion::normalizar()`, saltea si `$actual` tiene las mismas fechas y horario (FR-013), y si no, agrega los problemas de `DisponibilidadAgenda` (horario → error en `{p}hora`; día/bloqueo → `{p}fecha`)
- [X] T007 [US1] `UpdatePlanificacionRequest::rules()` pasa `$this->route('planificacion')`; `StorePlanificacionRequest` y `StoreVentaRequest` siguen con `alta()` / `alta('planificacion.')`
- [X] T008 [P] [US1] Test `tests/Feature/Agenda/PlanificacionDisponibilidadTest.php`: POST fuera de horario/domingo/bloqueado ⇒ 422 con el mensaje; dentro ⇒ 201; PUT moviendo a bloqueado ⇒ 422; PUT de notas en una ya bloqueada ⇒ 200; PATCH estado en una bloqueada ⇒ 200; POST ventas con bloque bloqueado ⇒ 422 y sin venta
- [X] T009 [US1] Ajustar tests existentes de Planificaciones/Calendario que agendan domingos o fuera de 08:00–13:30 (fijar el horario en el test o usar fechas/horas dentro), sin cambiar lo que verifican

## Phase 4: US2 — bloqueos en el Calendario (P1)

- [X] T010 [US2] `app/Http/Controllers/AgendaBloqueoController.php`: `eventos` (fondo rojo, ver contrato), `show`, `store`/`update` (validación: fecha_hasta ≥ desde y ≤ 366 días, horas HH:MM con hasta > desde o ambas vacías, motivo requerido; responde `afectadas`), `destroy`
- [X] T011 [US2] Rutas en `routes/web.php` bajo `calendario` (ver/crear/eliminar de planificaciones, rutas fijas `bloqueos/feriados` antes de `bloqueos/{bloqueo}`)
- [X] T012 [P] [US2] Test `tests/Feature/Agenda/AgendaBloqueoTest.php`: CRUD, validaciones, eventos por solapamiento con `end` exclusivo, `afectadas` lista las pendientes del rango, permisos
- [X] T013 [US2] `resources/views/calendario/index.blade.php`: botones "Bloquear días" y "Cargar feriados" (con `planificaciones.crear`), modal de bloqueo (fecha desde/hasta `data-fecha-ar`, "Todo el día", horas en texto, motivo, Eliminar) y modal de feriados; leyenda "Rojo = bloqueado" y "Gris = fuera de horario"
- [X] T014 [US2] `resources/js/calendario.js`: `businessHours` desde la config de la página; segunda fuente de eventos (bloqueos, `display:'background'`); título visible en Mes (`eventContent` si hace falta); `dateClick` sobre un día/franja bloqueado ofrece "Ver bloqueo" (abre el modal en edición; si hay varios, lista para elegir) en vez de alta; alta/edición/borrado del bloqueo por AJAX con toast y aviso de `afectadas`; `refetchEvents` tras guardar
- [X] T015 [US1] `CalendarioController::index` pasa `businessHours` (de `AgendaFranja::horarioPorDia()` a `[{daysOfWeek:[0..6], startTime, endTime}]`, domingo = 0) a la vista

## Phase 5: US3 — feriados nacionales (P2)

- [X] T016 [US3] `AgendaBloqueoController::feriados` (proxy a `https://api.argentinadatos.com/v1/feriados/{anio}`, `Http::timeout(10)`, cache 1 día, marca `ya_bloqueado`, 502 con mensaje si falla) y `cargarFeriados` (crea `origen=feriado_nacional` día entero, saltea fechas con bloqueo de día entero, devuelve `creados/salteados`)
- [X] T017 [P] [US3] Test `tests/Feature/Agenda/FeriadosNacionalesTest.php` con `Http::fake`: lista con tipos, `ya_bloqueado`, carga sin duplicar, falla ⇒ 502
- [X] T018 [US3] Modal de feriados en `calendario.js`: año (por defecto el siguiente si estamos en diciembre, si no el actual), tabla con checkbox (puentes desmarcados, ya bloqueados deshabilitados), "Cargar seleccionados"

## Phase 6: US4 — Configuración → Agenda (P2)

- [X] T019 [US4] `app/Http/Controllers/Configuracion/AgendaConfiguracionController.php` (`mostrar`, `guardar`: valida HH:MM, fin > inicio, sin superposición por día; reemplaza todo en transacción; responde `fuera_de_horario`) + rutas `GET/PUT configuracion/agenda` (admin)
- [X] T020 [P] [US4] Test `tests/Feature/Agenda/HorarioAgendaConfigTest.php`: `mostrar` devuelve el horario sembrado (lun–sáb 08:00–13:30, domingo vacío — FR-002); guardar dos franjas, franjas que se pisan ⇒ 422, día vacío, `fuera_de_horario`, sólo admin
- [X] T021 [US4] Pestaña `data-tab-clave="agenda"` en `resources/views/configuracion/index.blade.php` + `resources/views/configuracion/agenda/_tab.blade.php` + `resources/js/configuracion-agenda.js` (registrar en `vite.config.js`): fila por día, franjas editables en texto HH:MM con normalización, agregar/quitar, Guardar con toast y aviso de `fuera_de_horario`

## Phase 7: Polish

- [X] T022 Ampliar `PlanificacionSinEfectosTest` con crear/borrar bloqueos y guardar horario: cero efectos (FR-016)
- [X] T023 `npm run build`; tests de Planificaciones/Calendario/Agenda; suite completa vs `main` (0 fallas nuevas)
- [X] T024 Recorrido de `quickstart.md` en Chrome DevTools (worktree en un puerto distinto de 8001)
- [X] T025 Pasar §3.6ter a "implementada" con lo que surja; marcar tareas; memoria (sin commit ni deploy hasta que el usuario lo pida)

## Dependencies

Phase 2 → US1/US2 (Phase 3) → Phase 4 → Phase 5 → Phase 6 → Polish. Tests [P] entre sí. T009 después de T006–T007.
MVP: Phase 2 + Phase 3 + Phase 4 (regla + bloqueos + horario sombreado).
