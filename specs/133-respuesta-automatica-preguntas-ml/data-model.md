# Data Model — Spec 133

Migración `2026_12_19_000001_respuesta_automatica_preguntas_ml` (reversible).

## ml_bot_configuracion (existe)

| Columna | Tipo | Notas |
|---|---|---|
| `preguntas_automaticas` | boolean, default false | Interruptor. Efectivo sólo con `activo = true`. |
| `preguntas_automaticas_por` | foreignId users, null, nullOnDelete | Quién lo cambió por última vez. |
| `preguntas_automaticas_en` | dateTime, null | Cuándo. También es el corte: sólo salen sugerencias creadas después. |
| `ultimo_informe` | json, null | `{desde, hasta, pregunta: {medidas, buenas, proporcion, cumple}}` |
| `ultimo_informe_en` | dateTime, null | Cuándo se guardó. |

`dateTime` y no `timestamp` (MariaDB pone ON UPDATE implícito al primer timestamp).

## ml_sugerencias (existe)

| Columna | Tipo | Notas |
|---|---|---|
| `automatica` | string(20), null | `programada` / `enviada` / `no_hizo_falta` / `tope` / `fallida`. Null = nunca se programó. |
| `automatica_en` | dateTime, null | Cuándo se resolvió (o se programó). |
| `automatica_detalle` | string(255), null | Motivo, sin textos del comprador. |

Índice (`automatica`, `automatica_en`) para el tope del día y el informe.

## Transiciones

`null → programada` (programar) → `enviada | no_hizo_falta | tope | fallida` (resolver, una sola vez).
