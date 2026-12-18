# Research: respuesta automática fuera de horario

## R1 — Dónde se decide

- **Decision**: al final de `SugeridorMercadoLibre::evaluarPregunta`, cuando la sugerencia queda en `persona` (dato
  útil o sin respuesta) y no la pidió una persona. La rama de riesgo o cierre no programa nada.
- **Rationale**: es el único punto donde ya se sabe que el bot no encontró la respuesta, que el mensaje no es de
  riesgo ni de cierre y que nadie contestó mientras se buscaba. La post-venta no pasa por ahí (FR-015).
- **Alternatives considered**: un comando programado que barra las preguntas pendientes cada X minutos. Se
  descartó: duplicaría las reglas del bot y respondería preguntas viejas.

## R2 — La espera y el envío

- **Decision**: un trabajo de cola `EnviarRespuestaFueraHorario` con demora de `espera` minutos. Antes de enviar
  vuelve a comprobar todo (FR-001) y consulta `GET /questions/{id}` en Mercado Libre (FR-003). Envía con el mismo
  `EnvioRespuestaMercadoLibre::enviar`, que ya toma un candado por conversación y rechaza las conversaciones ya
  respondidas. Sin reintentos (`tries = 1`).
- **Rationale**: la cola ya existe y la usa el bot (`EvaluarTandaMercadoLibre`). Reusar el circuito de envío
  garantiza la misma auditoría, la clave `{question_id}-r` que evita duplicados al llegar la re-notificación y el
  índice único de una respuesta exitosa por mensaje.
- **Alternatives considered**: llamar a `/answers` directo desde el trabajo. Se descartó: saltearía el candado y
  la auditoría.

## R3 — El horario de atención y los feriados

- **Decision**: un servicio `HorarioAtencion` lee las franjas de `ml_bot_configuracion.horario_atencion` (json
  `{1..7: [[desde, hasta], …]}`, hora de Argentina) y consulta `FeriadosNacionales`. Este servicio nuevo extrae de
  `AgendaBloqueoController::feriados` la lectura de ArgentinaDatos con caché de un día, y la Agenda pasa a usarlo.
  Cuentan los tipos `inamovible` y `trasladable`; `puente` no. Si la fuente falla, el día cuenta como normal y se
  guarda en caché la falla por una hora para no consultar en cada pregunta.
- **Rationale**: el horario de la Agenda (`agenda_franjas`) es el de los instaladores (lunes a sábado de 8 a
  13:30), no el de atención de preguntas. Ya existe la fuente de feriados y ya está probada (spec 123).
- **Alternatives considered**: usar los bloqueos de día entero de la Agenda como feriados. Se descartó: un bloqueo
  de agenda (vacaciones de un instalador, una víspera) no significa que no se atiendan preguntas.

## R4 — Quién figura como autor

- **Decision**: `ml_respuestas_enviadas.usuario_id` pasa a aceptar null; null = la mandó el bot. `ml_mensajes`
  suma `automatica` (boolean) para que la bandeja la marque sin tener que cruzar con las respuestas.
- **Rationale**: inventar un usuario "Bot" ensuciaría la lista de usuarios y los permisos.
- **Alternatives considered**: un usuario de sistema. Descartado por lo mismo.

## R5 — Dónde se anota el resultado

- **Decision**: en la propia sugerencia de la pregunta: `fuera_horario` (`programada`, `enviada`, `simulada`,
  `no_hizo_falta`, `en_horario`, `tope`, `repetida`, `fallida`), `fuera_horario_en` y `fuera_horario_detalle`
  (motivo de la falla, sin textos del comprador). Se usa `dateTime` (no `timestamp`) por el ON UPDATE implícito de
  MariaDB.
- **Rationale**: es la decisión del bot sobre esa pregunta; el informe ya lee las sugerencias.
- **Alternatives considered**: una tabla aparte. Innecesaria para una fila por pregunta.

## R6 — Tope y repetición

- **Decision**: el tope del día (30) cuenta las `enviada` y `simulada` desde las 00:00 de Argentina. La regla de 12
  horas busca otra `enviada` o `simulada` de la misma conversación (en preguntas, conversación = comprador +
  publicación) en las 12 horas anteriores.
- **Rationale**: contar las simuladas hace que el modo prueba anticipe lo que pasaría encendida.

## R7 — La hora de entrada y la de envío

- **Decision**: se exige fuera de horario en los dos momentos: al entrar la pregunta (`enviado_en` del mensaje) y
  al enviar. Si al enviar ya es horario, se anota `en_horario` y queda para una persona.
- **Rationale**: evita mandar "estamos fuera de horario" cuando el local ya abrió.

## R8 — El texto

- **Decision**: texto por defecto en `config/bot_mensajeria.php` (`fuera_horario.texto`), editable en la
  configuración (`fuera_horario_texto`, null = el de config). `{horario}` se reemplaza con las franjas en palabras:
  días seguidos con las mismas franjas se agrupan ("lunes a viernes de 9 a 19 y sábados de 9 a 13"); los minutos
  sólo se escriben si no son cero ("de 9:30 a 13"). La validación reusa la regla de la spec 125 que impide
  teléfonos, mails y links (Mercado Libre los borra), con el máximo de 2000 caracteres de las preguntas.
- **Rationale**: si cambia el horario, el texto no queda desactualizado.
