# Research — Spec 133: respuesta automática de preguntas

Base: el diseño de la spec 132 (descartada, commit 91a71d87 revertido en fc2f8592), acotado a preguntas y con
interruptor propio. La 131 no se toca, salvo la etiqueta de la bandeja.

## D1. Cómo se guarda el interruptor

- **Decision**: columnas nuevas en `ml_bot_configuracion`: `preguntas_automaticas` (boolean, default false),
  `preguntas_automaticas_por` (FK users, null) y `preguntas_automaticas_en` (dateTime, null). El modelo expone
  `preguntasAutomaticas()` = `activo && preguntas_automaticas`. `preguntas_automaticas_en` es además el corte de
  "sólo lo que llega desde que se prende" (FR-003): se compara con `created_at` de la sugerencia.
- **Rationale**: quién/cuándo propios (no `actualizada_por`, que pisan otros guardados de la pantalla). Default
  false cumple FR-015 sin migrar datos.
- **Alternatives**: reutilizar `actualizada_*` (se pierde al guardar el horario de la 131).

## D2. Dónde se dispara el envío

- **Decision**: servicio `App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomaticaPreguntas` con
  `programar(Sugerencia)` y `resolver(Sugerencia)`, y trabajo `EnviarRespuestaAutomatica` (tries 1, timeout 80).
  `programar` se llama sólo en `SugeridorMercadoLibre::evaluarPregunta`, al final, dentro de un try que no afecta
  la sugerencia; marca `automatica = 'programada'` y despacha el trabajo **después del commit**, sin demora.
- **Rationale**: patrón programar/resolver de la 131 ya probado; despachar después del commit evita leer una
  sugerencia sin guardar; sin demora porque la sugerencia ya nace después de la espera de la tanda.
- **Alternatives**: enviar dentro del trabajo que genera la sugerencia (mezcla IA con envío); cron que barre
  (más lento, SC-003).

## D3. Qué sale solo

- **Decision**: `saleSola(S)`: `caso = 'pregunta'`, `estado = lista`, `texto_sugerido` no vacío, `pedida_por` nulo,
  `reemplazada_en` y `descartada_en` nulos, conversación que no es de compra. `programar` además exige
  `preguntasAutomaticas()` y `automatica` nulo.
- **Relación con la 131**: la 131 sólo programa cuando el bot no encontró la respuesta (estado distinto de
  `lista`), así que nunca coinciden en la misma sugerencia (SC-002). No se cambia `RespuestaFueraHorario`.

## D4. Comprobaciones antes de enviar (FR-003)

En orden, cada una con su motivo:
1. sigue `programada` (no la resolvió otro trabajo);
2. `preguntasAutomaticas()` (si no: `no_hizo_falta`, "El interruptor de preguntas automáticas ya no estaba
   prendido.");
3. `created_at` de la sugerencia ≥ `preguntas_automaticas_en` (si no: `no_hizo_falta`);
4. `saleSola` y sin respuesta enviada asociada (`ml_respuestas_enviadas` exitosa con esa `sugerencia_id`);
5. conversación no resuelta (spec 130);
6. tope: `automatica = enviada` con `automatica_en` desde las 00:00 de Argentina ≥ tope → `tope`;
7. `GET /questions/{ml_id}` con `status = UNANSWERED` (si responde otra cosa: `no_hizo_falta`; si falla la
   consulta: `fallida`);
8. `EnvioRespuestaMercadoLibre::enviar($conv, texto_sugerido, null, $s->id, false, automatica: true)` →
   `enviada`, o `fallida` con el mensaje recortado a 255 y un `Log::warning` sin texto del comprador.
`marcar()` actualiza sólo `where automatica = 'programada'` (no pisa un resultado ya escrito).

## D5. Pantalla

- **Decision**: en la tarjeta "Preguntas en las publicaciones", un `form-switch` `#preguntas-automaticas` con
  "Cambiado por X el dd/mm/aaaa hh:mm" y, si el bot está apagado, un aviso. Prenderlo abre el modal de Bootstrap
  `#modal-preguntas-automaticas` (qué va a salir solo, advertencia de la única respuesta, y el resultado del último
  informe para `pregunta` frente al criterio); al confirmar, `PUT configuracion/mercadolibre/bot/preguntas-automaticas`
  con `{activa: true}`. Apagarlo manda `{activa: false}` directo. Middleware `admin`, como el resto. Toastr.
  El texto de la alerta de arriba ("El bot no envía nada solo...") se actualiza para nombrar las dos excepciones.
- **Rationale**: un interruptor por área, que es lo que pidió Pompei; el modal reemplaza al `confirm()` nativo
  (CLAUDE.md).

## D6. Etiqueta en la bandeja

- **Decision**: "Respuesta automática del bot" para todo `ml_mensajes.automatica = true` (también el aviso 131).
  Sin columna nueva.

## D7. Último informe guardado

- **Decision**: `ml_bot_configuracion.ultimo_informe` (json) y `ultimo_informe_en` (dateTime). Lo escribe
  `mensajeria:bot-informe` cuando corre completo (sin `--caso`, sin `--sin-ia`, con juez): para `pregunta`,
  medidas, buenas, proporción y si cumple (medidas ≥ 15, proporción ≥ 95 %, 0 descartadas — el mismo criterio del
  informe). El scheduler lo corre a diario a las 6:30 (hora Argentina), `withoutOverlapping`.
- **Rationale**: calcularlo al abrir la pantalla costaría IA y tiempo. Costo del juez diario: centavos.

## D8. Informe de lo que salió solo

- **Decision**: clave `automaticas` en `InformeSugerencias::armar`: conteos `enviada`, `no_hizo_falta`, `tope`,
  `fallida` y `volvieron` (de las enviadas, conversaciones con un mensaje nuevo del comprador dentro de las 24 h).
  Una línea en el comando: "Preguntas automáticas: enviadas N · no hizo falta N · por tope N · fallidas N ·
  volvieron a escribir N de N (24 h)". Ojo con `array_fill_keys + countBy`: usar `array_merge`.
