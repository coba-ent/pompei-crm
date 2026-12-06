# Contrato: API del Calendario (spec 108)

Esta spec agrega **un solo endpoint de datos**. Las operaciones de alta/edición/borrado reutilizan
los endpoints de la spec 107
([planificaciones-api.md](../../107-planificaciones-ventas/contracts/planificaciones-api.md)).

## `GET calendario` — pantalla

Devuelve la vista `calendario.index` con la grilla, el panel de filtros y el modal reutilizado de la
spec 107. Requiere el permiso `planificaciones.ver` (FR-020).

## `GET calendario/eventos` — eventos del rango visible

Alimenta a FullCalendar. Devuelve **una entrada por planificación** (nunca una por par
planificación-venta, FR-006).

**Query params**:

| Param | Tipo | Req. | Notas |
|---|---|---|---|
| `start` | date ISO | sí | Inicio del rango visible (lo entrega FullCalendar) |
| `end` | date ISO | sí | Fin del rango visible |
| `tipo` | string[] | no | `instalacion` / `envio` / `otro` |
| `estado` | string[] | no | `pendiente` / `realizada` / `cancelada` |
| `tecnico_id` | int[] | no | |
| `transportista_id` | int[] | no | |

**Respuesta 200** — array plano en el formato que FullCalendar espera:

```json
[
  {
    "id": 7,
    "title": "Envío — Transportes Díaz (5 ventas)",
    "start": "2026-09-24T09:30:00",
    "allDay": false,
    "className": "evt-envio evt-pendiente",
    "extendedProps": {
      "tipo": "envio",
      "tipo_label": "Envío",
      "estado": "pendiente",
      "estado_label": "Pendiente",
      "direccion": "Zona sur — recorrido Lanús/Avellaneda",
      "tecnico": null,
      "transportista": "Transportes Díaz",
      "responsable": "Federico",
      "ventas_count": 5,
      "notas": "Salida 8:00 del depósito"
    }
  },
  {
    "id": 8,
    "title": "Instalación — Juan Pérez",
    "start": "2026-09-25",
    "allDay": true,
    "className": "evt-instalacion evt-pendiente",
    "extendedProps": { "tipo": "instalacion", "ventas_count": 1, "...": "..." }
  }
]
```

**Reglas del payload**:

- **`allDay`** es `true` cuando la planificación **no tiene hora** (FR-005). En ese caso `start` es
  sólo la fecha (`YYYY-MM-DD`); con hora, es `YYYY-MM-DDTHH:MM:SS`.
- **`title`** incluye el tipo en texto, para no depender del color como único portador de información
  (ver `research.md` Decisión 6). Cuando el evento agrupa varias ventas, lo indica.
- **`className`** lleva una clase por **tipo** (color) y una por **estado** (apariencia), según
  FR-004.
- **Una entrada por planificación**, aunque agrupe N ventas (FR-006, SC-005).

**Carrera de respuestas (FR-008)**: el frontend debe **descartar** toda respuesta cuyo
`start`/`end` no coincida con el rango actualmente visible. Sin esto, navegar rápido entre meses
puede dejar la grilla mostrando eventos de otro período.

## Operaciones reutilizadas de la spec 107

| Acción en el calendario | Endpoint de la spec 107 |
|---|---|
| Abrir un evento | `GET planificaciones/{id}` |
| Crear desde un día vacío | `POST planificaciones` (con la fecha precargada) |
| Editar desde el modal | `PUT planificaciones/{id}` |
| Marcar Realizada / Cancelada | `PATCH planificaciones/{id}/estado` |
| Eliminar | `DELETE planificaciones/{id}` |
| **Reprogramar arrastrando** | `PUT planificaciones/{id}` con `fecha` (y `hora` si se soltó en una franja horaria) |

**Nota sobre el arrastre**: usa el endpoint de edición existente. No se agrega un endpoint nuevo.
`PUT planificaciones/{id}` exige el objeto **completo** (`tipo` es obligatorio y `venta_ids`
ausente vacía las ventas asociadas — verificado en implementación), así que el frontend primero
trae el dato completo (`GET planificaciones/{id}`) y lo reenvía igual, cambiando sólo fecha/hora.
Si la respuesta es un error, el frontend revierte la posición visual del evento (FR-015).

## Invariantes

- El calendario opera sobre **el mismo dato** que el detalle de la Venta; no hay copia ni espejo
  (FR-013).
- Ninguna operación desde el calendario genera movimientos de stock, tesorería ni comprobantes
  fiscales (SC-006) — se hereda de la spec 107, donde está el test que lo garantiza.
- Las fechas viajan en **ISO** en ambos sentidos.
