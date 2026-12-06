# Contrato: API de Planificaciones (spec 107)

Todos los endpoints responden **JSON** y viven bajo el middleware de autenticación del proyecto.
Ninguna operación recarga la página (regla obligatoria #2 de CLAUDE.md).

## `GET planificaciones/data` — listado DataTables (server-side)

Alimenta tanto la sección embebida en el detalle de Venta como (en el futuro) el Calendario.

**Query params**:

| Param | Tipo | Notas |
|---|---|---|
| `venta_id` | int | Opcional. Filtra los eventos asociados a esa venta (vía pivote) |
| `tipo` | string[] | Opcional. `instalacion` / `envio` / `otro` |
| `estado` | string[] | Opcional. `pendiente` / `realizada` / `cancelada` |
| `tecnico_id` | int[] | Opcional |
| `desde` / `hasta` | date ISO | Opcional. Rango sobre `fecha` |
| *(params estándar de DataTables)* | | `draw`, `start`, `length`, `order`, `search` |

**Respuesta**: formato estándar de Yajra DataTables.

```json
{
  "draw": 1,
  "recordsTotal": 12,
  "recordsFiltered": 3,
  "data": [
    {
      "id": 7,
      "tipo": "envio",
      "tipo_label": "Envío",
      "fecha": "2026-09-24",
      "fecha_ar": "24/09/2026",
      "hora": "09:30",
      "estado": "pendiente",
      "estado_label": "Pendiente",
      "direccion": "Av. Siempreviva 742",
      "notas": "Tocar timbre 2B",
      "tecnico": null,
      "transportista": { "id": 3, "nombre": "Transportes Díaz" },
      "responsable": { "id": 2, "name": "Federico" },
      "ventas_count": 5,
      "ventas": [ { "id": 25191, "cliente": "Pompei SA" } ]
    }
  ]
}
```

**Notas**:

- `fecha` va en **ISO** (contrato de backend); `fecha_ar` es el texto ya formateado para la tabla.
- `ventas_count` permite mostrar "5 ventas" sin traer las 5 en el listado.

## `POST planificaciones` — alta

**Body**:

| Campo | Tipo | Req. | Validación |
|---|---|---|---|
| `tipo` | string | sí | `in:instalacion,envio,otro` |
| `fecha` | date ISO | sí | `date` |
| `hora` | string | no | `date_format:H:i` |
| `estado` | string | no | `in:pendiente,realizada,cancelada`. Default `pendiente` |
| `direccion` | string | no | `max:255` |
| `notas` | string | no | |
| `tecnico_id` | int | no | `exists:tecnicos,id`. **Prohibido si `tipo=envio`** |
| `transportista_id` | int | no | `exists:transportistas,id`. **Prohibido si `tipo=instalacion`** |
| `transportista_nombre` | string | no | Alta al vuelo (FR-023). Excluyente con `transportista_id` |
| `responsable_id` | int | no | `exists:users,id` |
| `venta_ids` | int[] | no | `exists:ventas,id`. Cero, una o varias (FR-006) |

**Respuesta 201**:

```json
{ "ok": true, "mensaje": "Planificación creada.", "planificacion": { "id": 7, "...": "..." } }
```

**Respuesta 422** (validación — se muestra en el modal, sin recargar):

```json
{ "message": "...", "errors": { "fecha": ["El campo fecha es obligatorio."] } }
```

## `GET planificaciones/{planificacion}` — datos para el modal de edición

Devuelve el evento con sus relaciones y sus ventas asociadas (para poblar el Select2 múltiple).

```json
{
  "id": 7, "tipo": "envio", "fecha": "2026-09-24", "hora": "09:30",
  "estado": "pendiente", "direccion": "...", "notas": "...",
  "tecnico_id": null, "transportista_id": 3, "responsable_id": 2,
  "ventas": [ { "id": 25191, "texto": "#25191 — Pompei SA" } ]
}
```

## `PUT planificaciones/{planificacion}` — edición

Mismo body que el alta. `venta_ids` **reemplaza** el conjunto asociado (`sync()`), lo que permite
agregar y quitar ventas sin recrear el evento (FR-007a).

## `PATCH planificaciones/{planificacion}/estado` — cambio rápido de estado

Atajo para marcar Realizada/Cancelada desde la fila sin abrir el modal completo.

**Body**: `{ "estado": "realizada" }` → `in:pendiente,realizada,cancelada`

## `DELETE planificaciones/{planificacion}` — eliminación

Borrado **físico** (no soft delete), previa confirmación en el frontend. Elimina los vínculos del
pivote; **no afecta las ventas**.

```json
{ "ok": true, "mensaje": "Planificación eliminada." }
```

## `GET planificaciones/opciones-ventas` — catálogo para el Select2 de ventas

Catálogo grande → carga por `ajax` (regla obligatoria #5).

**Query**: `q` (texto de búsqueda), `page`.

```json
{ "data": [ { "id": 25191, "nombre": "#25191 — Pompei SA — 24/09/2026" } ] }
```

## Invariantes del contrato

- **Ninguna** de estas operaciones genera movimientos de stock, movimientos de tesorería ni
  comprobantes fiscales (FR-011, verificado por `PlanificacionSinEfectosTest`).
- Las fechas viajan siempre en **ISO** (`YYYY-MM-DD`) en ambos sentidos; la conversión a `dd/mm/aaaa`
  es responsabilidad del frontend vía `AppFecha`.
- Los errores de validación vuelven en formato Laravel estándar (422 + `errors`) para pintarse en el
  modal (FR-029).

## Ampliación 2026-12-05

### `GET planificaciones/{planificacion}` — campos agregados

```json
{
  "tecnico": { "id": 5, "nombre": "Mauricio", "activo": false },
  "transportista": { "id": 2, "nombre": "Transportes del Sur" },
  "ventas": [ { "id": 24739, "texto": "#24739 — Cliente", "cliente_domicilio": "Calle 123" } ]
}
```

`tecnico`/`transportista` son `null` si no hay asignado. Existen porque `tecnicos/opciones` sólo
trae activos (FR-019): el formulario los inyecta como opción histórica sólo para esa edición.

### `GET planificaciones/opciones-ventas` — campo agregado

Cada ítem suma `cliente_domicilio` (string|null) para aplicar FR-007 desde cualquier pantalla.

### `POST ventas` (VentaController::store) — bloque opcional `planificacion` (US6)

Sin el bloque, el contrato es **idéntico** al anterior (FR-037). Con el bloque:

```
planificacion[tipo]=instalacion        # required_with planificacion, in:instalacion,envio,otro
planificacion[fecha]=2027-08-05        # required_with planificacion, ISO (AppFecha.get)
planificacion[hora]=09:30              # nullable, H:i
planificacion[direccion]=...           # nullable, max:255
planificacion[notas]=...               # nullable
planificacion[tecnico_id]=5            # nullable, exists, prohibited_if tipo=envio
planificacion[transportista_id]=2      # nullable, exists, prohibited_if tipo=instalacion
planificacion[responsable_id]=1        # nullable, exists:users
```

- No admite `venta_ids` ni `estado`: la venta es la que se crea y el estado arranca `pendiente`.
- **422** con claves `planificacion.<campo>` si algo no valida — **no se guarda la venta**.
- **422** con clave `planificacion` si el usuario no tiene `planificaciones.crear` (FR-039).
- **201**: igual que hoy (`venta`, `redirect`); la planificación queda asociada a `venta.id`, creada
  dentro de la misma transacción (FR-036). Reintento con el mismo `submit_token` ⇒ devuelve la venta
  existente sin crear nada (FR-038).

### `GET clientes/opciones` — campo agregado

Cada cliente suma `domicilio` (string|null) para la precarga de FR-035. Aditivo, no rompe consumidores.
