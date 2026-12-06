# Contrato: API de Técnicos (spec 107)

ABM propio (a diferencia de Transportista, que sólo tiene alta al vuelo). Todos los endpoints
responden JSON salvo `index`, que devuelve la vista. Protegidos por los permisos `tecnicos.*`.

## `GET tecnicos` — pantalla de administración

Devuelve la vista `tecnicos.index` con la tabla DataTables (server-side) y el modal de alta/edición.

## `GET tecnicos/data` — listado DataTables (server-side)

**Query params**: estándar de DataTables + `activo` (opcional, `1`/`0`).

```json
{
  "draw": 1,
  "recordsTotal": 8,
  "recordsFiltered": 8,
  "data": [
    {
      "id": 3,
      "nombre": "Juan Pérez",
      "telefono": "11-5555-1234",
      "especialidad": "Gasista matriculado",
      "activo": true,
      "planificaciones_count": 12
    }
  ]
}
```

`planificaciones_count` permite que el frontend deshabilite el botón de eliminar cuando hay
asociaciones (FR-020), sin esperar al error del servidor.

## `POST tecnicos` — alta

| Campo | Tipo | Req. | Validación |
|---|---|---|---|
| `nombre` | string | sí | `max:150` |
| `telefono` | string | no | `max:50` |
| `especialidad` | string | no | `max:100` |
| `activo` | boolean | no | Default `true` |

**201**: `{ "ok": true, "mensaje": "Técnico creado.", "tecnico": { "...": "..." } }`

## `PATCH tecnicos/{tecnico}` — edición

Mismo body que el alta.

## `PATCH tecnicos/{tecnico}/estado` — activar / desactivar

**Body**: `{ "activo": false }`

Un técnico inactivo **deja de ofrecerse** en planificaciones nuevas, pero las que ya lo referencian
lo siguen mostrando (FR-019).

## `DELETE tecnicos/{tecnico}` — eliminación

**409 si tiene planificaciones asociadas** (FR-020):

```json
{
  "ok": false,
  "mensaje": "No se puede eliminar: el técnico tiene 12 planificaciones asociadas. Podés marcarlo como inactivo."
}
```

El mensaje sugiere la alternativa correcta (desactivar), en vez de dejar al usuario sin salida.

## `GET tecnicos/opciones` — catálogo para el Select2 de Planificaciones

Devuelve **sólo activos** (FR-019).

```json
{ "data": [ { "id": 3, "nombre": "Juan Pérez" } ] }
```
