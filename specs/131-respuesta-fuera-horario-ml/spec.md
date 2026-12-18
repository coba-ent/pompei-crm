# Feature Specification: Bot ML — respuesta automática fuera de horario para preguntas

**Feature Branch**: `131-respuesta-fuera-horario-ml`

**Created**: 2026-12-18

**Status**: Lista para implementar

**Input**: User description: "cuando es una pregunta a la cual solo podemos responder una vez, lo que le podemos
responder es automáticamente que vuelva a mandar… dice el horario de atención, que le responderemos en el acto.
Tipo, ponele, que le diga que en el horario de atención le va a contestar un vendedor o un asesor, o algo así."
Y después: "sí, cambiá el informe así y también lo que dije más arriba".

## Contexto

Las preguntas de las publicaciones de Mercado Libre se hacen antes de comprar. El bot (spec 128) busca la
respuesta en la publicación y en el CRM y, si la encuentra, la **sugiere**: siempre la manda una persona. Si no
la encuentra, no propone nada y la pregunta espera a que alguien la conteste.

De noche y el fin de semana eso deja al comprador horas sin respuesta. Mercado Libre mide el tiempo de respuesta
por franja (de lunes a viernes de 18 a 24 h y el fin de semana) y lo relaciona con las ventas.

**Regla de Mercado Libre que manda**: cada pregunta admite **una sola respuesta**. La spec 128 decidió por eso
no proponer nunca un "recibimos tu consulta": gastaría la única respuesta. **Esta spec cambia esa decisión a
pedido del usuario**, sólo fuera del horario de atención. La respuesta automática le pide al comprador que
**vuelva a preguntar** en el horario de atención, y esa pregunta nueva sí la puede contestar una persona.

**Costo aceptado** (explicado al usuario el 17/12/2026): esa pregunta ya no la puede contestar una persona. Si el
comprador no vuelve a preguntar, se pierde. Caso real del 15/12: preguntaron a las 23:45 y a la mañana Pompei
contestó con el link de otro producto. Con esta función, el comprador habría tenido que preguntar de nuevo.

Es el **primer envío del bot sin que una persona apriete enviar**.

**Vocabulario**: *horario de atención* = franjas por día de la semana en que Pompei contesta preguntas.
*Respuesta fuera de horario* = el texto fijo que sale solo. *Modo prueba* = la función apagada, que igual anota
cuándo habría salido.

## Clarifications

### Session 2026-12-18

El usuario pidió hacerla sin responder las cuatro preguntas abiertas: se toman los valores que se le
propusieron el 17/12/2026, y cada uno se puede cambiar desde la configuración del bot.

- Q: ¿Qué horario de atención? → A: lunes a viernes de 9 a 19 y sábados de 9 a 13; el domingo se considera
  cerrado. Es el horario que Pompei le pasó a un comprador el 17/12/2026. Se edita por franjas, como el horario
  de la Agenda (spec 123), pero es un horario aparte: la Agenda es la de los instaladores.
- Q: ¿Los feriados? → A: los feriados nacionales (inamovibles y trasladables) cuentan como fuera de horario,
  con la misma fuente que ya usa la Agenda. Los días puente no cuentan como feriado. Si la fuente no responde,
  el día se toma como normal.
- Q: ¿Qué texto? → A: "¡Hola! Gracias por tu consulta. En este momento estamos fuera del horario de atención
  ({horario}). Volvé a escribirnos en ese horario y un asesor te responde en el momento." `{horario}` se arma
  solo con las franjas configuradas ("lunes a viernes de 9 a 19 y sábados de 9 a 13"). El texto es editable.
- Q: ¿Cuándo sale? → A: sólo fuera del horario de atención y sólo si el bot no encontró la respuesta. Si la
  encontró, queda como sugerencia, como hoy. En horario, todo sigue igual.
- Q: ¿Cuándo arranca? → A: llega **apagada** y en **modo prueba**: anota cuándo habría salido y el informe lo
  muestra. La enciende el usuario desde la configuración del bot.
- Q: ¿Sale enseguida? → A: no: espera 10 minutos (configurable) y sale sólo si la pregunta sigue sin respuesta
  en Mercado Libre. Así, si alguien de Pompei está conectado de noche, llega a contestar.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Que el comprador no quede sin respuesta de noche (Priority: P1)

Un comprador pregunta a las 22:00 algo que el bot no sabe contestar. A las 22:10, si nadie contestó, Mercado
Libre le muestra la respuesta fuera de horario. A la mañana, en la bandeja se ve la respuesta como enviada por
el bot.

**Why this priority**: es lo que se pidió.

**Independent Test**: con Mercado Libre y la IA simulados, recibir una pregunta un martes a las 22:00 con la
función encendida, avanzar el reloj 10 minutos y comprobar que se envió una sola vez el texto con el horario.

**Acceptance Scenarios**:

1. **Given** la función encendida y un martes a las 22:00, **When** entra una pregunta que el bot no sabe
   contestar, **Then** a los 10 minutos sale la respuesta fuera de horario con el horario configurado.
2. **Given** lo mismo, **When** una persona contesta la pregunta antes de los 10 minutos, **Then** no sale nada.
3. **Given** lo mismo, **When** en el momento de enviar Mercado Libre informa la pregunta como ya respondida,
   cerrada o borrada, **Then** no sale nada.
4. **Given** un martes a las 11:00, **When** entra la misma pregunta, **Then** no sale nada y queda pendiente
   como hoy.
5. **Given** un feriado nacional a las 11:00, **When** entra la pregunta, **Then** sale la respuesta.
6. **Given** que salió la respuesta, **When** se abre la conversación en la bandeja, **Then** se ve el mensaje
   marcado como respuesta automática, con la hora.

---

### User Story 2 - Que nunca gaste la respuesta cuando no corresponde (Priority: P1)

La respuesta gasta la única que admite la pregunta. Sólo puede salir en el caso exacto.

**Why this priority**: una respuesta automática en horario, sobre un reclamo o donde el bot sí tenía la
respuesta cuesta una venta.

**Independent Test**: simular cada caso excluido y comprobar que no se llama a Mercado Libre para responder.

**Acceptance Scenarios**:

1. **Given** fuera de horario, **When** el bot encontró la respuesta, **Then** queda como sugerencia y no sale
   nada automático.
2. **Given** fuera de horario, **When** la pregunta tiene palabras de queja seria o es un "gracias", **Then** no
   sale nada.
3. **Given** fuera de horario, **When** es un mensaje de la mensajería de una compra (post-venta) o de una compra
   de Pompei, **Then** no sale nada: esta función es sólo para preguntas de publicaciones.
4. **Given** la función apagada, **When** se da el caso, **Then** no sale nada y queda anotado "habría salido".
5. **Given** el bot apagado, **When** se da el caso, **Then** no sale nada ni se anota.
6. **Given** que ya salieron 30 respuestas automáticas en el día (tope), **When** se da otro caso, **Then** no
   sale y queda anotado por qué.

---

### User Story 3 - Configurarla y encenderla (Priority: P2)

Desde la configuración del bot, la persona encargada ve el horario de atención, el texto y la espera, los cambia
y enciende o apaga la función.

**Why this priority**: la decisión de encenderla es del usuario, y el horario puede cambiar (verano, fiestas).

**Independent Test**: cambiar el horario y el texto, ver la vista previa del texto armado y guardar sin recargar
la página.

**Acceptance Scenarios**:

1. **Given** la pantalla de configuración del bot, **When** se abre, **Then** muestra el interruptor, el horario
   por día, la espera y el texto con la vista previa del `{horario}` armado.
2. **Given** un texto con un teléfono, un mail o un link, o de más de 2000 caracteres, **When** se guarda,
   **Then** se rechaza con el motivo.
3. **Given** un horario con una franja que termina antes de empezar, **When** se guarda, **Then** se rechaza.
4. **Given** el bot general apagado, **When** se enciende esta función, **Then** se avisa que no va a salir nada
   hasta encender el bot.

---

### User Story 4 - Medir antes y después de encenderla (Priority: P2)

El informe del bot muestra cuántas salieron, cuántas habrían salido en modo prueba, cuántas no salieron porque
alguien contestó antes y cuántas fallaron.

**Why this priority**: permite decidir si encenderla con datos, y ver después si los compradores vuelven a
preguntar.

**Independent Test**: correr el informe sobre casos simulados de cada tipo.

**Acceptance Scenarios**:

1. **Given** un período con casos de cada tipo, **When** se corre el informe, **Then** muestra una línea con
   enviadas, habrían salido, no hizo falta (contestaron antes), no salió por tope y fallidas.
2. **Given** respuestas automáticas enviadas, **When** se corre el informe, **Then** muestra cuántos de esos
   compradores volvieron a preguntar en la misma publicación en los 7 días siguientes.
3. **Given** las respuestas automáticas, **When** se mide si el bot está listo para contestar solo, **Then** no
   cuentan: son un texto fijo, no una decisión del bot.

### Edge Cases

- **Dos o más preguntas seguidas del mismo comprador en la misma publicación**: se contesta sólo la última de la
  tanda. Las anteriores quedan para una persona.
- **El comprador vuelve a preguntar fuera de horario después de la respuesta automática**: no se le manda otra.
  Como máximo una respuesta automática por comprador y publicación cada 12 horas; la nueva pregunta queda para
  una persona.
- **La pregunta entra a las 18:58 y la espera termina a las 19:08**: lo que vale es la hora de entrada. Si entró
  en horario, no sale nada aunque la espera termine fuera de horario.
- **La pregunta entra a las 8:55 y la espera termina a las 9:05**: no sale, porque al enviar ya se está en
  horario. Tiene que estar fuera de horario al entrar y al enviar.
- **Mercado Libre rechaza el envío**: no se reintenta. Queda anotada como fallida y la pregunta sigue pendiente
  para una persona.
- **Falla la IA del bot**: si el bot no pudo analizar la pregunta, no se sabe si tenía la respuesta, y no sale
  nada.
- **Se cambia el texto o el horario con respuestas en espera**: al enviar se usa la configuración vigente en ese
  momento.
- **Un día sin franjas** (domingo): todo el día es fuera de horario.
- **Cambio de hora o zona**: el horario se interpreta siempre en la hora de Argentina.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: El sistema MUST mandar la respuesta fuera de horario sólo si se cumple todo esto: el bot está
  encendido; la función está encendida; es una pregunta de una publicación; el bot la analizó y no encontró la
  respuesta (resultado "dato útil" o "sin respuesta"); no tiene palabras de riesgo ni es un mensaje de cierre;
  no la pidió a mano una persona; la pregunta entró fuera del horario de atención y sigue fuera de horario al
  enviar; pasó la espera y sigue sin respuesta en Mercado Libre; ese comprador no recibió otra en esa
  publicación en las últimas 12 horas; y no se llegó al tope del día.
- **FR-002**: Fuera de horario significa: el día de la semana no tiene una franja que contenga la hora, o el día
  es feriado nacional (inamovible o trasladable). La hora es la de Argentina.
- **FR-003**: Antes de enviar, el sistema MUST consultar la pregunta en Mercado Libre y enviar sólo si sigue
  sin respuesta. Si no se puede consultar, no envía.
- **FR-004**: El texto MUST salir de la configuración, con `{horario}` reemplazado por las franjas en palabras.
  MUST NOT tener teléfonos, mails ni links, ni superar los 2000 caracteres.
- **FR-005**: La respuesta MUST salir por el mismo circuito de envío que las respuestas manuales, registrada como
  enviada por el bot (sin usuario), y MUST verse en la bandeja como "Respuesta automática fuera de horario".
- **FR-006**: Con la función apagada y el bot encendido, el sistema MUST anotar "habría salido" en los casos en
  que FR-001 se cumpliría, sin llamar a Mercado Libre para responder.
- **FR-007**: El sistema MUST anotar el resultado de cada caso que llegó a la espera: enviada, habría salido, no
  hizo falta (alguien contestó o la pregunta ya no está abierta), no salió por tope, no salió por la regla de 12
  horas, ya en horario al enviar o fallida con el motivo.
- **FR-008**: Una falla de Mercado Libre MUST NOT reintentarse ni afectar la recepción, la sugerencia ni la
  respuesta manual.
- **FR-009**: La pantalla de configuración del bot MUST permitir encender y apagar la función, editar el horario
  por día en franjas, la espera (de 1 a 120 minutos) y el texto, con vista previa. Guarda por AJAX con Toastr,
  sin recargar.
- **FR-010**: El tope diario de respuestas automáticas MUST ser 30 (configurable en el servidor).
- **FR-011**: La respuesta automática MUST NOT crear gestiones, avisos en la campanita ni toasts.
- **FR-012**: El informe del bot MUST mostrar la línea de resultados de FR-007 y cuántos compradores con
  respuesta automática volvieron a preguntar en esa publicación en los 7 días siguientes. MUST NOT contar estas
  respuestas en el criterio para pasar un caso a automático.
- **FR-013**: Los registros técnicos MUST NOT contener textos de compradores.
- **FR-014**: En horario de atención, el comportamiento del bot MUST quedar igual que hoy.
- **FR-015**: La mensajería post-venta y las compras de Pompei MUST NOT recibir nunca respuestas automáticas por
  esta función.

### Key Entities

- **Configuración del bot** (ya existe): suma el interruptor de la función, el horario de atención, la espera y
  el texto.
- **Sugerencia** (ya existe): la de una pregunta sin respuesta suma el resultado de la respuesta fuera de horario
  y cuándo se resolvió.
- **Respuesta enviada** (ya existe): puede no tener usuario; sin usuario = la mandó el bot.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: 0 respuestas automáticas en horario de atención, en post-venta, en compras, sobre preguntas con
  respuesta encontrada o sobre preguntas ya contestadas.
- **SC-002**: Como máximo una respuesta automática por pregunta, y por comprador y publicación cada 12 horas.
- **SC-003**: Con la función encendida, el 95 % de los casos que cumplen FR-001 recibe la respuesta antes de los
  15 minutos desde la pregunta (con la espera de 10).
- **SC-004**: En modo prueba, el informe permite saber cuántas habrían salido por semana antes de encenderla.
- **SC-005**: Ningún costo de IA nuevo: el texto es fijo.

## Out of Scope

- Mandar sola la respuesta que el bot encontró (sigue siendo sugerencia, de día y de noche).
- Respuestas automáticas en la mensajería de una compra.
- Avisarle al comprador cuando se abre el horario.
- Horarios distintos por publicación o por persona.
- Cargar feriados propios del negocio (vacaciones, fiestas): se resuelve con las franjas o apagando la función.

## Assumptions

- El horario que Pompei le dio a un comprador es el de atención de preguntas. Si no, se cambia en la pantalla.
- Un comprador que recibe "volvé a escribirnos" pregunta de nuevo con suficiente frecuencia como para que valga
  la pena. Se mide con FR-012 antes de dejarla encendida.
- La fuente de feriados nacionales de la Agenda (spec 123) sigue disponible. Si no, los feriados se toman como
  días normales.

## Dependencies

- Specs 124, 126, 128 y 130, en producción.
- Cambia la decisión de la spec 128 ("nunca un acuse de recibo"), sólo fuera de horario y con la función
  encendida.
- Reutiliza la fuente de feriados de la spec 123.
