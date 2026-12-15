# Feature Specification: Bandeja de Mercado Libre con venta asociada

**Feature Branch**: `124-bandeja-ml-venta-asociada`

**Created**: 2026-12-14

**Status**: Draft

**Input**: User description: "Hablé con Pompei y lo que quieren es más o menos lo que tenemos: poder visualizar los mensajes que llegan, y que cada mensaje pueda desplegar la info de todo lo asociado a esa venta. Hagamos eso y después te digo lo que quieren aplicar después."

## Contexto

La bandeja de Mensajería de Mercado Libre (spec 032) y las sugerencias de IA (spec 033) están construidas
pero **apagadas** desde agosto: el webhook responde 200 y descarta todo, y el ítem del sidebar está oculto
(`$bandejaMlVisible = false`). En producción no hay ninguna conversación guardada.

Pompei pidió, por ahora, **ver** en el CRM las preguntas y los mensajes que llegan de Mercado Libre y, desde
cada conversación, **desplegar todo lo asociado a esa venta** (cliente, productos, cobros, factura, envío).
Lo que quieran automatizar después (bot que conteste solo, avisos, etc.) se especifica aparte.

Relevamiento hecho antes de esta spec (14/12/2026, sólo lectura contra la cuenta real):

- ~3 preguntas por día; 0 sin responder; todas sobre 43 publicaciones, las 43 vinculadas a productos del CRM.
- La cuenta ya tiene **otra cosa que contesta sola** (respuestas firmadas "Pompei sanitarios griferias y
  muebleria de baño." en ~4 s). No se identificó qué es. No afecta esta spec: el CRM sólo muestra lo que
  ML ya tiene, incluidas esas respuestas.
- Hoy, si una pregunta se contesta desde la app de ML, la conversación quedaría "pendiente" en el CRM
  para siempre: la notificación repetida se descarta porque el mensaje ya existe. Como casi todas las
  respuestas se dan desde la app de ML, sin arreglar esto la bandeja sería inservible.

Funcionalidad propia, sin equivalente en Contagram (§6.5 de `documentacion_principal_crm.md`): no aplica
el principio de fidelidad estructural.

## Clarifications

### Session 2026-12-14

Preguntas hechas al usuario antes de la cadena:

- Q: En un mensaje de una compra, ¿qué muestra el panel de la venta asociada? → A: **Todo lo de la venta**:
  cliente y contacto, productos con cantidades y precios, total, cobros y saldo, factura/comprobante,
  envío y seguimiento, estado de la orden en ML, y botón para abrir la venta en el CRM.
- Q: Las preguntas antes de comprar no tienen venta, ¿qué se muestra? → A: **Datos del producto**: el
  producto del CRM vinculado a la publicación (precio, stock, código), link a la publicación de ML, y las
  compras anteriores del comprador si las tiene.
- Q: ¿Desde el CRM sólo se ven los mensajes o también se contestan? → A: **Ver y contestar**: queda la
  respuesta manual ya construida (con auditoría). El botón de sugerencia de IA queda oculto hasta que se
  defina lo que sigue.
- Q: ¿Qué mensajes muestra al prenderlo? → A: **Los de los últimos 30 días** se traen de ML una vez, y de
  ahí en adelante entran solos.

Resueltas con el default recomendado, sin interrumpir:

- Q: (Mensaje del usuario durante la cadena) → A: **El módulo tiene que ser en tiempo real**: cuando
  llega un mensaje no hay que recargar la página para verlo, aparece solo — en la lista y, si esa
  conversación está abierta, en el chat.
- Q: ¿Tiempo real con websockets o con consultas periódicas? → A: Consultas periódicas cada **5 segundos**
  (ver research.md): no suma servicios nuevos al VPS y con el volumen de la cuenta es indistinguible para
  quien mira. Además: aviso (toast) y conversación resaltada cuando entra algo nuevo, y el contador de
  pendientes en el título de la pestaña, para enterarse aunque esté en otra pestaña.
- Q: ¿Dónde se despliega la info? → A: Un botón en la cabecera de la conversación ("Ver venta" en
  post-venta, "Ver producto" en preguntas) abre un panel lateral; el chat sigue visible al lado. Se abre
  al pedirlo, no automáticamente.
- Q: ¿Cómo se llama el ítem del menú? → A: "Mensajes de Mercado Libre", dentro del desplegable Mensajería
  (hoy decía "Bot de Mercado Libre", y todavía no hay bot que conteste).
- Q: ¿Quién lo ve? → A: Quien tenga el permiso `mensajeria.ver` (ya existe); contestar exige
  `mensajeria.responder`. Se asignan desde Roles, como cualquier permiso.
- Q: ¿Traer el historial marca los mensajes como leídos en ML? → A: No. Ni la importación ni la recepción
  pueden marcar nada como leído del lado de ML.
- Q: ¿El estado del envío se consulta en vivo? → A: Sí, al abrir el panel, con lo que tenga ML en ese
  momento; si ML no responde, se muestra lo guardado en el CRM y un aviso, sin romper el panel.
- Q: ¿Qué pasa si una orden de ML todavía no se convirtió en venta del CRM? → A: Se muestran los datos
  de la orden de ML (comprador, productos, total, estado) con la aclaración "Todavía no hay venta en el
  CRM para esta orden".

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Ver las preguntas y mensajes que llegan (Priority: P1)

Una vendedora entra a Mensajería → Mensajes de Mercado Libre y ve la lista de conversaciones (preguntas
y mensajes de compras), la más reciente arriba, con su estado. Al abrir una ve el historial completo,
incluidas las respuestas que se dieron desde la app de ML o que dio el asistente automático de la cuenta.

**Why this priority**: es el pedido base; sin recepción no hay nada que mostrar.

**Independent Test**: con la recepción prendida, hacer una pregunta en una publicación desde otra cuenta,
ver que aparece en la bandeja como pendiente; contestarla desde la app de ML y ver que pasa a respondida
con la respuesta en el historial.

**Acceptance Scenarios**:

1. **Given** la bandeja abierta y la recepción prendida, **When** un comprador pregunta en una
   publicación, **Then** la pregunta aparece sola en la lista como "Pendiente", resaltada y con un aviso,
   **sin recargar la página**, a más tardar 5 segundos después de que el CRM recibe la notificación.
2. **Given** una conversación abierta en pantalla, **When** llega un mensaje nuevo de esa conversación,
   **Then** aparece solo al final del chat, sin perder lo que se está escribiendo en la respuesta.
3. **Given** una pregunta pendiente, **When** se contesta desde la app de ML (o la contesta el asistente
   automático de la cuenta), **Then** la conversación pasa a "Respondida" y la respuesta aparece en el
   historial como mensaje del negocio.
4. **Given** un comprador que manda un mensaje sobre su compra, **When** llega la notificación,
   **Then** aparece una conversación de post-venta ligada a su orden, "Pendiente".
5. **Given** una conversación de post-venta, **When** el vendedor contesta desde la app de ML, **Then**
   el mensaje aparece en el historial y la conversación pasa a "Respondida".
6. **Given** un usuario sin el permiso `mensajeria.ver`, **When** abre el menú, **Then** no ve el ítem y
   la URL le da acceso denegado.

---

### User Story 2 - Desplegar la venta asociada a un mensaje de compra (Priority: P1)

Desde una conversación de post-venta, la vendedora toca "Ver venta" y se abre un panel con todo lo de esa
compra, para contestar sin salir de la bandeja.

**Why this priority**: es el segundo pedido explícito de Pompei.

**Independent Test**: abrir una conversación ligada a una orden convertida en venta y comprobar que el
panel muestra los datos de la venta y que "Abrir venta" lleva al detalle de esa venta.

**Acceptance Scenarios**:

1. **Given** una conversación de post-venta cuya orden ya es venta del CRM, **When** se toca "Ver venta",
   **Then** el panel muestra: cliente (nombre, documento, teléfono, email); venta (número de comprobante,
   fecha, vendedor); productos (descripción, cantidad, precio unitario, subtotal); total; cobrado, saldo y
   estado de cobro; comprobante fiscal (tipo, número, estado ARCA); envío (tipo de logística, estado y
   número de seguimiento en ML, remitos del CRM); orden de ML (número, estado, alertas de mediación o
   fraude); y el botón "Abrir venta".
2. **Given** una orden de ML que todavía no se convirtió en venta, **When** se toca "Ver venta", **Then**
   el panel muestra comprador, productos, total y estado de la orden de ML con la leyenda "Todavía no hay
   venta en el CRM para esta orden".
3. **Given** un mensaje de un pack de varias órdenes (carrito), **When** se toca "Ver venta", **Then** el
   panel muestra todas las órdenes/ventas del pack.
4. **Given** que ML no responde al consultar el envío, **When** se abre el panel, **Then** se muestra el
   resto de la información y, en envío, lo guardado en el CRM con el aviso "No se pudo consultar el
   estado del envío en Mercado Libre".
5. **Given** una conversación cuya orden todavía no se sincronizó en el CRM, **When** se toca "Ver venta",
   **Then** el panel dice "La orden {número} todavía no se sincronizó en el CRM".

---

### User Story 3 - Desplegar el producto de una pregunta (Priority: P2)

En una pregunta antes de comprar, "Ver producto" muestra el producto del CRM vinculado a la publicación y
las compras anteriores de ese comprador.

**Why this priority**: ayuda a contestar (precio, stock), pero el pedido central es la venta asociada.

**Independent Test**: abrir una pregunta sobre una publicación vinculada y comprobar producto, precio,
stock y link a la publicación.

**Acceptance Scenarios**:

1. **Given** una pregunta sobre una publicación vinculada, **When** se toca "Ver producto", **Then** se ve
   nombre, código, precio de venta del CRM, precio publicado en ML, stock total, tipo de publicación,
   logística y link a la publicación en ML (el CRM no tiene una página de detalle de producto).
2. **Given** un comprador que ya compró antes, **When** se abre el panel, **Then** se listan sus compras
   anteriores (fecha, orden, total, link a la venta si existe), las más recientes primero, hasta 10.
3. **Given** una publicación no vinculada a ningún producto, **When** se abre el panel, **Then** se ve el
   código de la publicación con su link y la leyenda "Publicación sin vincular a un producto del CRM".

---

### User Story 4 - Arrancar con los últimos 30 días (Priority: P2)

Al prender la recepción se traen una vez las preguntas y mensajes de los últimos 30 días, para que la
bandeja no arranque vacía.

**Why this priority**: mejora el arranque; no bloquea el uso diario.

**Independent Test**: correr la importación contra una cuenta con preguntas recientes y verificar que
aparecen con sus respuestas, que correrla dos veces no duplica nada y que no marcó nada como leído en ML.

**Acceptance Scenarios**:

1. **Given** preguntas de los últimos 30 días en ML, **When** se corre la importación, **Then** cada una
   aparece en la bandeja con su respuesta (si la tiene) y el estado correcto.
2. **Given** órdenes de los últimos 30 días con mensajes, **When** se corre la importación, **Then** cada
   conversación aparece ligada a su orden, sin marcar esos mensajes como leídos en ML.
3. **Given** que la importación ya se corrió, **When** se corre otra vez, **Then** no se duplica ningún
   mensaje ni conversación.
4. **Given** que la importación se corre, **When** termina, **Then** informa cuántas conversaciones y
   mensajes trajo y cuántas consultas fallaron.

### Edge Cases

- Una pregunta borrada o bloqueada por ML (`DELETED`, `BANNED`, `DISABLED`) queda "Cerrada".
- Una pregunta con respuesta que después se edita en ML: se conserva la primera respuesta registrada (ML
  no permite editar respuestas a preguntas; se documenta como supuesto).
- La misma notificación llega varias veces (reintentos de ML): no se duplica nada.
- Un mensaje de post-venta llega antes de que la orden se sincronice: la conversación se crea sin orden y
  se vincula cuando la orden aparece (comportamiento ya existente) o al abrir el panel.
- La conversación de post-venta está mediada por el agente de ML (nueva arquitectura de mensajería): el
  comprador aparece con el ID del agente; la respuesta manual debe ir por la ruta y al destinatario que
  indica ML, si no ML la rechaza.
- Mensajes con adjuntos: se muestra el texto y la leyenda "[Adjunto: ver en Mercado Libre]".
- Orden cancelada: ML bloquea la mensajería; si se intenta contestar, el error de ML se muestra en un toast.
- La cuenta de ML está desconectada o con token vencido: la bandeja muestra lo guardado y la importación
  informa el error sin romperse.

## Requirements *(mandatory)*

### Functional Requirements

**Recepción y visibilidad**

- **FR-001**: El sistema MUST volver a procesar las notificaciones de Mercado Libre de preguntas y
  mensajes post-venta (recepción prendida), validando que vengan de la aplicación configurada.
- **FR-001b**: Cada conversación MUST mostrar el nombre del comprador, no su ID numérico: en post-venta el
  nombre/apodo de la orden de ML; en preguntas el apodo público del usuario de ML (consultado una vez y
  guardado). Si no se puede obtener, se muestra el ID.
- **FR-002**: El ítem "Mensajes de Mercado Libre" MUST aparecer dentro del desplegable Mensajería del
  sidebar para quien tenga `mensajeria.ver`.
- **FR-003**: Cuando llega una notificación de una pregunta que ya existe en el CRM, el sistema MUST
  actualizar su estado y registrar la respuesta (si la tiene) como mensaje del negocio, una sola vez.
- **FR-004**: Una conversación MUST quedar "Pendiente" cuando su último mensaje es del comprador y
  "Respondida" cuando es del negocio, sin importar desde dónde se contestó (CRM, app de ML o asistente
  automático). "Cerrada" se conserva para preguntas borradas o bloqueadas por ML.
- **FR-005**: Ni la recepción ni la importación MUST marcar mensajes como leídos del lado de ML.
- **FR-005b**: La bandeja MUST actualizarse sola, sin recargar la página: conversaciones nuevas, mensajes
  nuevos y cambios de estado aparecen en la lista y en el chat abierto a más tardar 5 s después de
  guardarse en el CRM. La detección de novedades MUST basarse en el momento en que el registro se guardó
  o cambió en el CRM, no en la fecha del mensaje en ML (un mensaje puede llegar al CRM después de su
  fecha en ML y no debe perderse). Al refrescar, el texto que se está escribiendo no se pierde.
- **FR-005c**: Cuando entra un mensaje nuevo de un comprador, la bandeja MUST mostrar un aviso (toast)
  con el comprador, resaltar la conversación en la lista y mostrar la cantidad de pendientes en el título
  de la pestaña del navegador.
- **FR-006**: El botón y el panel de sugerencias de IA MUST quedar ocultos mientras el bot esté apagado
  (`ml_bot_configuracion.activo = false`); la recepción no genera sugerencias en ese caso.

**Panel de venta asociada (post-venta)**

- **FR-007**: Cada conversación de post-venta MUST ofrecer "Ver venta", que abre un panel lateral sin
  recargar la página y sin ocultar el chat.
- **FR-008**: El panel MUST mostrar, para cada orden del pack: cliente (nombre, documento, teléfono,
  email); venta (comprobante, fecha, vendedor); productos (descripción, cantidad, precio unitario,
  subtotal); total; cobrado, saldo y estado de cobro; comprobante fiscal (tipo, número, estado ARCA);
  envío (logística, estado y número de seguimiento en ML, remitos del CRM); orden de ML (número, estado,
  mediación, alerta de fraude); y un botón "Abrir venta" al detalle de la venta.
- **FR-009**: Si la orden no tiene venta en el CRM, el panel MUST mostrar los datos de la orden de ML
  (comprador, productos, total, estado) con la leyenda "Todavía no hay venta en el CRM para esta orden".
- **FR-010**: Si la orden no está sincronizada en el CRM, el panel MUST decirlo con el número de pack/orden.
- **FR-011**: La conversación MUST vincularse a su(s) orden(es) aunque el pack tenga un número distinto
  del de la orden (carritos), buscando por número de orden o de pack.
- **FR-012**: El estado del envío en ML se consulta aparte, después de mostrar el panel (la sección de
  envío muestra "Consultando a Mercado Libre…" mientras tanto). Si la consulta falla, el panel conserva el
  resto de los datos y la sección de envío muestra lo guardado en el CRM y un aviso.

**Panel de producto (preguntas)**

- **FR-013**: Cada pregunta MUST ofrecer "Ver producto", que abre el mismo panel lateral con: producto del
  CRM (nombre, código, precio de venta, stock total), publicación (código con link a
  ML, precio publicado, tipo, logística) y compras anteriores del comprador (hasta 10, más recientes
  primero, con link a la venta si existe).
- **FR-014**: Si la publicación no está vinculada, el panel MUST decirlo y mostrar el link a la publicación.

**Respuesta manual**

- **FR-015**: Se MUST conservar la respuesta manual desde el CRM (spec 032) con su auditoría.
- **FR-016**: La respuesta a un mensaje de post-venta MUST usar la ruta de conversación y el destinatario
  que indica ML cuando la conversación está mediada por el agente de ML.

**Historial inicial**

- **FR-017**: El sistema MUST ofrecer una importación (comando de consola) que traiga las preguntas y los
  mensajes post-venta de los últimos N días (30 por defecto), idempotente, sin marcar nada como leído, y
  que informe cuántas conversaciones y mensajes trajo y cuántas consultas fallaron.

### Key Entities

- **Conversación de ML** (`ml_conversaciones`, existente): pregunta o post-venta, comprador, publicación u
  orden/pack, estado. Sin columnas nuevas; se completa el nombre del comprador.
- **Mensaje de ML** (`ml_mensajes`, existente): texto, origen (comprador/negocio), fecha. Las respuestas a
  preguntas se guardan como mensajes del negocio.
- **Orden de ML** y **Venta** (existentes): de ahí sale la información del panel. La orden guarda además
  el número de pack de ML, para encontrar todas las órdenes de un carrito.
- **Producto** y **Publicación vinculada** (existentes): datos del panel de preguntas.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: El 100 % de las preguntas y mensajes que llegan a la cuenta aparecen en la bandeja abierta
  sin recargar la página, con un retraso máximo de 5 segundos desde que el CRM recibe la notificación.
- **SC-002**: Toda pregunta contestada desde fuera del CRM figura "Respondida" en la bandeja (0
  conversaciones "Pendiente" con respuesta en ML).
- **SC-003**: Desde una conversación, ver todo lo de la venta asociada lleva 1 clic, sin cambiar de pantalla.
- **SC-004**: El panel abre en menos de 2 segundos en el 95 % de los casos; el estado del envío en ML se completa después, sin bloquear el panel.
- **SC-005**: Correr la importación dos veces seguidas no crea ningún registro nuevo la segunda vez.
- **SC-006**: Después de importar, la cantidad de mensajes sin leer en ML es la misma que antes.

## Assumptions

- La URL de notificaciones y los topics `questions` y `messages` ya están configurados en la aplicación de
  ML (confirmado en agosto y revisado en esta sesión: no hace falta tocar la aplicación).
- El VPS tiene un worker de colas corriendo (verificado); esta spec no lo necesita salvo para
  sugerencias, que quedan apagadas.
- ML no permite editar la respuesta de una pregunta; con una sola respuesta por pregunta alcanza.
- El volumen es bajo (~3 preguntas por día más los mensajes de compras), así que una consulta periódica
  liviana cada 5 s por pestaña abierta no pesa en el servidor.
- Fuera de alcance: respuesta automática, avisos/notificaciones, IA, adjuntos (sólo se indica que hay),
  reclamos y mediaciones (se muestra la alerta, no se gestionan).
