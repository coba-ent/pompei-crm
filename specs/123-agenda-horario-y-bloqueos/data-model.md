# Data Model — Spec 123

## `agenda_franjas` (nueva)
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| dia_semana | tinyint 1–7 | 1 = lunes … 7 = domingo (ISO-8601, `Carbon::dayOfWeekIso`) |
| hora_desde | time | |
| hora_hasta | time | `> hora_desde` |
| timestamps | | |
Índice `(dia_semana)`. Las franjas de un mismo día no se superponen (validado en la app).
Datos iniciales: días 1–6, 08:00–13:30.

## `agenda_bloqueos` (nueva)
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| fecha_desde | date | |
| fecha_hasta | date | `>= fecha_desde`, máx. 366 días |
| hora_desde | time nullable | null = todo el día |
| hora_hasta | time nullable | requerida si hay hora_desde; `> hora_desde` |
| motivo | varchar(255) | obligatorio |
| origen | enum manual, feriado_nacional | default manual |
| creado_por_id | FK users nullable | nullOnDelete |
| timestamps | | |
Índice `(fecha_desde, fecha_hasta)`.

## Modelos
- `AgendaFranja` — `scopeDelDia(int $diaIso)`; `static horarioPorDia(): array<int, list<[desde,hasta]>>`
  (memo por request).
- `AgendaBloqueo` — `scopeQueCubre(string $fecha)`, `scopeQueSolapa($desde, $hasta, $exclusivo)`,
  `esTodoElDia()`, `textoHorario()`.

## Servicio
- `DisponibilidadAgenda::problemas(string $fecha, ?string $fechaHasta, ?string $hora, ?string $horaHasta): list<string>`.
- `DisponibilidadAgenda::planificacionesAfectadas(...)` para los avisos de FR-004/FR-009.
