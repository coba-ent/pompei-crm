# Feature Specification: Bot ML — respuesta automática de preguntas

**Feature Branch**: `133-respuesta-automatica-preguntas-ml`

**Created**: 2026-12-18

**Status**: Lista para implementar

**Input**: User description: "quieren ir por partes [...] quieren que las preguntas automáticas se gestionen por
un lado y después lo otro por otro lado [...] les interesa que responda automáticamente todas, o sea, no
solamente las de fuera de horario, sino que las preguntas se respondan automáticamente, a menos que no sepa qué
responder y ahí derive [...] Lo único que quieren es un switch o un interruptor para que las preguntas tengan
respuesta automática del bot cuando se pueda". Y después: "sí, arrancá la 133 con tus recomendaciones".

## Contexto

El bot de Mercado Libre, encendido, **sólo sugiere**. En las preguntas de las publicaciones (spec 128) busca la
respuesta en la publicación y en el CRM: si la encuentra propone un texto; si no, lo dice y la pregunta queda para
una persona. La spec 131 (en producción desde el 18/12/2026, apagada) agregó, con su propio interruptor, un aviso
automático para las preguntas que el bot **no** supo contestar fuera de horario.

La spec 132 (un modo único para todo el bot) se descartó el mismo 18/12/2026 sin llegar a producción: Pompei
prefiere **ir por partes, con un interruptor por área**. Esta spec agrega el de las **preguntas**: que salgan
solas las respuestas que el bot encontró. La post-venta no cambia (sigue sugiriendo) y tendrá su propia spec.

**Vocabulario**:
- *Respuesta automática*: un mensaje que el bot manda a Mercado Libre sin que una persona apriete enviar.
- *Respuesta encontrada*: la sugerencia de una pregunta en la que el bot halló el dato y propuso un texto (estado
  "lista" de la spec 128).

## Clarifications

### Session 2026-12-18

El usuario aceptó las recomendaciones que se le propusieron:

- Q: ¿Cuándo sale la respuesta? → A: apenas el bot la tiene lista, a cualquier hora (en horario y fuera), después
  de volver a comprobar en Mercado Libre que la pregunta sigue sin responder.
- Q: ¿Hay un tope? → A: sí, 100 respuestas automáticas de preguntas por día; pasado el tope, la pregunta queda
  para una persona.
- Q: ¿Qué pasa al prender el interruptor? → A: pide confirmación y muestra cómo viene el bot con las preguntas en
  el último informe frente al criterio (≥ 15 decisiones medidas y ≥ 95 % buenas). Si no cumple, advierte pero deja
  prenderlo. Sólo administradores.
- Q: ¿Cómo llega a producción? → A: apagado; lo prende Pompei.

Decisiones derivadas (valores por defecto razonables, sin consulta):

- El interruptor de fuera de horario (131) **se mantiene** tal cual, independiente. Fuera de horario: si el bot
  encontró la respuesta y el interruptor de preguntas está prendido, sale la respuesta; si no la encontró, sale el
  aviso de la 131 si su interruptor está prendido. Nunca los dos en la misma pregunta.
- El interruptor de preguntas sólo tiene efecto con el bot encendido: el bot apagado no genera sugerencias.
- Sólo vale para lo que llega desde que se prende: las preguntas que ya tenían sugerencia no se mandan solas.
- En la bandeja, todo mensaje que mandó el bot solo se ve con la etiqueta **"Respuesta automática del bot"**
  (también el aviso de la 131, que hasta ahora decía "Respuesta automática fuera de horario").
- Las respuestas automáticas no avisan en la campanita ni con toasts: se ven en la bandeja y en el informe.
- El informe completo del bot corre solo todos los días a las 6:30 y guarda el resultado de las preguntas frente
  al criterio, para mostrarlo en la confirmación.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Interruptor de preguntas automáticas (Priority: P1)

En la configuración del bot, en la tarjeta de las preguntas, la persona encargada prende o apaga "Responder solas
las preguntas". Al prenderlo ve una confirmación con qué va a pasar y cómo viene el bot con las preguntas.

**Why this priority**: es lo que pidió Pompei.

**Independent Test**: abrir la configuración, prender el interruptor (confirmando) y apagarlo, sin recargar.

**Acceptance Scenarios**:

1. **Given** la tarjeta de preguntas, **When** se abre la configuración, **Then** muestra el interruptor con su
   estado, qué hace, y quién y cuándo lo cambió por última vez.
2. **Given** el interruptor apagado, **When** se prende, **Then** se abre una confirmación con lo que va a salir
   solo y el último resultado del informe para las preguntas; recién al confirmar queda prendido.
3. **Given** el último informe por debajo del criterio, o sin informe, **When** se prende, **Then** la
   confirmación lo advierte con los números, pero deja prenderlo.
4. **Given** el interruptor prendido, **When** se apaga, **Then** se apaga sin confirmación y desde ese momento no
   sale nada solo, tampoco lo que estaba por salir.
5. **Given** un usuario que no es administrador, **When** intenta cambiarlo, **Then** no puede.
6. **Given** el bot apagado, **When** se mira la tarjeta, **Then** avisa que no sale nada hasta encender el bot.

---

### User Story 2 - Que salga sola la respuesta encontrada (Priority: P1)

Con el interruptor prendido, cuando el bot encuentra la respuesta a una pregunta, la manda sola a Mercado Libre.

**Why this priority**: es el objetivo.

**Independent Test**: con Mercado Libre y la IA simulados, recibir una pregunta con respuesta encontrada y
comprobar que se responde una sola vez.

**Acceptance Scenarios**:

1. **Given** el interruptor prendido, **When** el bot encuentra la respuesta a una pregunta, **Then** sale sola,
   si en ese momento la pregunta sigue sin respuesta en Mercado Libre.
2. **Given** el interruptor prendido y fuera de horario, **When** el bot encuentra la respuesta, **Then** sale la
   respuesta y no el aviso de fuera de horario.
3. **Given** que salió una respuesta automática, **When** se abre la conversación, **Then** el mensaje se ve con
   la etiqueta "Respuesta automática del bot" y la pregunta queda respondida.

---

### User Story 3 - Que nunca conteste solo lo que no corresponde (Priority: P1)

**Why this priority**: Mercado Libre admite una sola respuesta por pregunta y no se puede borrar.

**Independent Test**: simular cada caso excluido con el interruptor prendido y comprobar que no se llama a
Mercado Libre para responder.

**Acceptance Scenarios**:

1. **Given** el interruptor prendido, **When** el bot no encontró la respuesta (o hay riesgo), **Then** no sale
   nada solo (salvo el aviso de la 131 fuera de horario, si está prendido).
2. **Given** el interruptor apagado, **When** el bot encuentra la respuesta, **Then** queda como sugerencia, como
   hoy.
3. **Given** el interruptor prendido, **When** una persona pidió la sugerencia a mano, **Then** no sale sola.
4. **Given** el interruptor prendido, **When** entre que el bot preparó la respuesta y el envío la pregunta se
   contestó (por una persona, en Mercado Libre o por otra herramienta), o la sugerencia se descartó o reemplazó,
   **Then** no sale.
5. **Given** que ya salieron 100 respuestas automáticas de preguntas en el día, **When** se encuentra otra,
   **Then** queda como sugerencia y el motivo queda anotado.
6. **Given** el interruptor prendido, **When** Mercado Libre rechaza el envío o no se puede consultar la pregunta,
   **Then** no se reintenta y la sugerencia queda a la vista para una persona.
7. **Given** cualquier mensaje de post-venta, **When** el bot sugiere, **Then** no sale nada solo, como hoy.

---

### User Story 4 - Medir lo que salió solo (Priority: P2)

El informe del bot muestra cuántas preguntas se respondieron solas, cuántas no (y por qué) y cuántos compradores
volvieron a preguntar en las 24 horas siguientes.

**Why this priority**: con el interruptor prendido ya no hay una persona que revise antes.

**Independent Test**: correr el informe sobre casos simulados de cada resultado.

**Acceptance Scenarios**:

1. **Given** un período con respuestas automáticas, **When** se corre el informe, **Then** muestra una línea con
   enviadas, no hizo falta, por tope y fallidas, y cuántos compradores volvieron a escribir en 24 horas.
2. **Given** que se corre el informe completo, **When** termina, **Then** el resultado de las preguntas frente al
   criterio queda guardado para la confirmación.

### Edge Cases

- **Se apaga con respuestas en camino**: cada envío vuelve a mirar el interruptor justo antes de mandar.
- **La sugerencia era anterior a prender el interruptor**: no sale sola.
- **Mercado Libre informa la pregunta como ya respondida**: no sale.
- **Se apaga el bot con el interruptor prendido**: no sale nada; al volver a encender, el interruptor sigue como
  estaba.
- **Falla la IA**: no hay sugerencia, no sale nada (como hoy).

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: La configuración del bot MUST tener un interruptor propio "Responder solas las preguntas",
  independiente del encendido del bot y del de fuera de horario (131). Apagado por defecto.
- **FR-002**: Con el interruptor prendido y el bot encendido, el sistema MUST mandar sola la respuesta de toda
  pregunta de publicación en la que el bot encontró la respuesta (sugerencia "lista" con texto).
- **FR-003**: Antes de cada envío automático, el sistema MUST volver a comprobar: bot encendido e interruptor
  prendido; sugerencia vigente (ni descartada, ni reemplazada, ni con respuesta enviada); no pedida a mano; la
  sugerencia nació con el interruptor ya prendido; conversación no resuelta; no se llegó al tope del día; y que
  Mercado Libre informa la pregunta sin responder. Si algo no se cumple, no envía y anota el motivo.
- **FR-004**: El envío automático MUST usar el mismo circuito que el envío manual (mismo control de concurrencia),
  registrado sin usuario y marcado como automático.
- **FR-005**: Con el interruptor apagado, el comportamiento MUST quedar igual que hoy.
- **FR-006**: La respuesta fuera de horario (131) MUST mantener su interruptor y sus reglas; sigue saliendo sólo
  cuando el bot no encontró la respuesta.
- **FR-007**: Prender el interruptor MUST pedir confirmación con lo que va a salir solo y el último resultado
  guardado del informe para las preguntas frente al criterio (≥ 15 medidas y ≥ 95 % buenas); si no cumple o no
  hay informe, advierte sin impedir. Apagarlo no pide confirmación.
- **FR-008**: Cambiar el interruptor MUST ser sólo para administradores, por AJAX con Toastr, sin recargar; MUST
  registrar quién y cuándo, y la pantalla MUST mostrarlo.
- **FR-009**: El tope MUST ser 100 respuestas automáticas de preguntas por día (configurable en el servidor),
  aparte del tope de la 131; pasado el tope, la sugerencia queda a la vista para una persona.
- **FR-010**: Una falla de Mercado Libre en un envío automático MUST NOT reintentarse y MUST dejar la sugerencia a
  la vista para una persona.
- **FR-011**: En la bandeja, todo mensaje enviado solo por el bot MUST verse con la etiqueta "Respuesta automática
  del bot".
- **FR-012**: Las respuestas automáticas MUST NOT generar avisos en la campanita ni toasts.
- **FR-013**: El informe del bot MUST mostrar las respuestas automáticas de preguntas (enviadas, no hizo falta,
  por tope, fallidas) y cuántos compradores volvieron a escribir en 24 horas; al correr completo MUST guardar el
  resultado de las preguntas frente al criterio. El informe completo MUST correr solo todos los días.
- **FR-014**: Los registros técnicos MUST NOT contener textos de compradores.
- **FR-015**: Al desplegar, el interruptor MUST quedar apagado.

### Key Entities

- **Configuración del bot** (ya existe): suma el interruptor de preguntas automáticas, quién y cuándo lo cambió, y
  el último resultado del informe frente al criterio.
- **Sugerencia** (ya existe): suma el resultado del envío automático (programada, enviada, no hizo falta, tope,
  fallida), cuándo y el motivo.
- **Mensaje** (ya existe): ya distingue los enviados por el bot (spec 131).

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: 0 respuestas automáticas con el interruptor apagado, en preguntas sin respuesta encontrada, en
  sugerencias pedidas a mano o en post-venta.
- **SC-002**: Como máximo una respuesta automática por pregunta, y nunca respuesta encontrada y aviso de fuera de
  horario en la misma pregunta.
- **SC-003**: Con el interruptor prendido, el 95 % de las respuestas encontradas llegan a Mercado Libre antes de
  los 3 minutos desde que el bot tuvo lista la sugerencia.
- **SC-004**: Cambiar el interruptor tiene efecto en el envío siguiente, sin despliegue.
- **SC-005**: Ningún costo de IA nuevo por enviar solo: se manda el texto que el bot ya tenía.

## Out of Scope

- Respuestas automáticas en post-venta (tendrá su propia spec).
- Un modo único para todo el bot (spec 132, descartada).
- Programar el interruptor por horario.
- Cambiar cómo el bot busca la respuesta, los textos o el criterio del informe.

## Assumptions

- Lo que el bot hoy propone como respuesta encontrada es lo que Pompei mandaría: lo respalda el examen de la spec
  128 y el informe con juez.
- 100 respuestas por día alcanzan con holgura para el volumen actual de preguntas.
- La otra herramienta que contesta preguntas en la cuenta (hallazgo de la spec 126) puede seguir activa; el
  control de "sigue sin responder" evita respuestas dobles.

## Dependencies

- Specs 124, 126, 128, 130 y 131, en producción.
- Spec 132 (descartada): se reutiliza su diseño del envío automático, acotado a preguntas.
