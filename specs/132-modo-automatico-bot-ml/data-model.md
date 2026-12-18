# Data Model — Spec 132

Migración `2026_12_19_000001_modo_automatico_bot_ml.php` (reversible).

## `ml_bot_configuracion` (registro único)

| Columna | Tipo | Notas |
|---|---|---|
| `activo` | boolean (ya existe) | bot encendido. Apagado = false. |
| `automatico` | boolean, default false | **nueva**. Modo Automático = `activo && automatico`. Al guardar Apagado se pone en false. |
| `ultimo_informe` | json, null | **nueva**. `{desde, hasta, casos: {codigo: {medidas, buenas, proporcion, cumple}}}` de los casos que salen solos. |
| `ultimo_informe_en` | dateTime, null | **nueva**. Cuándo se guardó. `dateTime` (no `timestamp`: MariaDB le pone ON UPDATE). |
| `fuera_horario_activa` | — | **se borra** (spec 131). `down()` la vuelve a crear en false. |

Modo derivado (`modo()`): `apagado` | `sugerencias` | `automatico`. `actualizada_por`/`actualizada_en` (ya existen)
registran el último cambio de modo.

## `ml_sugerencias`

| Columna | Tipo | Notas |
|---|---|---|
| `automatica` | string(20), null | **nueva**. `programada` → `enviada` / `no_hizo_falta` / `tope` / `fallida`. Null = no correspondía. |
| `automatica_en` | dateTime, null | **nueva**. Cuándo se resolvió. |
| `automatica_detalle` | string(255), null | **nueva**. Motivo (sin textos del comprador). |

Índice `(automatica, automatica_en)` para el tope y el informe.

Transiciones: `null → programada` (al nacer con el modo Automático y `saleSola`); `programada → enviada |
no_hizo_falta | tope | fallida` (en `resolver`, una sola vez: `update ... where automatica = 'programada'`).

## `ml_mensajes`

Sin cambios: `automatica` (spec 131) ya marca lo que mandó el bot.

## `ml_respuestas_enviadas`

Sin cambios: `usuario_id` null = la mandó el bot (spec 131); `ml_sugerencia_id` apunta a la sugerencia enviada.

## Configuración (`config/bot_mensajeria.php`)

`'automatico' => ['tope_por_dia' => 100]`.
