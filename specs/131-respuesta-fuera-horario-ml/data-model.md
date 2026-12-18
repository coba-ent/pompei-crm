# Data Model: respuesta automática fuera de horario

Una migración: `database/migrations/2026_12_18_000001_respuesta_fuera_horario_ml.php`.

## `ml_bot_configuracion` (columnas nuevas)

| Columna | Tipo | Default | Notas |
|---|---|---|---|
| `fuera_horario_activa` | boolean | false | Interruptor de la función. Apagada = modo prueba. |
| `horario_atencion` | json, null | null | `{"1": [["09:00","19:00"]], …, "7": []}`. Null = el de `config('bot_mensajeria.fuera_horario.horario')` (lunes a viernes 9–19, sábado 9–13). |
| `fuera_horario_espera_minutos` | unsigned smallint | 10 | 1 a 120. |
| `fuera_horario_texto` | text, null | null | Null = el texto de config. Admite `{horario}`. |

Validación: cada franja `HH:MM` con desde < hasta, sin superponerse dentro del día; texto ≤ 2000 caracteres, sin
teléfonos, mails ni links, tanto la plantilla como el texto con `{horario}` reemplazado.

## `ml_sugerencias` (columnas nuevas)

| Columna | Tipo | Notas |
|---|---|---|
| `fuera_horario` | string(20), null | `programada` → `enviada` · `simulada` · `no_hizo_falta` · `en_horario` · `tope` · `repetida` · `fallida`. Null = no aplicó. |
| `fuera_horario_en` | dateTime, null | Cuándo se resolvió (o se programó). `dateTime`, no `timestamp` (MariaDB). |
| `fuera_horario_detalle` | string(255), null | Motivo de una falla, sin textos del comprador. |

Índice `(fuera_horario, fuera_horario_en)` para el tope del día y el informe.

Transiciones: sólo `programada` puede pasar a otro estado, y una sola vez (el trabajo actualiza con
`where fuera_horario = 'programada'`). Si al correr el trabajo el bot está apagado, vuelve a null.

## `ml_respuestas_enviadas`

- `usuario_id` pasa a **nullable** (sigue la FK a `users`). Null = la mandó el bot.

## `ml_mensajes`

- `automatica` boolean default false: la respuesta la mandó el bot. La bandeja la marca.
