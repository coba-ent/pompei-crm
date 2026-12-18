# Feature Specification: Bot ML — modo automático general

**Feature Branch**: `132-modo-automatico-bot-ml`

**Created**: 2026-12-18

**Status**: Lista para implementar

**Input**: User description: "van a quedar varios switches distintos de distintas funciones automáticas. Yo no
quería esto. Yo lo que quiero es que quede bien diferenciado lo que va a pasar cuando se active el modo
automático, y el modo automático va a ser un modo general que hace que responda todo. No quiero un modo
automático para esto, después un modo automático para otra cosa." Y después: "sí, arrancá la 132 con tus
recomendaciones".

## Contexto

Hoy el bot de Mercado Libre tiene un solo encendido. Encendido, **sólo sugiere**: lee cada conversación,
reconoce el caso y propone un texto, y una persona aprieta enviar (specs 126, 127 y 128). El catálogo de casos ya
marca algunos como "automático" (pide factura, indicaciones de entrega, producto dañado), pero hoy también quedan
como sugerencia. El plan del 14/12/2026 era pasarlos a automático **caso por caso**.

La spec 131 (en producción desde el 18/12/2026, apagada) agregó la respuesta fuera de horario **con su propio
interruptor**. El usuario no quiere eso: quiere **una sola llave**, el modo automático general, y ver con claridad
qué empieza a salir solo cuando la activa.

**Esta spec reemplaza el plan "caso por caso"** por un modo general, y saca el interruptor propio de la 131.

**Vocabulario**:
- *Modo del bot*: Apagado, Sugerencias o Automático. Uno solo para todo el bot.
- *Respuesta automática*: un mensaje que el bot manda a Mercado Libre sin que una persona apriete enviar.
- *Lo que sale solo*: la lista fija de situaciones en que, con el modo Automático, el bot manda la respuesta.

## Clarifications

### Session 2026-12-18

El usuario aceptó las tres recomendaciones que se le propusieron:

- Q: ¿Qué sale solo en el modo automático? → A: lo que el bot resuelve con seguridad: los casos post-venta marcados
  "automático" en el catálogo (pide factura —con la factura adjunta si ya está hecha—, indicaciones de entrega,
  producto dañado), las preguntas de publicaciones en las que encontró la respuesta, y la respuesta fuera de
  horario de la spec 131. Los casos marcados "sugerencia" (¿cuándo llega?, instalación, embalaje extra) siguen
  esperando a una persona. Lo que es para una persona (reclamos, riesgo, etc.) nunca sale solo.
- Q: ¿Activar el modo automático exige antes un buen resultado en el informe? → A: no, sólo advierte. Al elegir
  Automático, la pantalla muestra el último resultado del informe frente al criterio (≥ 15 decisiones medidas y
  ≥ 95 % buenas) y avisa si no se cumple, pero deja activarlo.
- Q: ¿Quién cambia el modo? → A: sólo administradores, como el resto de la configuración del bot.

Decisiones derivadas (valores por defecto razonables, sin consulta):

- El modo automático contesta **a cualquier hora**: en horario también. La respuesta fuera de horario sigue
  saliendo sólo fuera de horario, como define la 131.
- En el modo **Sugerencias**, la respuesta fuera de horario sigue en modo prueba: anota "habría salido". Así el
  estudio de la 131 sigue funcionando sin un interruptor propio.
- Las conversaciones que ya tenían sugerencia antes de activar el modo automático **no** se mandan solas: el modo
  vale para lo que llega desde que se activa.
- Tope de seguridad: como máximo **100 respuestas automáticas por día** en total (configurable en el servidor),
  además del tope propio de 30 de la respuesta fuera de horario. Pasado el tope, queda como sugerencia.
- En la bandeja, todo mensaje que mandó el bot solo se ve con la etiqueta **"Respuesta automática del bot"**
  (también el de fuera de horario, que hasta ahora decía "Respuesta automática fuera de horario").
- Las respuestas automáticas no avisan en la campanita ni con toasts: se ven en la bandeja y en el informe.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Una sola llave para el bot (Priority: P1)

En la configuración del bot, la persona encargada elige el modo: Apagado, Sugerencias o Automático. Al lado ve
**la lista de lo que sale solo** con el modo Automático y lo que sigue siempre en manos de una persona. Ningún otro
interruptor de la pantalla hace que el bot mande algo solo.

**Why this priority**: es lo que pidió el usuario.

**Independent Test**: abrir la configuración, ver el selector y la lista, cambiar de Sugerencias a Automático (con
la confirmación) y de vuelta, sin recargar la página.

**Acceptance Scenarios**:

1. **Given** la configuración del bot, **When** se abre, **Then** muestra el selector con el modo actual y la
   lista "Con el modo automático, el bot contesta solo:" con cada situación, y la lista de lo que sigue en manos
   de una persona.
2. **Given** el modo Sugerencias, **When** se elige Automático, **Then** se abre una confirmación con la misma
   lista y el estado del último informe del bot; recién al confirmar queda activado.
3. **Given** el último informe por debajo del criterio, o sin informe, **When** se elige Automático, **Then** la
   confirmación lo advierte con los números, pero deja activar.
4. **Given** el modo Automático, **When** se elige Sugerencias o Apagado, **Then** cambia sin confirmación y
   desde ese momento no sale nada solo, tampoco lo que estaba por salir.
5. **Given** la tarjeta de la respuesta fuera de horario, **When** se abre, **Then** no tiene interruptor propio y
   dice que sale sólo con el modo automático.
6. **Given** un usuario que no es administrador, **When** intenta cambiar el modo, **Then** no puede.
7. **Given** que falta la clave de la IA en el servidor, **When** se elige Sugerencias o Automático, **Then** se
   rechaza con el motivo, como hoy al encender el bot.

---

### User Story 2 - Que conteste solo lo que corresponde (Priority: P1)

Con el modo Automático, cuando el bot tiene lista una respuesta de lo que sale solo, la manda a Mercado Libre sin
esperar a una persona, y en la bandeja se ve como respuesta automática del bot.

**Why this priority**: es el objetivo del modo.

**Independent Test**: con Mercado Libre y la IA simulados y el modo Automático, recibir un pedido de factura y una
pregunta con respuesta encontrada, y comprobar que salen solas una vez cada una.

**Acceptance Scenarios**:

1. **Given** el modo Automático, **When** un comprador pide la factura, **Then** sale solo el texto aprobado (con
   la factura adjunta si ya está hecha) y la gestión "Factura pedida" queda abierta como hoy.
2. **Given** el modo Automático, **When** un comprador manda indicaciones de entrega con un envío conocido o
   avisa que el producto llegó dañado, **Then** sale solo el texto aprobado del caso.
3. **Given** el modo Automático, **When** el bot encuentra la respuesta a una pregunta de una publicación,
   **Then** sale sola, si en ese momento la pregunta sigue sin respuesta en Mercado Libre.
4. **Given** el modo Automático, **When** la factura pedida se aprueba después (spec 127), **Then** sale sola la
   factura adjunta.
5. **Given** el modo Automático y fuera de horario, **When** el bot no encontró la respuesta a una pregunta,
   **Then** sale la respuesta fuera de horario con las reglas de la spec 131.
6. **Given** que salió una respuesta automática, **When** se abre la conversación, **Then** el mensaje se ve con la
   etiqueta "Respuesta automática del bot" y la conversación queda respondida.

---

### User Story 3 - Que nunca conteste solo lo que no corresponde (Priority: P1)

**Why this priority**: una respuesta automática equivocada no se puede borrar en Mercado Libre, y en una pregunta
gasta la única respuesta.

**Independent Test**: simular cada caso excluido con el modo Automático y comprobar que no se llama a Mercado
Libre para responder.

**Acceptance Scenarios**:

1. **Given** el modo Automático, **When** el caso es "¿cuándo llega?", instalación o embalaje extra, **Then**
   queda como sugerencia, como hoy.
2. **Given** el modo Automático, **When** el caso es para una persona (reclamo, riesgo, producto equivocado,
   etc.) o el bot no reconoció el caso, **Then** no sale nada solo.
3. **Given** el modo Sugerencias o Apagado, **When** se da cualquier caso, **Then** no sale nada solo.
4. **Given** el modo Automático, **When** una persona pidió la sugerencia a mano, **Then** no sale sola: la
   persona está en la conversación.
5. **Given** el modo Automático, **When** entre que el bot preparó la respuesta y el envío el comprador escribió
   otra cosa, una persona contestó, la conversación se marcó resuelta, o la sugerencia se descartó o se
   reemplazó, **Then** no sale.
6. **Given** que ya salieron 100 respuestas automáticas en el día, **When** se da otro caso, **Then** queda como
   sugerencia y el motivo queda anotado.
7. **Given** una conversación de una compra de Pompei (Pompei comprador), **When** llega un mensaje, **Then** no
   sale nada solo, en ningún modo.
8. **Given** el modo Automático, **When** Mercado Libre rechaza el envío, **Then** no se reintenta y la
   sugerencia queda a la vista para que la mande una persona.

---

### User Story 4 - Medir lo que salió solo (Priority: P2)

El informe del bot muestra cuántas respuestas salieron solas, por caso, cuántas no salieron (y por qué) y cuántos
compradores escribieron de nuevo dentro de las 24 horas siguientes.

**Why this priority**: con el modo activado ya no hay una persona que revise antes; hay que ver después.

**Independent Test**: correr el informe sobre casos simulados de cada resultado.

**Acceptance Scenarios**:

1. **Given** un período con respuestas automáticas, **When** se corre el informe, **Then** muestra una línea por
   caso con enviadas, no hizo falta, por tope y fallidas, y cuántos compradores volvieron a escribir en 24 horas.
2. **Given** que se corre el informe completo, **When** termina, **Then** el resultado frente al criterio queda
   guardado para mostrarlo en la confirmación del modo automático.

### Edge Cases

- **Se cambia de modo con respuestas en camino**: cada envío vuelve a mirar el modo justo antes de mandar. Si ya
  no es Automático, no sale y la sugerencia queda a la vista.
- **La sugerencia era anterior a la activación**: no sale sola.
- **Mercado Libre informa la pregunta como ya respondida** (por ejemplo, por otra herramienta que contesta en la
  cuenta): no sale.
- **No se puede consultar la pregunta en Mercado Libre**: no sale; queda como sugerencia.
- **Dos mensajes seguidos del comprador**: el bot ya arma una sola respuesta por tanda (spec 126); sale como
  máximo una respuesta automática por sugerencia.
- **Producto dañado sin foto**: sale la variante aprobada que pide la foto.
- **Pregunta con respuesta encontrada fuera de horario**: sale la respuesta encontrada, no la de fuera de horario.
- **Bot apagado con gestiones abiertas**: las gestiones siguen a la vista, como hoy.
- **Falla la IA**: no hay sugerencia, no sale nada (como hoy).

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: El bot MUST tener un único modo: Apagado, Sugerencias o Automático. MUST NOT existir otro
  interruptor que haga que el bot mande algo solo.
- **FR-002**: Con el modo Automático, el sistema MUST mandar solo, y sólo en estos casos ("lo que sale solo"):
  (a) post-venta con caso del catálogo marcado "automático" y texto listo (pide factura —con la factura adjunta
  si está—, indicaciones de entrega, producto dañado), incluida la factura aprobada después (spec 127);
  (b) pregunta de una publicación con respuesta encontrada; (c) la respuesta fuera de horario de la spec 131.
- **FR-003**: Antes de cada envío automático, el sistema MUST volver a comprobar: modo Automático; sugerencia
  vigente (ni descartada, ni reemplazada, ni usada); no pedida a mano; el último mensaje de la conversación sigue
  siendo el del comprador que originó la sugerencia (en la factura aprobada después, que nace cuando ya se
  contestó, en cambio: que esas facturas no se hayan mandado y que el comprador no haya escrito después); conversación no resuelta ni de una compra de Pompei; la
  sugerencia nació con el modo Automático ya activo; no se llegó al tope del día; y, en preguntas, que Mercado
  Libre la informa sin responder. Si algo no se cumple, no envía y anota el motivo.
- **FR-004**: El envío automático MUST usar el mismo circuito que el envío manual (mismo control de concurrencia,
  mismos adjuntos y límites), registrado sin usuario y marcado como automático.
- **FR-005**: Con el modo Sugerencias, el comportamiento MUST quedar igual que hoy, y la respuesta fuera de
  horario MUST anotar "habría salido" (modo prueba de la 131). Con el modo Apagado, como hoy con el bot apagado.
- **FR-006**: La pantalla de configuración MUST mostrar el selector de modo y la lista de lo que sale solo y de
  lo que siempre queda para una persona, armada a partir del catálogo de casos vigente.
- **FR-007**: Elegir Automático MUST pedir confirmación con esa lista y con el último resultado guardado del
  informe frente al criterio (≥ 15 medidas y ≥ 95 % buenas por caso que sale solo); si no cumple o no hay
  informe, advierte sin impedir.
- **FR-008**: Cambiar el modo MUST ser sólo para administradores, por AJAX con Toastr, sin recargar; MUST
  registrar quién y cuándo, y la pantalla MUST mostrarlo.
- **FR-009**: Elegir Sugerencias o Automático MUST exigir la clave de la IA, como hoy encender el bot.
- **FR-010**: La tarjeta de la respuesta fuera de horario MUST perder su interruptor y conservar horario, espera
  y texto.
- **FR-011**: El tope MUST ser 100 respuestas automáticas por día en total (configurable en el servidor); pasado
  el tope, la sugerencia queda a la vista para una persona.
- **FR-012**: Una falla de Mercado Libre en un envío automático MUST NOT reintentarse y MUST dejar la sugerencia a
  la vista para una persona.
- **FR-013**: En la bandeja, todo mensaje enviado solo por el bot MUST verse con la etiqueta "Respuesta automática
  del bot".
- **FR-014**: Las respuestas automáticas MUST NOT generar avisos en la campanita ni toasts, y MUST NOT cerrar
  gestiones (contestar no las cierra, como hoy).
  Única excepción, ya existente desde la spec 127: mandar la factura adjunta cierra la gestión "factura"
  (con `cerrada_por` vacío cuando la manda el bot).
- **FR-015**: El informe del bot MUST mostrar las respuestas automáticas por caso (enviadas, no hizo falta, por
  tope, fallidas) y cuántos compradores volvieron a escribir en 24 horas; y al correr completo MUST guardar el
  resultado frente al criterio.
- **FR-016**: Los registros técnicos MUST NOT contener textos de compradores.
- **FR-017**: Al desplegar, el modo MUST quedar como estaba: bot encendido = Sugerencias, apagado = Apagado. Nunca
  Automático sin que lo elija una persona.

### Key Entities

- **Configuración del bot** (ya existe): el encendido pasa a ser el modo (Apagado / Sugerencias / Automático), con
  quién y cuándo lo cambió, y el último resultado del informe frente al criterio. Pierde el interruptor de la
  respuesta fuera de horario.
- **Sugerencia** (ya existe): suma el resultado del envío automático (enviada, no hizo falta, tope, fallida), cuándo
  y el motivo.
- **Mensaje** (ya existe): ya distingue los enviados por el bot (spec 131).

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: 0 respuestas automáticas con el modo Sugerencias o Apagado, en casos fuera de "lo que sale solo", en
  sugerencias pedidas a mano o en compras de Pompei.
- **SC-002**: Como máximo una respuesta automática por sugerencia.
- **SC-003**: Con el modo Automático, el 95 % de las respuestas que salen solas llegan a Mercado Libre antes de
  los 3 minutos desde que el bot tuvo lista la sugerencia.
- **SC-004**: Cambiar de modo tiene efecto en el envío siguiente, sin esperar a un despliegue.
- **SC-005**: Desde la pantalla, la persona encargada puede decir qué va a salir solo antes de activar el modo,
  sin preguntarle a nadie.
- **SC-006**: Ningún costo de IA nuevo por enviar solo: se manda el texto que el bot ya tenía.

## Out of Scope

- Pasar a automático los casos marcados "sugerencia" o "persona", o elegir caso por caso qué sale solo.
- Que el bot redacte textos nuevos para post-venta (siguen siendo los textos fijos aprobados).
- Programar el modo por horario (por ejemplo, automático sólo de noche).
- Responder solo en la mensajería de una compra de Pompei.
- Cambiar los textos, el catálogo o el criterio del informe.

## Assumptions

- Lo que el bot hoy propone como texto listo en los casos automáticos es lo que Pompei mandaría: lo respalda el
  informe del 14–18/12/2026 (respuestas y derivaciones juzgadas buenas) y el examen del laboratorio.
- 100 respuestas automáticas por día alcanzan: la cuenta recibió 163 conversaciones entre el 14 y el 18/12/2026.
- La otra herramienta que ya contesta preguntas en la cuenta (hallazgo de la spec 126) puede seguir activa; el
  control de "sigue sin responder" evita respuestas dobles en preguntas.

## Dependencies

- Specs 124, 126, 127, 128, 130 y 131, en producción.
- Reemplaza el plan "automático caso por caso" del 14/12/2026 (spec 126, paso 5).
- Cambia la spec 131: su interruptor desaparece y su envío depende del modo Automático.
