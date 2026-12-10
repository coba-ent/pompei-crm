# Data Model — Spec 120

## `planificaciones` (existente, se amplía)

| Columna | Tipo | Cambio | Notas |
|---|---|---|---|
| fecha | DATE NOT NULL | **significado**: fecha desde | Sin renombrar (research D1) |
| fecha_hasta | DATE NOT NULL | **nueva** | Backfill `= fecha`. Siempre `>= fecha` y `<= fecha + 31 días` (validado en el request) |
| hora | TIME NULL | **significado**: hora desde | `NULL` ⇒ "Todo el día" (research D2) |
| hora_hasta | TIME NULL | **nueva** | Sólo con `hora` cargada; `> hora`. Jornada diaria (FR-018) |
| … | | sin cambios | tipo, estado, direccion, notas, tecnico_id, transportista_id, responsable_id, creado_por_id |

Índice nuevo: `(fecha, fecha_hasta)` para el filtro por solapamiento.

Derivados (no persistidos, expuestos por API): `todo_el_dia = hora IS NULL`;
`textoFecha()`, `textoHorario()` (research D9).

## `trabajos` (nueva)

| Columna | Tipo | Notas |
|---|---|---|
| id | BIGINT PK | |
| nombre | VARCHAR(255) NOT NULL UNIQUE | Unicidad sin distinguir mayúsculas validada en la app (research D3) |
| timestamps | | |

Datos iniciales (en la migración): "Colocación de vanitory", "Cambio de filtro".
Sin baja lógica: se elimina sólo si no está en uso.

## `planificacion_trabajo` (nueva, pivote)

| Columna | Tipo | Notas |
|---|---|---|
| id | BIGINT PK | |
| planificacion_id | FK → planificaciones | `cascadeOnDelete` (borrar la planificación borra sus filas) |
| trabajo_id | FK → trabajos | `restrictOnDelete` (FR-005) |
| timestamps | | |

Único `(planificacion_id, trabajo_id)`.

## Reglas

- Sólo planificaciones de tipo `instalacion` u `otro` tienen filas en la pivote; guardar como `envio`
  las borra (research D4).
- Ninguna operación sobre `trabajos` ni sobre la pivote genera stock, tesorería ni comprobantes
  fiscales (FR-022).

## Modelos

- `Planificacion`: `$fillable` suma `fecha_hasta`, `hora_hasta`; cast `fecha_hasta => date`;
  relación `trabajos(): BelongsToMany` (`withTimestamps`); `scopeQueSolapa($desde, $hasta)`;
  `textoFecha()`, `textoHorario()`, `esTodoElDia()`.
- `Trabajo` (nuevo): `$fillable = ['nombre']`; `planificaciones(): BelongsToMany`.
