# Contrato — interruptor de preguntas automáticas

## PUT /configuracion/mercadolibre/bot/preguntas-automaticas

Ruta `configuracion.mercadolibre.bot.preguntas-automaticas`, middleware `auth` + `admin`.

Request (JSON): `{ "activa": true|false }` — `required|boolean`.

Respuesta 200:
```json
{ "ok": true, "activa": true, "mensaje": "Preguntas automáticas prendidas: el bot responde solo las que sabe.", "cambiado": "Cambiado por Ana el 18/12/2026 10:32." }
```
Apagado: `"mensaje": "Preguntas automáticas apagadas: vuelven a quedar como sugerencia."`. Si el bot está apagado se
agrega `"aviso": "El bot está apagado: no va a salir nada hasta encenderlo."`.

422: validación. 403: no administrador.

Efecto: `preguntas_automaticas`, `preguntas_automaticas_por`, `preguntas_automaticas_en = now()` (siempre, también
al apagar).

## Pantalla (GET /configuracion/mercadolibre/bot)

Variables nuevas de la vista: `$preguntasAuto = [activa, cambiado, informe: null|{medidas, buenas, proporcion,
cumple, guardado}, criterio: {min_medidas, min_proporcion}]`.

## Trabajo

`EnviarRespuestaAutomatica(int $sugerenciaId)` → `RespuestaAutomaticaPreguntas::resolver`. tries 1, timeout 80;
ante excepción marca `fallida` "Error interno (Clase)."

## Comando

`mensajeria:bot-informe` imprime la línea "Preguntas automáticas: ..." y, completo con juez, "Resultado guardado
para la pantalla del bot." Scheduler: diario 06:30 (display timezone), withoutOverlapping.
