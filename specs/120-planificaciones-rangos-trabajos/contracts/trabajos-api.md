# Contrato — Trabajos (catálogo nuevo, spec 120)

Rutas dentro del grupo `planificaciones` de `routes/web.php`, declaradas antes de `{planificacion}`: URLs `planificaciones/trabajos/...`, nombres `planificaciones.trabajos.*`. En la tabla, `trabajos/...` es relativo a ese prefijo.
Respuestas JSON; errores con el formato estándar de validación (422) o `{ok:false, mensaje}`.

| Método | URL | Permiso | Cuerpo | Respuesta |
|---|---|---|---|---|
| GET | `trabajos/opciones?q=` | `planificaciones.ver` | — | `{ data: [{id, nombre}] }` orden alfabético, sin límite práctico (catálogo chico; `limit 200`) |
| POST | `trabajos` | `planificaciones.crear` | `nombre` (required, string, max 255) | 201 `{ok, mensaje, trabajo:{id,nombre}}`. Si ya existe uno con el mismo nombre (sin distinguir mayúsculas, recortado) devuelve **ese** (200), sin duplicar (FR-006) |
| PATCH | `trabajos/{trabajo}` | `planificaciones.crear` | `nombre` | 200 `{ok, mensaje, trabajo}`; 422 si otro trabajo ya tiene ese nombre (sin distinguir mayúsculas) |
| DELETE | `trabajos/{trabajo}` | `planificaciones.crear` | — | 200 `{ok, mensaje}`; **409** `{ok:false, mensaje:"No se puede eliminar: está usado en N planificaciones. Podés renombrarlo."}` si está en uso (FR-005) |

Ninguna de estas operaciones genera movimientos de stock, tesorería ni comprobantes (FR-022).
