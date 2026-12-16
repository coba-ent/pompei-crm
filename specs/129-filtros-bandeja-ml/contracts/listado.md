# GET /mensajeria/datatable

Parámetros nuevos, todos opcionales y combinables. Un valor desconocido se ignora.

| Parámetro | Valores |
|---|---|
| `estado` | `pendiente`, `respondida` (incluye cerradas) |
| `tipo` | `pregunta`, `post_venta` |
| `gestion` | `1` (cualquiera abierta), `factura`, `cambio`, `entrega`, `embalaje` |

`search[value]` suma los datos de FR-005. La respuesta agrega `pendientes`: cuántas hay con el tipo y la gestión
elegidos, sin contar estado ni búsqueda. `recordsTotal` es el total sin filtrar.
