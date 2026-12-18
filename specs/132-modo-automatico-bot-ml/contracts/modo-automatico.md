# Contratos — Spec 132

## `PUT configuracion/mercadolibre/bot` (`configuracion.mercadolibre.bot.guardar`, middleware `admin`)

Request: `{ "modo": "apagado" | "sugerencias" | "automatico" }` (reemplaza `activo`).

- 422 si `modo` no es uno de los tres, o si es `sugerencias`/`automatico` y falta la clave de la IA (mismo mensaje
  que hoy al encender).
- 200: `{ ok: true, mensaje, modo, cambiado: "Modo cambiado por {nombre} el dd/mm/aaaa hh:mm" }`.
  `mensaje`: "Bot apagado." / "Bot en modo sugerencias: no manda nada solo." / "Modo automático activado: el bot
  contesta solo lo de la lista."
- 403 sin ser administrador.

## `PUT configuracion/mercadolibre/bot/fuera-horario`

Igual que en la 131 pero **sin** `activa`. Si llega, se ignora. La respuesta deja de traer `aviso`.

## Vista de configuración (datos que pasa `index`)

- `modo`, `cambiado` (texto de quién y cuándo, o null).
- `lista`: `{ sale_solo: [{titulo, detalle}], sugerencia: [titulo], persona: [titulo] }`, armada por
  `RespuestaAutomatica::lista()` desde el catálogo:
  - sale solo: cada caso post-venta `automatico` (con su nombre), "Preguntas de publicaciones cuando el bot
    encuentra la respuesta" y "Fuera de horario: el aviso para que vuelvan a preguntar ({horario})";
  - sigue siendo sugerencia: los casos `sugerencia`;
  - siempre una persona: los casos `persona`, más "riesgo o queja seria" y "lo que el bot no reconoce".
- `informe`: `ultimo_informe` + `ultimo_informe_en` con, por caso que sale solo, `medidas`, `proporcion`,
  `cumple`; `null` si nunca se guardó.

## Comando `mensajeria:bot-informe`

- Nueva sección, una línea por caso con envíos automáticos en el período:
  `Automáticas {caso}: enviadas N · no hizo falta N · por tope N · fallidas N · volvieron a escribir N de N (24 h)`.
- Al correr completo (sin `--caso`, sin `--sin-ia`, con el juez disponible) guarda `ultimo_informe` y lo dice:
  "Resultado guardado para la pantalla del bot."
- Scheduler: `mensajeria:bot-informe` diario a las 6:30 (`withoutOverlapping`, salida descartada).

## Envío automático

`EnvioRespuestaMercadoLibre::enviar($conversacion, $s->texto_sugerido, null, $s->id, $s->idsAdjuntos() !== [],
true)`. Sin toasts ni campanita. El mensaje queda `automatica = true`.

## Bandeja

Etiqueta en la burbuja de todo mensaje `automatica`: "Respuesta automática del bot" (reemplaza "Respuesta
automática fuera de horario").
