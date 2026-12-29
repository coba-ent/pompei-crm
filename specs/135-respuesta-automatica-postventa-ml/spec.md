# Feature Specification: Bot ML — respuesta automática de post-venta

**Feature Branch**: `135-respuesta-automatica-postventa-ml`

**Created**: 2026-12-29

**Status**: Lista para implementar

**Input**: User description: "el cliente quiere que las respuestas de post venta automáticas ya empiecen a salir,
tenemos que hacerles un switch también para activarlas y desactivarlas, ya el periodo de prueba pasó, vamos a
ponerlas automáticas".

## Contexto

El bot de Mercado Libre, encendido, reconoce lo que pide el comprador después de la compra (spec 126) y propone el
texto aprobado del caso; desde la spec 127, si pidió la factura y ya está aprobada, la propone adjunta. **Siempre la
envía una persona.** La spec 133 agregó, con su interruptor, las respuestas automáticas de las **preguntas**, y dejó
anotado que la post-venta "tendrá su propia spec": es ésta. Pompei va por partes, con un interruptor por área
(spec 132 descartada).

Período de prueba (15 al 29/12/2026, informe del bot en producción con juez): pocos casos. Factura con la factura
lista 5 de 5 bien; factura sin factura 1 de 1 mal; indicaciones de entrega 1 de 1 mal (y su texto sigue "a
confirmar"); producto dañado 1 de 1 bien; ¿cuándo llega? 3 de 3 bien; instalación y embalaje, ninguno. Ningún caso
llega al criterio de la spec 126 (≥ 15 medidas). El usuario decide pasar a automático igual: por eso cada caso se
prende por separado.

**Vocabulario**:
- *Respuesta automática*: un mensaje que el bot manda a Mercado Libre sin que una persona apriete enviar (spec 133).
- *Caso atendible*: un caso del catálogo que el bot contesta con texto (todos menos los de "lo ve una persona"):
  factura, indicaciones de entrega, producto dañado, ¿cuándo llega?, instalación y embalaje.

## Clarifications

### Session 2026-12-29

Preguntas hechas al usuario antes de arrancar (regla del proyecto: todas al principio):

- Q: ¿Qué casos salen solos? → A: **un interruptor general de post-venta y, adentro, uno por caso**; cada caso se
  prende o apaga por separado.
- Q: Si el comprador pide la factura y ya está aprobada, ¿sale sola con el PDF? → A: **sí, con el PDF**, con los
  mismos controles de la spec 127; si algo no cierra, sale el texto de las 48 horas.
- Q: ¿A qué hora? → A: **a cualquier hora**, como las preguntas automáticas.
- Q: ¿Qué se hace después de la spec? → A: implementar, probar en local y subir a producción **apagado**; lo prende
  Pompei.

Decisiones derivadas (valores por defecto razonables, sin consulta):

- Llega todo apagado: el general y cada caso. Sólo administradores lo cambian; queda quién y cuándo.
- Prender el general pide confirmación en un modal (como la 133). Cada caso se prende directo, con el resultado del
  último informe del bot a la vista al lado; si no llega al criterio, se advierte pero se deja prender.
- Sólo vale para lo que llega desde que se prende (el general y el caso): lo que ya estaba en la bandeja no sale solo.
- La factura que se aprueba después del pedido (spec 127, "Factura lista para enviar") también sale sola con el caso
  factura prendido: es lo que cierra la promesa de "en menos de 48 horas te la dejamos".
- Confianza: para salir sola la IA tiene que estar segura al nivel de los casos automáticos (0,8), aunque el caso
  hoy se sugiera con 0,7. Por debajo queda como sugerencia.
- Tope de seguridad: 50 respuestas automáticas de post-venta por día, aparte del de preguntas.
- En la bandeja se ve igual que las de preguntas: "Respuesta automática del bot". Sin campanita ni toasts.
- Las gestiones (factura pedida, cambio pendiente, indicación de entrega, embalaje) siguen abriéndose igual y las
  cierra una persona; la única que se cierra sola es "Factura pedida" al salir la factura adjunta (como hoy).
- Lo que el bot mandó solo no cuenta como "buena" en el informe: nadie lo revisó (vale también para las preguntas).

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Prender la post-venta automática por caso (Priority: P1)

Un administrador entra a Configuración & Ajustes → Bot de Mercado Libre, prende "Responder sola la post-venta"
(confirma en el modal) y prende los casos que quiere que salgan solos, viendo al lado de cada uno cómo vino en el
último informe.

**Why this priority**: sin el interruptor no sale nada; es lo que pidió el cliente.

**Independent Test**: prender y apagar el general y un caso; se guarda sin recargar, con toast, queda quién y cuándo,
y un usuario que no es administrador no puede.

**Acceptance Scenarios**:

1. **Given** todo apagado, **When** el administrador prende el general, **Then** aparece el modal de confirmación y
   recién al confirmar queda prendido, con "Cambiado por … el …".
2. **Given** el general prendido, **When** prende "Pide factura", **Then** el caso queda prendido y se ve su resultado
   del último informe frente al criterio (o "sin informe").
3. **Given** el general apagado, **When** prende un caso, **Then** se guarda, pero se ve que no sale nada hasta
   prender el general.
4. **Given** un usuario no administrador, **When** intenta cambiar un interruptor, **Then** recibe 403 y no cambia.
5. **Given** el bot apagado, **When** prende el general, **Then** se guarda y avisa que no va a salir nada hasta
   encender el bot.

---

### User Story 2 - La respuesta de un caso prendido sale sola (Priority: P1)

El comprador escribe "necesito factura A" en una venta ya facturada. Un minuto después el bot reconoce el caso, arma
la respuesta con la factura adjunta y, con el general y el caso prendidos, la manda sola. En la bandeja se ve como
"Respuesta automática del bot" y la gestión "Factura pedida" queda resuelta.

**Why this priority**: es el pedido.

**Independent Test**: con ML y la IA simulados, un mensaje de un caso prendido termina en un envío, una sola vez, sin
usuario y marcado automático.

**Acceptance Scenarios**:

1. **Given** general y caso prendidos, **When** el bot deja una sugerencia lista de ese caso, **Then** se envía sola
   por el circuito normal, sin usuario, marcada automática, una sola vez.
2. **Given** caso factura prendido y factura aprobada, **When** sale sola, **Then** va con el PDF y se resuelve la
   gestión "Factura pedida".
3. **Given** caso factura prendido y factura sin hacer, **When** sale sola, **Then** va el texto de las 48 horas; y
   cuando la factura se aprueba, la "Factura lista para enviar" también sale sola con el PDF.
4. **Given** es de noche o domingo, **When** se cumple todo, **Then** sale igual.

---

### User Story 3 - No sale cuando no corresponde (Priority: P1)

**Why this priority**: un mensaje en Mercado Libre no se puede borrar; ante cualquier duda, no sale.

**Independent Test**: cada exclusión deja la sugerencia a la vista con el motivo anotado y no escribe en ML.

**Acceptance Scenarios** (no sale, y queda como sugerencia con el motivo):

1. El general o el caso están apagados (al nacer la sugerencia o al ir a enviar), o el bot está apagado.
2. La sugerencia nació antes de prender el general o el caso.
3. El caso es de "lo ve una persona", la sugerencia es para una persona, no tiene texto, la pidieron a mano, fue
   reemplazada o descartada, o la confianza es menor a 0,8.
4. Una persona ya contestó (desde el CRM o desde la app de Mercado Libre: se vuelve a leer la conversación en ML antes
   de enviar), el comprador volvió a escribir, o la conversación se marcó resuelta.
5. Mercado Libre bloqueó la conversación (reclamo abierto, venta cancelada): no se envía y queda el motivo.
6. No se pudo leer la conversación en Mercado Libre: no se envía (fallida), sin reintentos.
7. Se alcanzó el tope de 50 del día.
8. Es una pregunta o una compra: no las toca esta spec.

---

### User Story 4 - Ver cómo viene (Priority: P2)

El informe del bot (`mensajeria:bot-informe`) suma la línea "Post-venta automática" (enviadas, no hizo falta, por
tope, fallidas y cuántos compradores volvieron a escribir en 24 h, con el detalle por caso de las enviadas), y el
informe diario de las 6:30 guarda el resultado de cada caso para mostrarlo en la configuración.

**Acceptance Scenarios**:

1. **Given** respuestas automáticas de post-venta, **When** corre el informe, **Then** aparece la línea con los
   conteos, separada de la de preguntas.
2. **Given** el informe completo con juez, **When** termina, **Then** queda guardado el resultado de cada caso
   atendible (medidas, buenas, proporción, si cumple) y la configuración lo muestra.

### Edge Cases

- Factura con varias ventas en el pack: sólo sale si están todas facturadas (regla de la 127); si no, sale el texto
  de las 48 h.
- La factura cambió entre la sugerencia y el envío (nota de crédito): el envío lo rechaza (control de la 127) y queda
  fallida con el motivo.
- Dos trabajos sobre la misma sugerencia: uno solo gana (cambio de estado condicionado) y el candado por conversación
  evita dos envíos.
- "¿Cuándo llega?" con el envío entregado o sin datos: ya hoy queda para una persona (no hay texto) → no sale.
- Instalación de algo que no es botiquín o entrega con envío desconocido: ya hoy van a una persona → no sale.
- Prender un caso con texto "a confirmar" (entrega, instalación): se permite; la etiqueta queda a la vista.
- Apagar el general no pide confirmación y frena lo programado que todavía no salió.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: La configuración del bot MUST tener un interruptor general "Responder sola la post-venta" y uno por cada
  caso atendible, todos apagados al llegar. Sólo administradores; queda quién y cuándo cambió cada uno.
- **FR-002**: Prender el general MUST pedir confirmación en un modal; apagarlo o cambiar un caso no.
- **FR-003**: Al lado de cada caso MUST verse el resultado del último informe guardado frente al criterio
  (≥ 15 medidas, ≥ 95 % buenas, 0 descartadas), o que no hay informe; si no cumple, advierte pero deja prender.
- **FR-004**: Con el bot, el general y el caso prendidos, toda sugerencia de post-venta lista, con texto, del bot (no
  pedida a mano), con confianza ≥ 0,8 (salvo la factura aprobada después, que no pasa por la IA) y creada después de
  prender el general y el caso MUST programarse para salir sola apenas está.
- **FR-005**: Justo antes de enviar MUST volver a comprobar todo lo de FR-004 y además: que siga vigente y sin
  respuesta, que la conversación no esté resuelta, que el último mensaje (después de volver a leer la conversación en
  Mercado Libre) siga siendo el del comprador que la originó (para la factura aprobada después: que la gestión
  "Factura pedida" siga abierta), y el tope diario. Si algo falla, MUST quedar como sugerencia con el motivo, sin
  reintentos.
- **FR-006**: El envío MUST pasar por el circuito normal (candado por conversación, control de bloqueo de Mercado
  Libre, controles de factura de la 127), sin usuario y marcado como automático. Con factura, MUST ir adjunta y
  resolver la gestión "Factura pedida".
- **FR-007**: Cada sugerencia MUST resolverse una sola vez (programada → enviada / no hizo falta / tope / fallida).
- **FR-008**: El tope de post-venta MUST ser de 50 por día (hora de Argentina) y contarse aparte del de preguntas.
- **FR-009**: Nada de esto MUST tocar preguntas, compras, la respuesta fuera de horario ni los casos "lo ve una
  persona".
- **FR-010**: Las respuestas automáticas MUST verse en la bandeja como "Respuesta automática del bot" y no generar
  campanita ni toasts.
- **FR-011**: El informe MUST sumar la línea de post-venta automática y el informe completo con juez MUST guardar el
  resultado por caso; lo enviado solo no cuenta como "buena" en la tabla de casos (tampoco en preguntas).
- **FR-012**: Los logs MUST NOT llevar textos de compradores.

### Key Entities

- **Configuración del bot**: suma el interruptor general (con quién/cuándo) y los casos prendidos (cada uno con
  quién/cuándo), y el resultado por caso del último informe.
- **Sugerencia**: reutiliza el estado de respuesta automática de la spec 133 (programada, enviada, no hizo falta,
  tope, fallida, con fecha y motivo).

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Con un caso prendido, la respuesta sale en menos de 2 minutos desde el último mensaje del comprador
  (el minuto de espera del bot más el envío).
- **SC-002**: 0 envíos con el general o el caso apagados, a una conversación bloqueada, ya contestada (también desde la
  app de ML) o con el comprador escribiendo de nuevo: un test por exclusión.
- **SC-003**: 0 envíos duplicados de la misma sugerencia.
- **SC-004**: Un administrador prende o apaga cualquier interruptor en menos de 10 segundos, sin recargar la página.

## Assumptions

- Mercado Libre acepta mensajes post-venta del vendedor sin que medie una persona (lo mismo que hoy desde el CRM).
- Sigue vigente la regla del motor "una persona contestó en las últimas 24 h → no interviene".
- Los textos del catálogo siguen siendo fijos y aprobados; esta spec no los cambia.
- Fuera de alcance: mandar solo los casos "lo ve una persona", mensajes de reclamos (spec 134) y compras.
