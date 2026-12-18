# Contrato: respuesta automática fuera de horario

## Configuración (pantalla del bot)

`PUT configuracion/mercadolibre/bot/fuera-horario` (nombre `configuracion.mercadolibre.bot.fuera-horario`),
mismo permiso que guardar la configuración del bot.

Pedido:

```json
{
  "activa": true,
  "espera_minutos": 10,
  "horario": {"1": [["09:00","19:00"]], "2": [["09:00","19:00"]], "3": [["09:00","19:00"]],
              "4": [["09:00","19:00"]], "5": [["09:00","19:00"]], "6": [["09:00","13:00"]], "7": []},
  "texto": "¡Hola! Gracias por tu consulta. En este momento estamos fuera del horario de atención ({horario}). Volvé a escribirnos en ese horario y un asesor te responde en el momento."
}
```

Respuesta 200: `{"ok": true, "mensaje": "Respuesta fuera de horario guardada.", "vista_previa": "…texto armado…", "aviso": null | "El bot está apagado: no va a salir nada hasta encenderlo."}`

Respuesta 422 (errores de Laravel): franja inválida o superpuesta, espera fuera de 1–120, texto vacío, largo o con
teléfono/mail/link.

`GET configuracion/mercadolibre/bot` suma a la vista: `fuera_horario` = `{activa, espera_minutos, horario, texto,
vista_previa}`.

## Servicios

- `HorarioAtencion::fueraDeHorario(CarbonInterface $momento): bool` — en hora de Argentina; feriado nacional =
  fuera de horario.
- `HorarioAtencion::enPalabras(): string` — "lunes a viernes de 9 a 19 y sábados de 9 a 13".
- `FeriadosNacionales::delAnio(int $anio): list<array{fecha, nombre, tipo}>` y `esFeriado(CarbonInterface): bool`
  (sin puentes). Lo usa también `AgendaBloqueoController::feriados`.
- `RespuestaFueraHorario::programar(MercadoLibreSugerencia $s): void` — se llama desde `evaluarPregunta`.
- Trabajo `EnviarRespuestaFueraHorario(int $sugerenciaId)` — demora = espera; `tries = 1`.
- `EnvioRespuestaMercadoLibre::enviar(..., ?int $usuarioId, ..., bool $automatica = false)`.

## Bandeja

`GET mensajeria/{conversacion}` agrega `automatica: bool` a cada mensaje. `mensajeria.js` muestra en esa burbuja la
etiqueta "Respuesta automática fuera de horario".

## Informe (`mensajeria:bot-informe`)

Línea nueva:

```
Fuera de horario: enviadas N · habrían salido N · no hizo falta N · ya en horario N · por tope N · repetidas N · fallidas N · volvieron a preguntar N de N (7 días)
```

Las respuestas automáticas no entran en los cuadros de "Lo que contestó el bot" ni en el criterio para automático.
