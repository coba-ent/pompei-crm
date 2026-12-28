# Feature Specification: Reclamos de Mercado Libre

**Feature Branch**: `134-reclamos-ml` | **Created**: 2026-12-28 | **Status**: Draft

**Input** (usuario, 28/12/2026): "Los reclamos hay que tratarlos como una entidad nueva, y tenemos que incluirlos en
las alertas de la top bar porque son importantes. Son cosas que hay que resolver cuanto antes porque nos bajan la
reputación en Mercado Libre." Análisis previo en `docs/documentacion_principal_crm.md` §7.aa.

**Contexto**: cuando un comprador abre un reclamo, Mercado Libre bloquea la mensajería de esa venta. Hoy el CRM sólo
muestra "Reclamo abierto" en la bandeja y hay que ir a Mercado Libre a ver de qué se trata, hasta cuándo hay tiempo y a
contestar. Algunos reclamos (devoluciones) ni siquiera tienen conversación y no aparecen en ningún lado del CRM. El
28/12/2026 había 2 abiertos; uno con respuesta obligatoria que vencía al día siguiente.

## Clarifications

### Session 2026-12-28 (antes de specify)

- Q: ¿Quiénes ven y contestan reclamos? → A: Los mismos permisos de mensajería: quien ve la bandeja ve los reclamos,
  quien puede responder mensajes puede responder reclamos. Sin permisos nuevos.
- Q: ¿Las cancelaciones del comprador (la mayoría de los reclamos cerrados) se listan? → A: Se guardan y se ven en la
  venta, pero la pantalla de reclamos las oculta por defecto (se ven con el filtro de tipo). Nunca alertan.
- Q: ¿Cuánto historial se trae al arrancar? → A: Todos los abiertos y los cerrados de los últimos 90 días.
- Q: ¿Avisos inmediatos de Mercado Libre? → A: Por ahora sólo la consulta periódica (cada ~10 minutos). Activar los
  avisos inmediatos queda anotado como mejora futura.

### Session 2026-12-28 (clarify — resueltas con el criterio ya acordado, sin nuevas consultas)

- Q: ¿Qué es una "novedad" que se resalta en la barra y cuándo se da por vista? → A: Un reclamo nuevo, un mensaje nuevo
  del comprador o del mediador, o un cambio de etapa o de a quién le toca. Se da por vista, para cada usuario, al abrir
  la ficha de ese reclamo (o con "Marcar como vistos" en el panel). Ver no baja el número.
- Q: ¿El filtro "Me toca" de la pantalla usa la misma regla que la barra? → A: Sí, exactamente la de FR-009.
- Q: ¿Los reclamos de ventas Full (entre el comprador y Mercado Libre)? → A: Se guardan si Pompei figura como parte;
  alertan sólo si cumplen FR-009.
- Q: ¿Cambia la etiqueta "Reclamo abierto" de la bandeja? → A: No; al abrir esa conversación se ve la ficha (FR-014).
- Q: ¿Qué abre "Abrir en Mercado Libre"? → A: La página del reclamo en Mercado Libre; si no hay forma confiable de
  armarla, la de la venta.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Enterarse de los reclamos que esperan a Pompei (Priority: P1)

Quien atiende Mercado Libre ve en la barra superior, desde cualquier pantalla, cuántos reclamos esperan una acción de
Pompei y cuál vence primero, sin tener que entrar a Mercado Libre.

**Why this priority**: un reclamo sin respuesta a tiempo baja la reputación. Es lo que más valor da aunque no se
construyera nada más.

**Independent Test**: con un reclamo abierto donde le toca a Pompei, la barra muestra el número y el panel lo lista con
su vencimiento; al dejar de tocarle a Pompei, desaparece solo.

**Acceptance Scenarios**:

1. **Given** un reclamo abierto donde Mercado Libre indica que le toca a Pompei, **When** se sincroniza, **Then** el
   ícono de reclamos de la barra muestra 1 y el panel lo lista con comprador, producto, motivo, etapa y "vence en…".
2. **Given** ese reclamo, **When** Pompei contesta (o el reclamo cambia de etapa, le pasa a tocar al comprador o se
   cierra), **Then** sale del conteo en la siguiente sincronización o al instante si se contestó desde el CRM.
3. **Given** varios reclamos pendientes, **When** se abre el panel, **Then** primero van los que tienen una acción
   obligatoria con vencimiento (el más próximo arriba), después los que afectan la reputación, después el resto.
4. **Given** una cancelación del comprador o un reclamo donde le toca al comprador sin nada obligatorio para Pompei,
   **When** se sincroniza, **Then** se guarda pero no suma en la barra.
5. **Given** un usuario sin permiso para ver la bandeja, **When** navega, **Then** no ve el ícono de reclamos.

---

### User Story 2 - Ver el reclamo completo y contestarlo desde el CRM (Priority: P1)

Desde la conversación bloqueada (o desde la barra, si el reclamo no tiene conversación) se abre la ficha del reclamo:
qué reclama, en qué etapa está, a quién le toca, hasta cuándo, si afecta la reputación, los mensajes del reclamo con sus
adjuntos, y un cuadro para contestar al comprador o al mediador de Mercado Libre, con adjuntos.

**Why this priority**: es lo que pidió el usuario ("abrirlo y contestar ahí"); evita saltar a Mercado Libre.

**Independent Test**: abrir un reclamo, leer los mensajes y adjuntos del comprador, contestar con un texto y una foto,
y ver la respuesta en el historial del reclamo.

**Acceptance Scenarios**:

1. **Given** una conversación bloqueada por reclamo, **When** se abre, **Then** en lugar del aviso de bloqueo se ve la
   ficha del reclamo con los textos que da Mercado Libre (título, descripción, problema), motivo legible, etapa, a quién
   le toca, vencimiento en hora argentina y la marca de reputación.
2. **Given** la ficha, **When** el comprador mandó mensajes con adjuntos, **Then** se ven en orden con sus archivos y se
   pueden abrir/descargar.
3. **Given** que Mercado Libre habilita a Pompei a escribirle al comprador, **When** la persona escribe y envía,
   **Then** el mensaje sale, queda en el historial con quién lo mandó y cuándo, y no se recarga la página.
4. **Given** el reclamo en mediación, **When** la persona contesta, **Then** el destinatario es el mediador de Mercado
   Libre y así se indica en el cuadro.
5. **Given** que Mercado Libre no habilita a Pompei a escribir en ese momento, **When** se abre la ficha, **Then** no hay
   cuadro de respuesta y se explica por qué (por ejemplo, "le toca al comprador").
6. **Given** un archivo de más de 5 MB o de un tipo no admitido, **When** se intenta adjuntar, **Then** se rechaza antes
   de enviar, con el motivo.
7. **Given** la venta tiene factura, **When** se arma la respuesta, **Then** se puede adjuntar la factura de la venta
   con un clic.
8. **Given** un usuario que sólo puede ver la bandeja, **When** abre la ficha, **Then** la ve completa pero sin cuadro de
   respuesta.

---

### User Story 3 - Pantalla Reclamos y marca en la venta (Priority: P2)

Una pantalla lista todos los reclamos (abiertos y cerrados) con filtros, y cada venta muestra si tiene o tuvo un reclamo.

**Why this priority**: da seguimiento e historial; lo urgente ya lo cubren la barra y la ficha.

**Independent Test**: la pantalla lista los reclamos, el filtro "Me toca" deja sólo los que esperan a Pompei, y la venta
con reclamo muestra la marca con enlace.

**Acceptance Scenarios**:

1. **Given** reclamos guardados, **When** se abre la pantalla, **Then** se listan sin las cancelaciones del comprador,
   con N° de reclamo, fecha, comprador, venta, producto, tipo, motivo, etapa, a quién le toca, vencimiento, reputación y
   estado.
2. **Given** la pantalla, **When** se filtra por tipo "Cancelación del comprador", **Then** aparecen las cancelaciones.
3. **Given** un reclamo de la lista, **When** se usa su menú, **Then** se puede abrir la ficha, ir a la venta, ir a la
   conversación (si hay) y abrirlo en Mercado Libre.
4. **Given** una venta con un reclamo abierto, **When** se la mira en el CRM, **Then** muestra "Reclamo abierto" (o
   "Tuvo reclamo" si está cerrado) con enlace a la ficha.

---

### User Story 4 - Mantener los reclamos al día solos (Priority: P1)

Los reclamos se traen y actualizan solos, sin que nadie apriete nada.

**Why this priority**: sin esto no hay alerta.

**Independent Test**: un reclamo nuevo en Mercado Libre aparece en el CRM en 10 minutos o menos; uno que se cierra
pasa a cerrado con su resolución.

**Acceptance Scenarios**:

1. **Given** la puesta en marcha, **When** corre la primera carga, **Then** quedan todos los abiertos y los cerrados de
   los últimos 90 días, vinculados a su venta y conversación cuando existen.
2. **Given** un reclamo nuevo en Mercado Libre, **When** pasa la consulta periódica, **Then** aparece en el CRM y, si le
   toca a Pompei, en la barra.
3. **Given** un reclamo abierto en el CRM que Mercado Libre cerró, **When** pasa la consulta, **Then** queda cerrado con
   su resolución (a favor de quién, quién cerró, motivo).
4. **Given** que se abre la ficha de un reclamo actualizado hace más de 2 minutos, **When** se muestra, **Then** se
   vuelve a leer de Mercado Libre sin demorar la apertura.
5. **Given** que Mercado Libre no responde, **When** falla la consulta, **Then** queda lo último que se sabía y no se
   pierde ni se cierra nada.

### Edge Cases

- **Reclamo sin venta en el CRM** (orden no sincronizada o anterior a la integración): se guarda igual, sin vínculo, con
  el número de orden de Mercado Libre a la vista.
- **Reclamo sin conversación** (devoluciones): se abre desde la barra o la pantalla; la ficha funciona sin el chat.
- **Dos personas contestan a la vez**: antes de enviar se verifica que Mercado Libre siga habilitando a escribir; si ya
  no, se avisa en lugar de mandar.
- **Mercado Libre rechaza el mensaje** (moderación, texto inválido, reclamo cerrado mientras tanto): se muestra el
  motivo y el texto escrito no se pierde.
- **El reclamo pasa a mediación** mientras la ficha está abierta: al releer cambia el destinatario a "mediador".
- **Reclamo reabierto** (recontacto después del cierre): vuelve a figurar abierto y, si corresponde, a alertar.
- **Modo sólo lectura de Mercado Libre activado**: no se envía nada y se avisa.
- **Mercado Libre responde "sin permiso" al contestar**: se avisa "La aplicación de Mercado Libre no tiene permiso para
  responder reclamos", se registra como fallido y no se reintenta.
- **Mensajes moderados de la contraparte**: Mercado Libre no los entrega; el CRM no inventa nada.
- **Fechas**: Mercado Libre informa en otra zona horaria; todo se muestra en hora argentina.

## Requirements *(mandatory)*

### Functional Requirements

**Entidad y sincronización**

- **FR-001**: El sistema MUST guardar cada reclamo de Mercado Libre en que Pompei es la parte reclamada como una entidad
  propia, con: número de reclamo, tipo, etapa, estado (abierto/cerrado), motivo (código y texto legible), venta y
  conversación vinculadas cuando existen, a quién le toca actuar, vencimiento, título/descripción/problema informados
  por Mercado Libre, acciones disponibles para Pompei (y cuál es obligatoria, con su vencimiento), efecto en la
  reputación, estado de la devolución (si es una devolución), resolución al cerrarse, y fechas de apertura, última
  actualización y cierre.
- **FR-002**: El sistema MUST guardar los mensajes de cada reclamo (remitente, destinatario, texto, adjuntos, etapa,
  fecha, estado de moderación) sin duplicarlos, y registrar qué usuario mandó cada respuesta salida del CRM.
- **FR-003**: El sistema MUST consultar los reclamos cada ~10 minutos: los abiertos, los actualizados recientemente y
  los que el CRM tenía abiertos y ya no figuran como tales (para registrar el cierre).
- **FR-004**: La primera carga MUST traer todos los abiertos y los cerrados de los últimos 90 días.
- **FR-005**: Al abrir la ficha, el sistema MUST volver a leer el reclamo si su última lectura tiene más de 2 minutos,
  sin demorar la apertura.
- **FR-006**: Si Mercado Libre falla, el sistema MUST conservar lo último guardado; un error nunca cierra, borra ni
  destraba un reclamo.
- **FR-007**: El sistema MUST vincular cada reclamo con su venta y su conversación a partir de la orden de Mercado Libre.

**Alerta en la barra superior**

- **FR-008**: La barra superior MUST tener un ícono propio de reclamos, separado de la campanita de mensajes y del
  indicador de Monitoreo, visible para quien puede ver la bandeja.
- **FR-009**: El número del ícono MUST ser la cantidad de reclamos abiertos que esperan a Pompei: le toca según Mercado
  Libre, o tiene una acción obligatoria, o está en mediación. Cancelaciones del comprador/vendedor y reclamos donde le
  toca a otro sin nada obligatorio para Pompei MUST NOT sumar.
- **FR-010**: El número MUST NOT poder apagarse marcando como leído: baja sólo cuando el reclamo deja de esperar a
  Pompei. Lo nuevo (reclamo nuevo, mensaje nuevo del comprador o del mediador, cambio de etapa o de a quién le toca)
  MUST resaltarse para cada usuario hasta que abra esa ficha o lo marque como visto; verlo MUST NOT bajar el número.
- **FR-011**: El panel MUST ordenar por urgencia: acción obligatoria con vencimiento (más próximo primero, con cuenta
  regresiva), luego los que afectan la reputación o tienen plazo para no afectarla, luego el resto. Cada fila MUST
  mostrar comprador, producto, motivo, etapa, vencimiento y marca de reputación, y abrir la ficha.
- **FR-012**: Los reclamos abiertos que ya existan al ponerlo en marcha MUST mostrarse (son tareas, no novedades).
- **FR-013**: La alerta MUST refrescarse sola y MUST NOT usar notificaciones emergentes (toasts).

**Ficha y respuesta**

- **FR-014**: La conversación bloqueada por un reclamo MUST mostrar la ficha del reclamo en lugar del aviso genérico.
  Los reclamos sin conversación MUST poder abrirse desde la barra y la pantalla con la misma ficha.
- **FR-015**: La ficha MUST mostrar los mensajes del reclamo con sus adjuntos descargables.
- **FR-016**: Con permiso para responder mensajes, y sólo si Mercado Libre habilita a Pompei a escribir, la ficha MUST
  ofrecer un cuadro de respuesta (texto obligatorio, hasta 2000 caracteres) dirigido al comprador (etapa de reclamo) o
  al mediador (mediación), con adjuntos.
  Si no está habilitado, MUST explicar por qué.
- **FR-017**: Los adjuntos MUST limitarse a JPG, PNG y PDF de hasta 5 MB cada uno y 5 por respuesta, validados antes
  de enviar; el nombre de archivo MUST adaptarse a lo que admite Mercado Libre. Si falla la subida de uno, MUST NOT
  enviarse nada.
- **FR-018**: La ficha MUST permitir adjuntar con un clic la factura de la venta, cuando la hay.
- **FR-019**: Antes de enviar, el sistema MUST verificar que Mercado Libre siga habilitando la respuesta; si no, MUST
  avisar sin enviar. Un envío rechazado MUST mostrar el motivo y conservar el texto.
- **FR-020**: Cada respuesta enviada MUST quedar auditada (quién, cuándo, a quién, adjuntos) y MUST respetar el modo sólo
  lectura de Mercado Libre.
- **FR-021**: Tras contestar, el reclamo MUST releerse para actualizar a quién le toca y la alerta.

**Pantalla y venta**

- **FR-022**: MUST existir una pantalla "Reclamos de Mercado Libre" en el desplegable Mensajería del menú (donde está la
  bandeja de Mercado Libre), con tabla paginada en el servidor,
  filtros (Me toca —con la regla de FR-009—, Abiertos, Cerrados, por tipo) y menú de fila (ver ficha, ir a la venta, ir a la conversación,
  abrir en Mercado Libre). Por defecto MUST ocultar las cancelaciones del comprador.
- **FR-023**: La venta con reclamo MUST mostrar "Reclamo abierto" o "Tuvo reclamo" con enlace a la ficha.

**Límites**

- **FR-024**: Esta funcionalidad MUST NOT ejecutar acciones que muevan dinero o mercadería (devolver dinero, autorizar
  devoluciones, pedir mediación, cargar envíos, revisar devoluciones). Quedan para un paso posterior.
- **FR-025**: El bot MUST NOT intervenir en los reclamos (ni sugerir respuestas).
- **FR-026**: Todas las fechas MUST mostrarse en hora argentina.

### Key Entities

- **Reclamo**: un reclamo de Mercado Libre contra Pompei. Pertenece opcionalmente a una orden/venta y a una
  conversación. Tiene tipo, etapa, estado, motivo, responsable de la próxima acción, vencimiento, acciones disponibles,
  efecto en la reputación, devolución y resolución.
- **Mensaje de reclamo**: un mensaje dentro de un reclamo, entre comprador, Pompei y el mediador, con adjuntos. Puede
  haber salido del CRM (con el usuario que lo mandó).

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Un reclamo nuevo en Mercado Libre aparece en la barra del CRM en 10 minutos o menos.
- **SC-002**: Ningún reclamo con acción obligatoria de Pompei queda fuera de la barra mientras esté pendiente.
- **SC-003**: Contestar un reclamo desde el CRM, con un adjunto, lleva menos de 1 minuto desde que se abre la ficha, sin
  recargar la página ni entrar a Mercado Libre.
- **SC-004**: El 100% de los reclamos abiertos y de los cerrados de los últimos 90 días quedan en el CRM tras la carga
  inicial, y los que tienen venta sincronizada quedan vinculados a ella.
- **SC-005**: Ningún reclamo vence sin respuesta por no haberse visto en el CRM (se revisa durante el primer mes).

## Assumptions

- Contestar reclamos funciona con la aplicación de Mercado Libre actual: la prueba del 28/12/2026 con mensaje vacío dio
  "mensaje inválido" y no "falta de permisos". La confirmación definitiva es la primera respuesta real, que manda el
  usuario (nunca una prueba automática contra un reclamo real).
- Volumen bajo: ~25 reclamos por mes; la mayoría son cancelaciones del comprador.
- Permisos: se reutilizan los de mensajería (ver / responder).
- Fuera de alcance (paso 2 y futuro): acciones de resolución (reembolso, devolución, mediación, envíos, revisión de la
  devolución), reingreso de stock y nota de crédito por devolución, avisos inmediatos de Mercado Libre (topics
  `claims`/`claims_actions`, a activar más adelante), y cualquier participación del bot.
