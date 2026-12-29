# Data model: spec 135

Migración `2026_12_29_000001_respuesta_automatica_postventa_ml` (dateTime, no timestamp: ON UPDATE implícito de
MariaDB).

## `ml_bot_configuracion` (columnas nuevas)
| Columna | Tipo | Notas |
|---|---|---|
| `postventa_automatica` | boolean, default false | interruptor general de post-venta |
| `postventa_automatica_por` | FK users, null, nullOnDelete | quién lo cambió |
| `postventa_automatica_en` | dateTime, null | cuándo; también corte de FR-004 |
| `postventa_casos` | json, null | `{codigo: {en: "Y-m-d H:i:s" UTC, por: user_id}}`; presencia = caso prendido |

`ultimo_informe` (json existente) suma la clave `postventa`: `{codigo: {medidas, buenas, proporcion, cumple}}`.

## `ml_sugerencias`
Sin columnas nuevas: reutiliza `automatica` (`programada`/`enviada`/`no_hizo_falta`/`tope`/`fallida`),
`automatica_en` y `automatica_detalle` de la spec 133. Se distingue el área por `caso` (`pregunta` o un caso de
post-venta).

## Transiciones
`null → programada` (al nacer, si sale sola) → `enviada` | `no_hizo_falta` | `tope` | `fallida` (una sola vez, con
update condicionado a `programada`).
