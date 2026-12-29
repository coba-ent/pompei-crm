# Feature Specification: Reclamos que avanzan solos y bandeja simple (Preguntas · Post-venta · Reclamos)

**Feature Branch**: `136-reclamos-bot-bandeja-simple`

**Created**: 2026-12-29

**Status**: Lista para implementar

**Input**: User description: "sí, hacé el spec de reclamos con esas tres decisiones y también [...] los filtros son una
poronga, están medio ocultos y son muy complejos. Ellos solamente quieren dividir en tres filtros que van a ser
claramente los reclamos, preguntas y postventa. Tres filtros: en los tres botones que tenés de filtro hoy, usalos para
eso y no metas más filtros innecesarios. Y que sea todo un poco menos engorroso [...] hay mil cosas en cada
conversación y se pierden. Lo que quieren: algo más automático y más sólido. Que solamente haya que intervenir en lo
que no puede responder el bot, que eso aparezca como derivado, que figure como que hay que responderlo, y todo lo que
pueda responder, lo responda."

## Contexto

La spec 134 trajo los reclamos de Mercado Libre al CRM (ver, contestar, alertar) y dejó al bot afuera y sin acciones
que muevan plata. Pompei siente que "sólo se ven", no se resuelven. La investigación del 29/12/2026 (producción,
sólo lectura, 45 reclamos de 90 días sin contar cancelaciones) mostró:

- **37 de 45 llegaron sin ningún mensaje previo** en la conversación: el comprador entra por "Mis compras → Tengo un
  problema", que en Argentina le ofrece devolver o reclamar. Esa "IA de Mercado Libre" no pasa por la mensajería
  (0 mensajes del agente de ML; según la documentación el agente de mensajería opera sólo en Brasil y Chile) y la API
  no muestra nada hasta que el reclamo existe. **La palanca es reaccionar en minutos cuando se abre.**
- **23 de 45 escalaron a mediación** y 6 se reabrieron; sólo 5 se resolvieron a favor de Pompei.
- El ~40% es "Llegó bien pero no lo quiero" (arrepentimiento), que casi siempre termina en devolución. El resto:
  embalaje o producto dañado, "no cumple la publicación", otro producto, no recibido.
- **La zona ya está en el envío**: Flex (`self_service`) = CABA y Gran Buenos Aires con la cadetería de Pompei;
  Mercado Envíos (`xd_drop_off`, `fulfillment`, etc.) = interior. Local se cambia al toque con la cadetería; el
  interior sólo funciona con la devolución de Mercado Libre. El bot no necesita pedir la dirección (el texto actual de
  "dañado" la pide).

Además, la bandeja (specs 124–135) acumuló capas: botones Todas/Pendientes/Respondidas, un botón "Filtros" escondido
con tipo y gestión, sugerencias, "lo que había encontrado el bot", gestiones, avisos. Con las respuestas automáticas
ya prendidas (preguntas desde el 20/12; post-venta factura, ¿cuándo llega? y dañado desde el 29/12), Pompei quiere
ver **sólo lo que le toca**.

**Vocabulario**:
- *Para responder*: algo que necesita a una persona (el bot no lo contestó o no puede).
- *Derivada*: conversación que el bot no respondió, con el motivo a la vista ("Lo ve una persona: cambio de modelo",
  "El bot no estaba seguro", "Este caso no sale solo", "Mercado Libre rechazó el envío"…).
- *Zona*: *Flex* (envío propio de Pompei, CABA y GBA) o *Mercado Envíos* (todo lo demás), según el envío de la venta.
- *Acción de plata*: aceptar la devolución (etiqueta), reembolso parcial, devolver el dinero, revisar la devolución.

## Clarifications

### Session 2026-12-29

Preguntas hechas al usuario antes de arrancar (respondió "sí" a las recomendaciones):

- Q: ¿El bot manda solo el primer mensaje del reclamo, sin acciones de plata? → A: **Sí.**
- Q: ¿La regla por zona: Flex se cambia con la cadetería y Mercado Envíos va por la devolución de Mercado Libre? → A:
  **Sí**, sin excepciones conocidas.
- Q: ¿Devoluciones y reembolsos los ejecuta el bot o una persona? → A: **El bot propone y una persona aprueba con un
  clic.** Nada de plata sale solo.
- Pedido agregado: la bandeja con **tres botones —Preguntas, Post-venta, Reclamos— en lugar de los tres de estado**,
  sin más filtros; cada conversación menos cargada; que sólo haya que intervenir en lo derivado.

Decisiones derivadas (valores por defecto razonables, sin consulta):

- **Los botones de estado y el botón "Filtros" desaparecen.** Queda el buscador (no es un filtro: busca dentro de la
  pestaña elegida). Las compras de Pompei a vendedores van en Post-venta, con su etiqueta.
- En cada pestaña va **primero lo "Para responder"** y después el resto, siempre lo más reciente primero dentro de
  cada grupo. Cada botón muestra cuántos hay para responder.
- Al entrar se abre la primera pestaña con algo para responder, en el orden Reclamos → Post-venta → Preguntas; si no
  hay nada, Preguntas. No se recuerda entre visitas (como la spec 129).
- **Un único estado por fila**: Para responder · El bot está respondiendo · Respondió el bot · Respondida · Resuelta ·
  (y los de bloqueo de ML ya existentes: Reclamo abierto, En mediación, Venta cancelada…). Una conversación bloqueada
  por un reclamo no cuenta en Post-venta: su trabajo está en la pestaña Reclamos.
- **Los "gracias" se resuelven solos**: si el bot decide que no hace falta responder (cierre, agradecimiento) y la
  respuesta automática del área está prendida, la conversación pasa a *Resuelta por el bot*. Si vuelve a escribir,
  vuelve a pendiente (spec 130). Lo anotado (cambio, factura…) no se cierra solo.
- **La pestaña Reclamos lista reclamos, no conversaciones** (37 de 45 no tienen conversación). Las cancelaciones del
  comprador siguen ocultas y sin contar. Muestra abiertos y los cerrados de 90 días; al elegir uno, la ficha completa
  ocupa el panel derecho. La pantalla "Reclamos de Mercado Libre" (DataTable, spec 134) sigue como historial.
- **Primer mensaje del bot en el reclamo**: llega **apagado**, con su propio interruptor en la pestaña del bot (regla
  de la casa: lo automático nuevo llega apagado). Sólo en etapa "entre las partes", sólo si Mercado Libre habilita
  escribirle al comprador, una vez por reclamo, si Pompei todavía no escribió, sólo para reclamos abiertos desde que
  se prendió, tope 30 por día. El texto sale de un mapa fijo motivo × zona (sin IA): lo que no encaja queda para
  responder.
- **Textos nuevos** (ver FR-020 y FR-030): quedan en la configuración del bot; el usuario los aprueba al revisar la spec.
  El caso "dañado" de post-venta deja de pedir la dirección y usa la zona.
- **Acciones de plata**: sólo las que Mercado Libre ofrece en ese momento para ese reclamo; confirmación en un modal
  que dice la consecuencia; antes de ejecutar se relee el reclamo; queda quién y cuándo. **Permiso nuevo**
  "Resolver reclamos de Mercado Libre (aceptar devoluciones y devolver dinero)"; los administradores lo tienen, el
  resto se asigna desde Roles.
- **Avisos de Mercado Libre**: el CRM acepta las notificaciones `claims` y `claims_actions` y relee ese reclamo en el
  momento. Tildarlas en la aplicación de Mercado Libre lo hace el usuario (paso del quickstart). La consulta cada 10
  minutos queda de respaldo.
- Fuera de alcance: reingreso automático del stock al volver la devolución; el cambio directo por la API de ML (hoy
  sólo Full, "próximamente" cross docking); que el bot escriba en mediación; prender más casos de post-venta (lo hace
  el usuario desde la configuración).

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Bandeja con tres pestañas y sólo lo que me toca arriba (Priority: P1)

Tania entra a Mensajería y ve tres botones: **Preguntas (2) · Post-venta (1) · Reclamos (1)**. Se abre Reclamos porque
hay uno esperando. Arriba de cada lista está lo "Para responder", con el motivo por el que el bot lo derivó; abajo, lo
que ya contestó el bot o una persona. No hay más filtros.

**Why this priority**: es el pedido explícito; hoy lo importante se pierde.

**Independent Test**: con conversaciones y reclamos de todos los estados, cada pestaña muestra sólo lo suyo, en el
orden pedido, con el número correcto, y el buscador busca dentro de la pestaña.

**Acceptance Scenarios**:

1. **Given** preguntas, post-ventas, compras y reclamos, **When** entra, **Then** ve tres botones con su número de
   "para responder" y la pestaña que se abre sigue el orden Reclamos → Post-venta → Preguntas (o Preguntas si no hay
   nada).
2. **Given** la pestaña Post-venta, **When** hay una derivada y una que respondió el bot, **Then** la derivada va
   primero con "Para responder" y su motivo, y la otra dice "Respondió el bot".
3. **Given** una conversación de post-venta bloqueada por un reclamo, **When** mira Post-venta, **Then** aparece con
   "Reclamo abierto" pero no suma al número; el reclamo suma en Reclamos.
4. **Given** el buscador con "mampara" en la pestaña Preguntas, **When** busca, **Then** sólo trae preguntas.
5. **Given** la pantalla, **When** se busca el botón "Filtros" o Todas/Pendientes/Respondidas, **Then** ya no existen.
6. **Given** el celular, **When** entra, **Then** ve los tres botones arriba de la lista y funciona como hoy (lista →
   chat a pantalla completa).

---

### User Story 2 - Cada conversación muestra una sola cosa para hacer (Priority: P1)

Al abrir una conversación derivada, debajo de los mensajes hay **un único recuadro**: por qué el bot no la contestó,
su propuesta si la tiene (un clic para usarla) y el cuadro para escribir. Si el bot ya respondió, no hay recuadro del
bot: sólo los mensajes. Lo anotado (factura pedida, cambio…) es una línea de etiquetas.

**Why this priority**: "hay mil cosas en cada conversación y se pierden".

**Independent Test**: en una conversación respondida por el bot no aparece ningún bloque del bot; en una derivada
aparece uno solo con el motivo.

**Acceptance Scenarios**:

1. **Given** una conversación que respondió el bot, **When** se abre, **Then** se ven los mensajes (el del bot con
   "Respuesta automática del bot") y nada más del bot.
2. **Given** una derivada con propuesta, **When** se abre, **Then** un único recuadro dice el motivo y la propuesta,
   con "Usar esta respuesta" que la pone en el cuadro.
3. **Given** una derivada sin propuesta, **When** se abre, **Then** el recuadro dice el motivo y "Pedir sugerencia".
4. **Given** lo anotado, **When** se abre, **Then** se ve como etiquetas en una línea; el detalle se despliega.
5. **Given** una post-venta, **When** se abre, **Then** el subtítulo dice la zona ("Córdoba · Mercado Envíos" o
   "Palermo · Flex").

---

### User Story 3 - El bot cierra solo los "gracias" (Priority: P2)

El comprador escribe "muchas gracias!" después de la respuesta del bot. El bot entiende que no hace falta contestar y,
con la respuesta automática del área prendida, la marca *Resuelta por el bot*. No aparece para responder.

**Why this priority**: hoy cada "gracias" queda pendiente y alguien tiene que tocar Resolver.

**Independent Test**: un mensaje que el bot clasifica como "no hace falta responder" deja la conversación resuelta,
sin usuario, sin escribir nada en ML.

**Acceptance Scenarios**:

1. **Given** post-venta automática prendida, **When** llega un "gracias" y el bot decide sin acción, **Then** la
   conversación queda resuelta "por el bot" y no le manda nada al comprador.
2. **Given** la conversación tenía un cambio anotado, **When** se resuelve sola, **Then** el cambio sigue anotado.
3. **Given** el comprador vuelve a escribir, **When** llega el mensaje, **Then** vuelve a pendiente (spec 130).
4. **Given** la respuesta automática del área apagada, **When** llega un "gracias", **Then** queda como hoy.

---

### User Story 4 - El bot hace el primer contacto en un reclamo nuevo (Priority: P1)

Se abre un reclamo "El embalaje estaba dañado" de una venta Flex. A los pocos minutos el bot le escribe al comprador
dentro del reclamo: "Lamentamos que haya llegado así. Te lo cambiamos sin que tengas que despacharlo: coordinamos con
nuestra cadetería… ¿Nos mandás una foto…?". En la ficha se ve "Primer contacto del bot".

**Why this priority**: más de la mitad de los reclamos llegan a mediación; responder rápido es lo que lo evita.

**Independent Test**: con ML simulado, un reclamo nuevo de cada grupo de motivo y zona recibe un único mensaje con el
texto que corresponde; los que no encajan no reciben nada y quedan para responder.

**Acceptance Scenarios**:

1. **Given** el interruptor prendido y un reclamo nuevo de un motivo conocido en etapa "entre las partes", **When** se
   sincroniza, **Then** el bot manda un mensaje al comprador con el texto del motivo y la zona, una sola vez.
2. **Given** un motivo que no está en el mapa, **When** llega, **Then** no se manda nada y queda "Para responder".
3. **Given** que Pompei ya escribió en el reclamo, o está en mediación, o ML no habilita escribirle al comprador, o es
   una cancelación, **When** se evalúa, **Then** no sale.
4. **Given** el interruptor apagado o el bot apagado, o el reclamo es anterior a prenderlo, **When** se evalúa,
   **Then** no sale.
5. **Given** 30 primeros contactos en el día, **When** llega otro, **Then** no sale (tope) y queda para responder.
6. **Given** que Mercado Libre rechaza el envío, **When** falla, **Then** queda anotado como fallido, sin reintentos,
   y para responder.

---

### User Story 5 - El bot propone la solución y una persona la aprueba con un clic (Priority: P1)

En la ficha de un reclamo de arrepentimiento, el bot propone **"Aceptar la devolución"**. Tania toca, ve en el modal
"Mercado Libre le genera la etiqueta al comprador; cuando el producto llega, le devuelve el dinero", confirma y listo.
En uno de embalaje dañado el bot propone además **"Ofrecer un reembolso parcial del 20%"** con los porcentajes que
ofrece Mercado Libre.

**Why this priority**: es lo que convierte "ver" en "resolver".

**Independent Test**: con ML simulado, cada acción disponible ejecuta la llamada correcta una vez, sólo con permiso,
sólo si ML la sigue ofreciendo, y queda registrada.

**Acceptance Scenarios**:

1. **Given** un reclamo con `allow_return` disponible, **When** confirma "Aceptar la devolución", **Then** se pide la
   devolución en ML, se relee el reclamo y queda quién y cuándo.
2. **Given** `allow_partial_refund`, **When** abre "Ofrecer reembolso parcial", **Then** elige entre los porcentajes que
   devuelve ML y al confirmar se ofrece.
3. **Given** `refund`, **When** confirma "Devolver el dinero", **Then** el modal advierte que el comprador se queda
   con el producto y que no se puede deshacer; al confirmar se ejecuta.
4. **Given** que ML ya no ofrece la acción al momento de ejecutar, **When** confirma, **Then** no se ejecuta y avisa.
5. **Given** un usuario sin el permiso nuevo, **When** abre la ficha, **Then** ve la propuesta pero no los botones, y
   el servidor rechaza con 403.
6. **Given** un doble clic, **When** se ejecuta, **Then** se manda una sola vez.

---

### User Story 6 - Revisar la devolución cuando vuelve (Priority: P2)

El producto devuelto llegó. El reclamo aparece "Para responder: revisá la devolución". Tania toca **"Llegó bien"** o
**"Llegó con un problema"** (motivo de la lista de ML, mensaje y fotos).

**Why this priority**: es la única forma de pelear un caso y vence.

**Independent Test**: con ML simulado, cada opción manda la revisión correcta; con "dañado" u "otro producto" exige
fotos.

**Acceptance Scenarios**:

1. **Given** `return_review_ok` disponible, **When** confirma "Llegó bien", **Then** se manda la revisión OK.
2. **Given** `return_review_fail`, **When** elige "El producto llegó dañado", **Then** exige al menos una foto y un
   mensaje, sube las fotos y manda la revisión.
3. **Given** que ML no ofrece revisar, **When** abre la ficha, **Then** no aparecen los botones.

---

### User Story 7 - Los reclamos llegan al instante (Priority: P2)

Con las notificaciones `claims` tildadas en la aplicación de Mercado Libre, un reclamo nuevo o una acción del
comprador se relee en el momento (no a los 10 minutos), y el primer contacto del bot sale enseguida.

**Independent Test**: un POST del webhook con topic `claims` encola la relectura de ese reclamo y responde 200 rápido.

**Acceptance Scenarios**:

1. **Given** una notificación `claims` con un reclamo nuevo, **When** llega, **Then** se crea/actualiza el reclamo y
   se evalúa el primer contacto.
2. **Given** una notificación `claims_actions`, **When** llega, **Then** se relee ese reclamo.
3. **Given** una notificación de un reclamo de otra cuenta o malformada, **When** llega, **Then** se ignora con 200.

---

### User Story 8 - Post-venta "dañado" por zona (Priority: P2)

Un comprador de Córdoba escribe "me llegó roto". El bot ya sabe que es Mercado Envíos y responde, sin pedir la
dirección, cómo iniciar la devolución desde la compra; si es Flex, ofrece el cambio con la cadetería.

**Independent Test**: el texto del caso "dañado" elegido depende de la zona; sin zona conocida va el texto general sin
pedir dirección.

**Acceptance Scenarios**:

1. **Given** venta Flex, **When** el bot responde "dañado", **Then** usa el texto Flex.
2. **Given** venta Mercado Envíos, **When** responde, **Then** usa el texto Mercado Envíos.
3. **Given** la zona no se pudo saber, **When** responde, **Then** usa el texto general (sin pedir dirección).

### Edge Cases

- Un carrito con varias ventas y envíos distintos: la zona es la del envío de la venta del reclamo/conversación; si
  hay dos zonas distintas, cuenta como "desconocida" (texto general, y el primer contacto del reclamo no sale).
- El reclamo cambia de etapa a mediación entre que se programa y se manda el primer contacto: se relee y no sale.
- Un reclamo reabierto (`recontact`): no hay primer contacto (ya hubo uno).
- Mercado Libre contesta 202/pending_review al mensaje: cuenta como enviado.
- La acción de plata falla en ML: se muestra el error en español, nada queda marcado como hecho.
- Una conversación con dos sugerencias vigentes (una lista y otra derivada a una persona): queda *Para responder*
  con el motivo de la derivada; nunca sale sola la otra mientras haya una derivada sin atender.
- El bot apagado: todo lo pendiente es "Para responder" con motivo "El bot está apagado".
- Una conversación resuelta por el bot que tenía una gestión abierta sigue mostrando la etiqueta de la gestión.
- La pestaña Reclamos con cero reclamos: mensaje vacío "No hay reclamos".

## Requirements *(mandatory)*

### Functional Requirements

**Bandeja**

- **FR-001**: La bandeja MUST mostrar tres botones —Preguntas, Post-venta, Reclamos— en el lugar de los actuales
  Todas/Pendientes/Respondidas, y MUST quitar el botón "Filtros" (tipo y gestión). El buscador se mantiene y busca
  sólo dentro de la pestaña elegida.
- **FR-002**: Cada botón MUST mostrar cuántos elementos hay "Para responder" en esa pestaña.
- **FR-003**: Preguntas = conversaciones tipo pregunta; Post-venta = post-venta y compras; Reclamos = reclamos
  visibles por defecto de la spec 134 (sin cancelaciones), abiertos y cerrados de los últimos 90 días.
- **FR-004**: En cada pestaña MUST ir primero lo "Para responder" y luego el resto, lo más reciente primero dentro de
  cada grupo.
- **FR-005**: Al entrar se abre la primera pestaña con algo para responder (Reclamos → Post-venta → Preguntas); si no
  hay, Preguntas. Abrir desde la campanita o desde el ícono de reclamos abre la pestaña que corresponde.
- **FR-006**: Cada fila MUST mostrar un único estado: *Para responder* (con el motivo corto de la derivación), *El
  bot está respondiendo*, *Respondió el bot*, *Respondida*, *Resuelta* (o *Resuelta por el bot*), o el de bloqueo de
  ML ya existente. Las etiquetas de gestiones siguen al lado.
- **FR-007**: Una conversación es *Para responder* si está pendiente, no está bloqueada por ML y no tiene una
  respuesta automática en camino (sugerencia generándose o automática programada). El motivo sale de la última
  sugerencia: caso de persona, confianza baja, caso o área sin respuesta automática, bot apagado, automática fallida o
  por tope, sin sugerencia.
- **FR-008**: Un reclamo es *Para responder* si "espera a Pompei" (spec 134). Su estado muestra además "Primer
  contacto del bot" si el bot ya escribió, o el paso pendiente ("Revisá la devolución", "Vence en 5 h" cuando hay una acción obligatoria con vencimiento,
  "Te toca responder").

**Conversación**

- **FR-010**: Con la conversación respondida (por el bot o una persona) o resuelta, el panel MUST NOT mostrar
  bloques del bot (sugerencias, "lo que había encontrado el bot").
- **FR-011**: Con la conversación *Para responder*, el panel MUST mostrar un único recuadro: motivo de la derivación,
  la propuesta del bot si la hay ("Usar esta respuesta") o "Pedir sugerencia", y el cuadro de respuesta.
- **FR-012**: Lo anotado (gestiones) MUST verse como una línea de etiquetas; el detalle y las acciones se despliegan.
- **FR-013**: El subtítulo de una post-venta MUST mostrar la zona: localidad · Flex o provincia · Mercado Envíos.
- **FR-014**: La zona MUST salir del envío de la venta en Mercado Libre y guardarse en la venta de ML para no
  consultarla cada vez; si no se puede saber, "desconocida".
- **FR-015**: Si el bot decide que el mensaje no necesita respuesta y la respuesta automática del área está prendida
  (preguntas: spec 133; post-venta: general de la spec 135), la conversación MUST pasar a *Resuelta por el bot* sin
  escribir en ML y sin cerrar las gestiones. Queda la marca de que la resolvió el bot.

**Primer contacto en reclamos**

- **FR-020**: Un interruptor nuevo "El bot hace el primer contacto en los reclamos" en Configuración → Bot de Mercado
  Libre, sólo administradores, apagado al llegar, con quién y cuándo, y una lista de los textos por grupo y zona
  editables. Textos iniciales (a aprobar):
  - *Arrepentimiento* (cualquier zona): "Hola, ¿cómo estás? Recibimos tu pedido de devolución y ya lo estamos
    gestionando. Cuando el producto nos llegue, Mercado Libre te devuelve el dinero. Cualquier duda, escribinos por
    acá."
  - *Dañado o embalaje dañado* — Flex: "Hola, lamentamos que haya llegado así. Te lo cambiamos sin que tengas que
    despacharlo: coordinamos con nuestra cadetería el retiro y la entrega del nuevo. ¿Nos mandás una foto del producto
    y del embalaje, y qué día y horario te queda bien?" — Mercado Envíos: "Hola, lamentamos que haya llegado así.
    ¿Nos mandás una foto del producto y del embalaje? Con eso te damos la solución dentro de las 24 horas."
  - *Diferente / no cumple / no es original / otro producto* (cualquier zona): "Hola, lamentamos el inconveniente.
    ¿Nos mandás una foto del producto que recibiste y de la etiqueta de la caja? Lo revisamos y te damos una solución
    dentro de las 24 horas."
  - *No recibido* (cualquier zona): "Hola, estamos revisando el envío con el correo. Te escribimos por acá dentro de
    las 24 horas con la novedad."
- **FR-021**: El grupo MUST salir de un mapa fijo de motivos de Mercado Libre (`reason_id`) en la configuración, con
  respaldo por palabras del texto del motivo; lo que no encaja no tiene texto.
- **FR-022**: Sale sólo si: interruptor y bot encendidos; reclamo abierto creado en ML después de prenderlo; tipo
  mediación o devolución (nunca cancelaciones, Full o casos de ML); etapa entre las partes; ML ofrece
  `send_message_to_complainant`; no hay ningún mensaje de Pompei en el reclamo; el grupo tiene texto para esa zona
  (el texto "cualquier zona" vale con zona desconocida; el de dañado necesita zona conocida); no se alcanzó el tope
  de 30 por día; no salió antes para ese reclamo.
- **FR-023**: Antes de enviar MUST releer el reclamo en ML y volver a chequear todo. Un envío fallido no se
  reintenta. El mensaje queda en el reclamo marcado "del bot", sin usuario, y en el registro de operaciones.
- **FR-024**: La ficha del reclamo MUST mostrar "Primer contacto del bot" con fecha, o por qué no salió.

**Acciones de plata (propone el bot, aprueba una persona)**

- **FR-030**: La ficha MUST mostrar "Lo que propone el bot" según el grupo: arrepentimiento → Aceptar la devolución;
  dañado/embalaje → Ofrecer reembolso parcial y Aceptar la devolución; diferente/no cumple → Aceptar la devolución;
  más "Devolver el dinero" cuando ML lo ofrece. Sólo aparecen las acciones que ML ofrece ese momento al vendedor
  (`allow_return`/`allow_return_label`, `allow_partial_refund`, `refund`).
- **FR-031**: Cada acción MUST pedir confirmación en un modal con su consecuencia en palabras simples; el reembolso
  parcial muestra los porcentajes que devuelve ML para ese reclamo y el importe aproximado.
- **FR-032**: Al confirmar, el servidor MUST verificar el permiso nuevo, releer el reclamo, comprobar que la acción
  sigue disponible, ejecutarla una sola vez (candado por reclamo), releer y registrar quién, cuándo, qué y el
  resultado. Sin toasts falsos: el éxito se informa sólo si ML respondió bien.
- **FR-033**: Permiso nuevo `mensajeria.reclamos.resolver` ("Resolver reclamos de Mercado Libre: aceptar devoluciones,
  reembolsos y revisar devoluciones"). Administradores lo tienen; no se asigna a otros roles.
- **FR-034**: Revisión de la devolución: con `return_review_ok`/`return_review_fail` disponibles, la ficha MUST
  ofrecer "Llegó bien" y "Llegó con un problema" (motivos de ML, mensaje obligatorio, fotos JPG/PNG hasta 5 de 5 MB,
  obligatorias para "dañado" y "otro producto").
- **FR-035**: El bot nunca ejecuta una acción de plata solo.

**Avisos de Mercado Libre**

- **FR-040**: El webhook MUST aceptar los topics `claims` y `claims_actions`, responder 200 rápido y encolar la
  relectura de ese reclamo (crear si es nuevo), seguida de la evaluación del primer contacto.
- **FR-041**: La consulta cada 10 minutos sigue como respaldo; también evalúa el primer contacto.

**Post-venta**

- **FR-050**: El caso "dañado" MUST tener textos por zona (Flex, Mercado Envíos) y uno general; ninguno pide la
  dirección. Textos iniciales (a aprobar):
  - Flex: "Lamentamos mucho que el producto haya llegado así. Te lo cambiamos: coordinamos el retiro y la entrega del
    nuevo con nuestra cadetería. ¿Qué día y horario te queda bien?"
  - Mercado Envíos: "Lamentamos mucho que el producto haya llegado así. Para cambiarlo, iniciá la devolución desde
    tu compra en Mercado Libre (\"Tengo un problema\"): te dan la etiqueta para enviarlo sin costo. Si querés,
    mandanos una foto y lo vemos."
  - General: "Lamentamos mucho que el producto haya llegado así. Dentro de las 24 horas nos comunicamos con vos para
    resolverlo."
  - Se mantiene el agregado "Si podés, envianos también una foto del producto y del embalaje" cuando no mandó foto
    (salvo en Mercado Envíos, que ya la pide).

### Key Entities

- **Reclamo** (existente, `ml_reclamos`): suma grupo de motivo, zona, estado del primer contacto (enviado, fecha,
  motivo si no salió).
- **Acción sobre un reclamo** (nueva): reclamo, acción (aceptar devolución, reembolso parcial con %, devolver dinero,
  revisión OK, revisión con falla con motivo), quién, cuándo, resultado (ok/error con texto), respuesta de ML.
- **Venta de ML** (existente, `ml_ordenes`): suma logística del envío, provincia y localidad del comprador.
- **Configuración del bot** (existente): suma interruptor del primer contacto (quién/cuándo) y textos por grupo y zona.
- **Conversación** (existente): suma la marca "resuelta por el bot".

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: En la bandeja hay exactamente tres botones de pestaña y ningún otro filtro; lo "Para responder" de cada
  pestaña aparece arriba en el 100% de los casos.
- **SC-002**: Una conversación que respondió el bot no muestra ningún bloque del bot; una derivada muestra uno solo.
- **SC-003**: Con los avisos de ML tildados, el primer contacto del bot sale dentro de los 5 minutos de abierto el
  reclamo; sin avisos, dentro de los 15.
- **SC-004**: En los 60 días posteriores a prenderlo, menos de un tercio de los reclamos llegan a mediación (hoy 23
  de 45); se mide con el historial de reclamos.
- **SC-005**: Ninguna acción de plata se ejecuta sin una persona con permiso que la confirme (0 en el registro sin
  usuario).
- **SC-006**: Ningún "gracias" queda para responder con la respuesta automática del área prendida.

## Assumptions

- Sin informe de Contagram: diseño propio (regla vigente desde 19/09/2026).
- La zona Flex corresponde a `logistic_type = self_service`; lo demás es Mercado Envíos (confirmado con 45 reclamos).
- Los reclamos de devolución por arrepentimiento que ML ya generó con etiqueta igual reciben el primer contacto.
- Los textos de los mensajes de reclamo pueden tener hasta 2000 caracteres (spec 134); los de post-venta 350.
- Mercado Libre no cobra al vendedor por leer reclamos ni envíos; las llamadas extra (zona, relecturas) caben en los
  límites de la API.
