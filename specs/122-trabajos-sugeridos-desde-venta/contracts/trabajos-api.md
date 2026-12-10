# Contrato — cambios de la spec 122 sobre `specs/120-planificaciones-rangos-trabajos/contracts/trabajos-api.md`

## `GET planificaciones/trabajos/opciones` (permiso `planificaciones.ver`)
Cada ítem suma `producto: {id, nombre} | null` y `tecnico: {id, nombre} | null`.

## `PATCH planificaciones/trabajos/{trabajo}` (permiso `planificaciones.crear`)
Acepta además (todos opcionales; si no vienen, no se tocan):

| Campo | Regla |
|---|---|
| `nombre` | igual que antes, pero pasa a `sometimes` (se puede mandar sólo producto/técnico) |
| `producto_id` | `nullable|integer|exists:productos,id` + único entre trabajos (422: "Ese producto ya está vinculado a «X»") |
| `tecnico_id` | `nullable|integer|exists:tecnicos,id` (técnico activo) |

Respuesta: `{ok, mensaje, trabajo: {id, nombre, producto, tecnico}}`.

## `GET planificaciones/trabajos/sugeridos` (permiso `planificaciones.ver`) — nuevo
Query: `venta_ids[]` y/o `producto_ids[]` (enteros).

```json
{ "trabajos": [{"id": 5, "nombre": "Colocación vanitory simple"}], "tecnico": {"id": 1, "nombre": "Mauricio"} }
```
- `trabajos`: trabajos cuyo `producto_id` está entre los productos de esas ventas (y/o los ids
  pasados), sin repetir, orden alfabético.
- `tecnico`: el técnico común si todos los trabajos sugeridos que tienen técnico coinciden en uno
  activo; si no, `null`.
- Sin parámetros o sin coincidencias: `{ "trabajos": [], "tecnico": null }`.
