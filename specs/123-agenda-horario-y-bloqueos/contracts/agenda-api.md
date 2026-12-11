# Contrato — Agenda (spec 123)

## Regla de disponibilidad en planificaciones
`POST planificaciones`, `PUT planificaciones/{id}` (formulario y arrastre) y el bloque
`planificacion[...]` de `POST ventas` devuelven **422** si el lugar no está disponible:
```json
{ "message": "No se guardó la planificación, revise el formulario.",
  "errors": { "fecha": ["El 25/12/2026 está bloqueado: Navidad"] } }
```
Problemas de horario van en `hora` ("Martes 23/12: fuera del horario de trabajo (de 08:00 a 13:30)");
día no laborable o bloqueo, en `fecha`. En `PUT`, si fechas y horario no cambian, no se evalúa.

## Horario de trabajo — `admin`
- `GET configuracion/agenda` → `{ franjas: { "1": [{"desde":"08:00","hasta":"13:30"}], …, "7": [] } }`
- `PUT configuracion/agenda` cuerpo `franjas[1][0][desde]=08:00&franjas[1][0][hasta]=13:30…`
  → 200 `{ok, mensaje, fuera_de_horario: N}`; 422 con `franjas.1.0.hasta` si fin ≤ inicio o se pisan.

## Bloqueos — permisos de planificaciones
| Método | URL | Permiso | Notas |
|---|---|---|---|
| GET | `calendario/bloqueos?start&end` | ver | eventos de fondo para FullCalendar: `{id, title: motivo, start, end, allDay, display:'background', color, extendedProps:{tipo:'bloqueo', origen, motivo, hora_desde, hora_hasta}}` |
| GET | `calendario/bloqueos/{id}` | ver | datos para el formulario |
| POST | `calendario/bloqueos` | crear | `fecha_desde`, `fecha_hasta?`, `todo_el_dia` (1/0), `hora_desde?`, `hora_hasta?`, `motivo` → 201 `{ok, mensaje, bloqueo, afectadas:[{id, fecha_ar, tipo_label, cliente}]}` |
| PUT | `calendario/bloqueos/{id}` | crear | idem → 200 |
| DELETE | `calendario/bloqueos/{id}` | eliminar | 200 |
| GET | `calendario/feriados?anio=2027` | crear | `{feriados:[{fecha, nombre, tipo, ya_bloqueado}]}`; 502 si la fuente falla |
| POST | `calendario/bloqueos/feriados` | crear | `feriados[][fecha]`, `feriados[][nombre]` → `{ok, creados, salteados}` |
