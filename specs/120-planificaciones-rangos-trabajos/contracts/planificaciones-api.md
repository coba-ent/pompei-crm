# Contrato — Planificaciones (cambios de la spec 120 sobre `specs/107-planificaciones-ventas/contracts/planificaciones-api.md`)

Sólo se listan los cambios. Todo lo no mencionado sigue igual.

## Campos nuevos de entrada — `POST planificaciones`, `PUT planificaciones/{id}` y bloque `planificacion[...]` de `POST ventas`

| Campo | Regla | Notas |
|---|---|---|
| `fecha` | `required|date` (sin cambios) | Ahora significa **fecha desde** |
| `fecha_hasta` | `nullable|date|after_or_equal:fecha` + máx. 31 días después de `fecha` | Vacía ⇒ se guarda igual a `fecha` |
| `todo_el_dia` | `nullable|boolean` | `1` descarta `hora`/`hora_hasta`; `0` hace obligatoria `hora`; ausente ⇒ `hora` opcional (compatibilidad) |
| `hora` | `nullable|date_format:H:i` + `required_if_declined:todo_el_dia` + `exclude_if:todo_el_dia,1` | Ahora significa **hora desde** |
| `hora_hasta` | `nullable|date_format:H:i|after:hora` + `exclude_if:todo_el_dia,1` | Requiere `hora` |
| `trabajo_ids` | `nullable|array` | Ignorado (y limpiado) si `tipo = envio` |
| `trabajo_ids.*` | `integer|exists:trabajos,id` | |

En `POST ventas` todos llevan el prefijo `planificacion.` y nombres legibles en `attributes()`.

Errores 422 (mensajes en español, en el campo):
- `fecha_hasta`: "La fecha hasta no puede ser anterior a la fecha desde." / "El rango no puede superar los 31 días."
- `hora`: "Ingresá la hora desde o marcá Todo el día."
- `hora_hasta`: "La hora hasta tiene que ser posterior a la hora desde."

## Respuestas

`GET planificaciones/{id}` (formulario) suma:
```json
{ "fecha": "2026-12-14", "fecha_hasta": "2026-12-15", "hora": "09:00", "hora_hasta": "17:00",
  "todo_el_dia": false, "trabajos": [{ "id": 1, "nombre": "Colocación de vanitory" }] }
```

`GET planificaciones/{id}/detalle` (Ver) suma `fecha_hasta_ar`, `fecha_ar` pasa a ser el texto del
rango ("14/12/2026 al 15/12/2026" o "14/12/2026"), `horario_ar` ("09:00 a 17:00" / "desde las 09:00" /
"Todo el día"), `hora_hasta`, `todo_el_dia`, `trabajos: [{id, nombre}]`.

`GET planificaciones/data` (tabla): `fecha_ar` = texto del rango, `horario_ar`, `trabajos: [nombre…]`.
Filtros `desde`/`hasta` pasan a **solapamiento** (`fecha <= hasta AND fecha_hasta >= desde`).
Orden por la columna Fecha sigue siendo por `fecha` (desde).

## Calendario — `GET calendario/eventos`

Filtro por solapamiento con el rango visible (`fecha < end AND fecha_hasta >= start`).
Cada evento:

| Caso | `start` | `end` | `allDay` | Título |
|---|---|---|---|---|
| 1 día, todo el día | `fecha` | — | true | `Tipo — Quién · Trabajos` |
| 1 día, con hora | `fechaThora` | `fechaThora_hasta` (si hay) | false | igual |
| varios días | `fecha` | `fecha_hasta + 1 día` | true | `HH:MM–HH:MM · Tipo — Quién · Trabajos` (si tiene horario) |

`extendedProps` suma `fecha_hasta`, `hora`, `hora_hasta`, `todo_el_dia`, `trabajos: [nombre…]`.
