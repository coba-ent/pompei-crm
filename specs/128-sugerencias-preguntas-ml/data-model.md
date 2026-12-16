# Data Model

## `ml_sugerencias` — columna nueva

| Columna | Tipo | Uso |
|---|---|---|
| `fuentes` | json, null | `[{tipo, titulo, dato, url}]`, sólo citas comprobadas. `tipo`: `publicacion`, `producto`, `parecido`, `sin_publicar`, `anterior`. `url`: link a la otra publicación, sólo para el vendedor |

Sin índices nuevos. `down()` la quita.

## Valores para una pregunta

| Resultado | `estado` | `modo` | `caso` | `texto_sugerido` | `fuentes` |
|---|---|---|---|---|---|
| Respuesta encontrada | `lista` | `sugerencia` | `pregunta` | texto | 1 o más |
| Dato útil | `persona` | `persona` | `pregunta` | null | 1 o más |
| Sin respuesta | `persona` | `persona` | `pregunta` | null | null |
| Riesgo | `persona` | `persona` | null | null | null |
| Cierre ("gracias") | `sin_accion` | `no_contesta` | null | null | null |
| Falló Mercado Libre o la IA | `error` | null | `pregunta` | null | null |

`motivo` guarda el resultado de la comprobación ("un número no está en las fuentes"), sin texto del comprador.
`generada_en` es la hora de consulta que se muestra. `deriva` siempre es false. No crea `ml_gestiones`.

`caso = pregunta` no está en el catálogo de casos post-venta: la IA que clasifica no lo ve.
