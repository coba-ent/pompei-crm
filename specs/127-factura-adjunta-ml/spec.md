# Feature Specification: Bot de Mercado Libre — factura adjunta en la sugerencia

**Feature Branch**: `127-factura-adjunta-ml`

**Created**: 2026-12-15

**Status**: Implementada y publicada (15/12/2026)

**Input**: User description: "si identifica que pidió una factura, automáticamente el mensaje sea: hola, acá
te enviamos la factura correspondiente a tu compra de Mercado Libre […] y te aparezca en la sugerencia el
mensaje con la factura adjunta. Esto a futuro lo va a hacer el bot."

## Contexto

La spec 126 reconoce el pedido de factura y sugiere "Ya solicitamos tu factura. En menos de 48 horas te la
dejamos por este medio". Después una persona tiene que buscar el PDF y adjuntarlo desde Mercado Libre, aunque
la factura ya esté hecha en el CRM.

Factura es el caso más frecuente (39 % de las conversaciones post-venta). De los 9 pedidos que había en la
bandeja el 15/12/2026, en 5 la factura ya estaba aprobada cuando la pidieron, y en 4 se aprobó después, entre
50 minutos y 22 horas más tarde. Hacen falta los dos momentos.

**Vocabulario**: *factura correcta* = la que se le puede mandar a ese comprador sin dudar (FR-002).
*Sugerencia posterior* = la que aparece cuando la factura se aprueba después de haberle contestado. *Gestión*,
*sugerencia* y *tanda*: ver spec 126.

## Clarifications

### Session 2026-12-15

Respondidas por el usuario:

- Q: ¿Qué pasa si la factura todavía no está hecha? → A: sale el mensaje actual de las 48 horas y, cuando
  ARCA la aprueba, aparece sola una segunda sugerencia con la factura adjunta.
- Q: ¿Con qué texto? → A: "Hola, ¿cómo estás? Te enviamos adjunta la factura correspondiente a tu compra de
  Mercado Libre. ¡Gracias!"

Decididas con el default más seguro:

- Q: ¿Cuándo no se adjunta aunque haya factura? → A: si tiene nota de crédito, si la letra o el CUIT no son
  los que pidió el comprador, o si la compra tiene varias ventas y falta facturar alguna. Se sugiere el texto
  actual y se avisa el motivo a la persona.
- Q: ¿Y si dice que la factura está mal? → A: lo ve una persona, sin texto.
- Q: ¿Se envía sola? → A: no. La aprieta una persona, igual que en la spec 126.
- Q: ¿Qué pasa con "Factura pedida" al enviarla? → A: se marca resuelta sola, a nombre de quien la envió. Es la
  única excepción a "contestar no cierra la gestión" (spec 126 FR-019), porque el pedido quedó cumplido.
- Q: ¿Por dónde viaja? → A: adjunta al mensaje, como la manda Pompei hoy.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Contestar con la factura ya adjunta (Priority: P1)

Un comprador pide la factura y ya está hecha. En la conversación aparece la sugerencia con el texto y la
factura adjunta. La persona la abre si quiere, aprieta "Usar sugerencia" y envía.

**Why this priority**: es lo que pidió el usuario y resuelve más de la mitad de los pedidos en dos clics.

**Independent Test**: con una venta de Mercado Libre con factura aprobada y la API simulada, recibir "me pasás
la factura?", comprobar que la sugerencia trae esa factura y que al enviar sale el mensaje con el PDF.

**Acceptance Scenarios**:

1. **Given** una venta con factura B aprobada, **When** el comprador escribe "¿me pasás la factura?", **Then** la
   sugerencia muestra el texto nuevo y la factura adjunta con su letra y número, sin haberse enviado nada.
2. **Given** esa sugerencia, **When** la persona toca la factura, **Then** la ve en la misma pantalla, idéntica a
   la que se ve desde la venta.
3. **Given** esa sugerencia, **When** la persona la usa y envía, **Then** el comprador recibe un solo mensaje con
   el texto y el PDF, y "Factura pedida" queda resuelta a nombre de esa persona.
4. **Given** la sugerencia en uso, **When** la persona quita la factura y envía, **Then** sale sólo el texto, la
   gestión sigue abierta y la respuesta cuenta como "con cambios".
5. **Given** una compra con dos ventas, las dos facturadas, **When** piden la factura, **Then** la sugerencia trae
   las dos y el texto en plural.

---

### User Story 2 - Mandarla cuando esté lista (Priority: P1)

Al comprador se le contestó que en menos de 48 horas iba a tener la factura. Cuando se factura la venta, la
conversación muestra sola una sugerencia con la factura adjunta para enviársela.

**Why this priority**: casi la mitad de los pedidos llega antes que la factura; sin esto la promesa depende de
que alguien se acuerde.

**Independent Test**: con un pedido contestado y su gestión abierta, aprobar la factura de la venta y comprobar
que aparece la sugerencia posterior, que se puede enviar y que la gestión se cierra.

**Acceptance Scenarios**:

1. **Given** una conversación respondida con "Factura pedida" abierta, **When** se aprueba la factura, **Then** en
   menos de 10 minutos aparece la sugerencia con la factura y la conversación se destaca en la bandeja.
2. **Given** esa sugerencia, **When** la persona la envía, **Then** sale aunque la conversación figure
   Respondida, y la gestión queda resuelta.
3. **Given** un pedido **todavía sin contestar** con el texto de las 48 horas, **When** se aprueba la factura,
   **Then** esa sugerencia se reemplaza por la que trae la factura.
4. **Given** que alguien ya mandó un adjunto desde la app de Mercado Libre o marcó la gestión resuelta, **When** se
   aprueba la factura, **Then** no aparece la sugerencia; con la gestión abierta, se avisa que ya se mandó un adjunto.
5. **Given** gestiones de factura abiertas antes de esta mejora, con la factura ya hecha, **When** se publica,
   **Then** también reciben su sugerencia.

---

### User Story 3 - Nunca mandar una factura equivocada (Priority: P1)

La factura existe pero no es la que pidió el comprador. El bot no la adjunta y explica por qué.

**Why this priority**: mandar la factura de otro, o una que hay que rehacer, es peor que tardar.

**Independent Test**: para cada motivo de FR-002, comprobar que la sugerencia no trae adjunto y muestra el motivo.

**Acceptance Scenarios**:

1. **Given** una venta con factura B, **When** piden "factura A", **Then** no hay adjunto, el texto es el de las 48
   horas y se avisa "La venta tiene factura B y el comprador pide A".
2. **Given** una factura a nombre de un CUIT, **When** el comprador escribe otro CUIT, **Then** no hay adjunto y se
   avisa.
3. **Given** "necesito la factura a nombre de mi esposa", **When** se evalúa, **Then** no se interpreta como
   pedido de factura A.
4. **Given** una factura con nota de crédito, **When** la piden, **Then** no hay adjunto y se avisa.
5. **Given** "la factura está mal, es otro nombre", **When** se evalúa, **Then** lo ve una persona, sin texto.
6. **Given** un pedido de factura A ya contestado, **When** se aprueba una B, **Then** no aparece sugerencia y la
   gestión abierta muestra el motivo.
7. **Given** una sugerencia con factura a la vista, **When** antes de enviarla se le hace una nota de crédito,
   **Then** el envío se rechaza con el motivo y no sale nada.

---

### User Story 4 - Ver fotos y archivos en el chat (Priority: P2)

El comprador manda una foto del producto roto o un archivo. Se ve en el chat, sin ir a Mercado Libre. También se
ve lo que mandó Pompei, incluida la factura.

**Why this priority**: pedido del usuario al revisar la spec. En "producto dañado" (11 % de las conversaciones) la
foto es lo primero que hay que mirar; y permite comprobar qué factura se mandó.

**Independent Test**: recibir un mensaje con una foto y otro con un PDF, verlos en el chat, y comprobar que alguien
sin permiso no puede abrirlos.

**Acceptance Scenarios**:

1. **Given** un mensaje con una foto, **When** se abre la conversación, **Then** se ve en miniatura y se agranda al
   tocarla, sin salir de la pantalla.
2. **Given** un mensaje con un PDF, **When** se toca, **Then** se abre en el visor del sistema.
3. **Given** un archivo que el navegador no muestra (HEIC u otro), **When** se toca, **Then** se descarga.
4. **Given** una factura recién enviada desde la sugerencia, **When** se mira el chat, **Then** se ve como adjunto.
5. **Given** mensajes con adjunto anteriores a esta mejora, **When** se vuelve a importar el historial, **Then** sus
   adjuntos se pueden ver sin duplicar mensajes.
6. **Given** que Mercado Libre ya no tiene el archivo, **When** se abre, **Then** se avisa y el resto del chat sigue
   funcionando.

---

### Edge Cases

- **Mercado Libre no acepta el archivo**: no se envía nada, ni siquiera el texto; se muestra el error y lo
  escrito queda en el cuadro.
- **Subió el archivo pero falló el mensaje**: no queda como enviada; se puede reintentar sin duplicar.
- **Doble clic, o dos personas a la vez**: sale un solo mensaje.
- **La venta todavía no está en el CRM**: texto de las 48 horas; cuando haya venta y factura, aparece la
  sugerencia posterior.
- **Una factura que ya se envió y la vuelven a pedir**: no se ofrece de nuevo sola; queda la gestión y lo ve una
  persona.
- **La factura se aprueba y el comprador acaba de escribir otra cosa**: se ven las dos sugerencias. Al enviar
  cualquiera, la conversación pasa a Respondida; queda a criterio de la persona contestar lo otro.
- **La persona descarta la sugerencia posterior**: no vuelve a aparecer y la gestión de factura se descarta.
- **Conversación bloqueada por Mercado Libre** (mediación, venta cancelada): se muestra el rechazo de Mercado
  Libre y la gestión sigue abierta.
- **Bot apagado**: no hay sugerencias de ningún tipo; las gestiones siguen.

## Requirements *(mandatory)*

### Functional Requirements

**Qué factura**

- **FR-001**: Cuando el caso detectado es "Pide factura", el sistema MUST buscar las ventas de esa compra de
  Mercado Libre y, si todas tienen factura correcta, sugerir el texto de factura adjunta con todas ellas.
- **FR-002**: Una factura es *correcta* sólo si: (a) está aprobada por ARCA; (b) la venta no tiene notas de
  crédito; (c) si el comprador nombró una letra, es esa; (d) si escribió un CUIT válido, es el del cliente
  facturado (o contiene su DNI); y (e) no dijo que está mal. Vale lo último que haya escrito el comprador en esa
  conversación.
- **FR-003**: Si alguna factura no es correcta o falta, el sistema MUST NOT adjuntar ninguna, MUST sugerir el texto
  de las 48 horas y MUST mostrar el motivo a la persona. Si el comprador dijo que la factura está mal, MUST
  derivar a una persona sin texto.
- **FR-004**: La factura MUST elegirse siempre a partir de la compra de esa conversación. Nadie puede pedir
  adjuntar otra, ni desde la pantalla ni manipulando el pedido.

**En la pantalla**

- **FR-005**: La sugerencia MUST mostrar cada factura adjunta con letra y número, y permitir verla en el visor de
  PDF del sistema a quien puede ver la mensajería.
- **FR-006**: "Usar sugerencia" MUST llevar texto y factura al cuadro de respuesta, donde la factura se ve y se
  puede quitar antes de enviar.

**Envío**

- **FR-007**: El sistema MUST NOT enviar nada sin que una persona con permiso de responder apriete enviar.
- **FR-008**: Texto y facturas MUST viajar en un solo mensaje. Si un archivo no se puede subir, no se envía nada.
- **FR-009**: Justo antes de enviar, el sistema MUST volver a comprobar FR-002 y rechazar el envío si dejó de
  cumplirse.
- **FR-010**: El PDF MUST ser el mismo comprobante que se ve desde la venta, con nombre de archivo que indique
  letra y número.
- **FR-011**: Al enviarse con la factura, la gestión "Factura pedida" de esa conversación MUST quedar resuelta a
  nombre de quien la envió. Si se quitó la factura, no se toca.
- **FR-012**: El sistema MUST impedir que un mismo pedido se envíe dos veces por doble clic o por dos personas a
  la vez.
- **FR-013**: MUST quedar registrado qué facturas se enviaron, quién, cuándo y en qué mensaje.

**Cuando la factura se aprueba después**

- **FR-014**: Con el bot encendido, el sistema MUST revisar cada 5 minutos las gestiones de factura abiertas y, si la
  factura ya es correcta, crear una sugerencia con ella, sin consultar a la IA.
- **FR-015**: Esa sugerencia MUST poder enviarse aunque la conversación ya esté respondida. Para cualquier otro
  mensaje sigue la regla actual de una respuesta por mensaje del comprador.
- **FR-016**: Si había una sugerencia de factura sin usar y sin adjunto, MUST reemplazarse por la nueva.
- **FR-017**: MUST NOT crearse si ya hay una con esa factura (a la vista, enviada o descartada) o si el negocio
  mandó un adjunto después del pedido.
- **FR-018**: MUST seguir a la vista hasta que se envíe, se descarte o se cierre la gestión. Si la factura deja de ser
  correcta, MUST mostrar el motivo en lugar de la factura y no dejar usarla.
- **FR-019**: Si el comprador vuelve a pedir la factura después de que se le contestó y la factura correcta
  todavía no se le envió, el sistema MUST sugerirla aunque el caso ya figure atendido.

- **FR-024**: Mientras "Factura pedida" esté abierta, la gestión MUST mostrar por qué no hay factura para enviar, si es
  por FR-002 o porque ya se mandó un adjunto después del pedido.

**Medición y límites**

- **FR-020**: El informe MUST separar "Pide factura" con y sin factura adjunta, y contar aparte las posteriores,
  que no entran en el criterio para pasar a automático.
- **FR-021**: La decisión de qué factura corresponde MUST quedar en un lugar único que pueda usar el bot cuando
  conteste solo.
- **FR-022**: El sistema MUST NOT emitir, modificar ni anular comprobantes.
- **FR-023**: Los registros técnicos MUST NOT contener el PDF, textos de compradores ni documentos.

**Fotos y archivos en el chat**

- **FR-025**: El chat MUST mostrar los adjuntos de cada mensaje post-venta, del comprador y del negocio: imágenes JPG,
  PNG y GIF en miniatura y ampliables, PDF en el visor, y cualquier otro como descarga, con su nombre.
- **FR-026**: Los archivos MUST pedirse a Mercado Libre al verlos, sin guardarlos en el CRM, y sólo para quien puede ver
  la mensajería. Sólo se pueden pedir adjuntos de mensajes que están en el CRM.
- **FR-027**: Un archivo que Mercado Libre marca como peligroso MUST NOT abrirse ni descargarse desde el CRM.
- **FR-028**: Reimportar el historial MUST completar los adjuntos de los mensajes que ya estaban, sin duplicarlos y
  sin marcarlos como leídos en Mercado Libre.

### Key Entities

- **Sugerencia** (existe): suma las facturas que lleva adjuntas y si nació de un mensaje o de una factura
  aprobada después.
- **Mensaje** (existe): suma la lista de sus adjuntos (nombre, tipo y tamaño; no el archivo).
- **Respuesta enviada** (existe): suma las facturas enviadas y si fue posterior.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: 0 facturas enviadas a un comprador que no correspondan a su compra.
- **SC-002**: Contestar un pedido con la factura hecha lleva como máximo 2 clics desde la conversación abierta.
- **SC-003**: El 95 % de las facturas pedidas y aprobadas después aparece para enviar antes de los 10 minutos.
- **SC-004**: 0 mensajes enviados sin que una persona apriete enviar.
- **SC-005**: Ningún pedido de factura queda abierto por olvido cuando la factura ya está hecha: siempre hay una
  sugerencia con ella o el motivo por el que no se adjunta.

- **SC-006**: Ver la foto que mandó un comprador no requiere salir del CRM.

## Out of Scope

- Que el bot la envíe solo (paso 5).
- Emitir la factura a partir del mensaje, o cambiar B por A.
- Cargar la factura en el detalle de la compra de Mercado Libre ("Cargar factura"), alternativa que ofrece Mercado
  Libre; se puede evaluar después.
- Adjuntar otros archivos, o adjuntar la factura sin sugerencia.
- Guardar los archivos en el CRM, y que el bot interprete las fotos.

## Assumptions

- Una nota de crédito, aun parcial, alcanza para que decida una persona.
- Mercado Libre permite al negocio mandar un segundo mensaje en una conversación ya iniciada por el comprador.
  No está documentado como límite; se confirma con el primer envío real.
- Si el comprador pide "factura" sin letra ni CUIT, la emitida es la correcta.
- La factura pesa mucho menos que los 25 MB que acepta Mercado Libre.

## Dependencies

- Spec 126 (sugerencias y gestiones), spec 117 (generador del PDF de la venta) y el programador de tareas del
  servidor, ya en uso.
