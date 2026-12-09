# Feature Specification: Seguimientos por WhatsApp (presupuestos pendientes y recordatorio de recambio)

**Feature Branch**: `118-seguimientos-whatsapp`

**Created**: 2026-12-08

**Status**: Implementada (08/12/2026), sin commit ni deploy. Envío real pendiente: faltan las plantillas Marketing aprobadas en Meta.

**Input**: User description: "Módulo Seguimientos por WhatsApp (fase 2 de Pompei), segundo consumidor de la integración WhatsApp Cloud API de la spec 117 (reutiliza configuración, plantillas/usos, registro de mensajes, webhook y generador de PDF). Un único motor de envíos programados con dos usos: (1) Seguimiento de presupuestos: botón en cada presupuesto (menú de fila y detalle) para programar un seguimiento en 48 h / 72 h / 7 días / fecha elegida, más una regla general opcional en Configuración ("todo presupuesto que no pasó a venta en N días recibe el seguimiento"); el envío sale SOLO a la hora pactada, sin aprobación, con el PDF del presupuesto y un mensaje tipo "Hola, ¿cómo estás? Tenemos este presupuesto pendiente hace N días, ¿pudiste resolverlo? Cualquier cosa, a tu disposición"; se cancela automáticamente si el presupuesto se convierte en venta (y si se anula/elimina). (2) Reposición de cartuchos (compradores recurrentes): marcar productos "con reposición" con un intervalo (ej. Cartucho carbón activado CAG-10 H2O Natura cada 12 meses); el aviso sale solo al cumplirse el intervalo desde cada compra, y además se pueden agregar/quitar clientes a mano. Pantalla Seguimientos con lo programado, enviado, cancelado y fallido. Revisa dos decisiones de la spec 117: deja de ser "uno por vez sin masivo" para estos envíos automáticos, y las plantillas nuevas probablemente sean categoría Marketing en Meta. Requerimiento del cliente en docs/documentacion_principal_crm.md §7 (08/12/2026); base de WhatsApp en §5.4 y docs/investigacion_whatsapp_cloud_api.md. Decisiones ya tomadas: botón + regla; sale solo; cartuchos por compra + a mano; un solo spec."

## Contexto

Pedido del cliente (audio del 08/12/2026, ver `docs/documentacion_principal_crm.md` §7):

- Los vendedores arman presupuestos grandes (del orden de $3.000.000) que el cliente no termina de
  confirmar. Quieren "estar tranquilos" de que, si dan la señal o se cumple una regla, el sistema le
  manda solo al cliente el presupuesto con un mensaje del tipo *"Hola, ¿cómo estás? Tenemos este
  presupuesto pendiente hace 7 días, ¿pudiste resolverlo? Cualquier cosa, a tu disposición"*.
- Pompei vende e instala un **purificador de agua** cuyo cartucho hay que cambiar una vez por año.
  Quieren avisarles a esos clientes cuando les toca el recambio. En la base el producto es "Cartucho
  carbón activado CAG-10 H2O Natura" (163 ventas, 109 clientes distintos) más el servicio
  "Colocación cartucho H2o" (38 ventas).

Contagram no tiene nada equivalente: es **diseño propio**, igual que la integración de WhatsApp de la
spec 117 (`docs/documentacion_principal_crm.md` §5.4), de la que este módulo es el segundo consumidor.
Reutiliza su configuración, sus plantillas y usos de plantilla, el registro de mensajes, el webhook de
estados y el generador de PDF del presupuesto.

> **Terminología**: en este módulo se habla de **"recordatorio de recambio"** y no de "reposición",
> porque "reposición" ya nombra otra cosa en el CRM (el punto de reposición de stock y la reposición
> automática de órdenes de compra).

**Dos decisiones de la spec 117 que esta spec revisa** (se documentan como cambios, no se contradicen
en silencio):

1. *"Envío uno por vez, sin masivo"*: sigue valiendo para el botón "Enviar por WhatsApp" de Ventas y
   Presupuestos. Los Seguimientos, en cambio, salen **solos y en lote** a la hora programada, con un
   tope diario propio.
2. *"Plantillas siempre de categoría Utilidad"*: un seguimiento comercial ("¿pudiste resolverlo?") y un
   recordatorio de recompra son, para las reglas de Meta, mensajes de **Marketing**. Las plantillas de
   este módulo se proponen como Marketing: cuestan más por mensaje, el cliente puede darse de baja de
   ellas y Meta limita cuántas recibe cada persona.

## Clarifications

### Session 2026-12-08 (preguntas previas a la cadena)

- Q: ¿Cómo se dispara el seguimiento de un presupuesto? → A: **Botón + regla**. Botón en cada
  presupuesto para programarlo (48 h / 72 h / 7 días / fecha elegida) y además una regla general
  opcional ("todo presupuesto que no pasó a venta en N días"). Se cancela solo si el presupuesto se
  convierte en venta.
- Q: Cuando llega la hora, ¿sale solo o alguien lo aprueba? → A: **Sale solo**, sin aprobación. Queda
  registrado en el historial y en el presupuesto.
- Q: ¿Cómo se eligen los clientes del recordatorio de recambio? → A: **Por compra + a mano**. Se marcan
  los productos con recambio y su intervalo; el aviso sale al cumplirse el intervalo desde cada compra.
  Además se pueden agregar y quitar clientes a mano.
- Q: ¿Una spec o dos? → A: **Una sola spec "Seguimientos"**: un motor de envíos programados con dos usos.

### Session 2026-12-08 (clarify — resueltas con defaults razonables, sin interrumpir al usuario)

- Q: La regla y el recambio calculan una **fecha** (emisión + N días, venta + N meses): ¿a qué hora
  salen? → A: A las **10:00** (hora de Argentina) de ese día, corrida a la ventana horaria si cae
  fuera. El botón sí guarda la hora exacta elegida ("en 48 h" = ahora + 48 h).
- Q: ¿Quién recibe por defecto los permisos nuevos "Ver seguimientos" / "Gestionar seguimientos"? →
  A: **Nadie además de Admin** (que pasa todo). El administrador los asigna al rol Vendedor desde
  Roles si quiere que los vendedores programen; mismo criterio que Planificaciones (spec 107).
- Q: ¿Cuándo un seguimiento cuenta como *Respondido*? → A: Cuando llega un mensaje entrante del mismo
  teléfono **dentro de los 7 días** posteriores al envío y antes de otro seguimiento enviado a ese
  teléfono. Se muestra el texto del primero.
- Q: Un reintento, ¿reusa el seguimiento o crea otro? → A: **Crea uno nuevo** vinculado al anterior
  (que queda *Fallido* u *Omitido* como registro); así el historial de intentos no se pierde.
- Q: ¿Dónde vive la pantalla Seguimientos? → A: En el sidebar, **Mensajería → Seguimientos** (revisado 08/12/2026: primero se puso en Ingresos; el usuario pidió un desplegable propio "Mensajería" que también agrupa el bot de Mercado Libre), visible
  con WhatsApp configurado (spec 119; antes, "función WhatsApp activa") y el permiso "Ver seguimientos". La configuración del módulo va en
  una pestaña de esa misma pantalla, sólo Admin; los usos de plantilla siguen en Configuración →
  WhatsApp.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Programar el seguimiento de un presupuesto con un botón (Priority: P1)

Un vendedor termina un presupuesto importante. Desde el menú de fila o el detalle del presupuesto
elige "Programar seguimiento", indica cuándo (en 48 h, 72 h, 7 días o una fecha y hora) y a qué
teléfono, ve cómo le va a llegar el mensaje y confirma. A la hora pactada el sistema le manda al
cliente, por WhatsApp, el PDF del presupuesto con el mensaje de seguimiento, sin que nadie tenga que
acordarse. Si antes de esa hora el presupuesto se convierte en venta, el seguimiento se cancela solo.

**Why this priority**: es el pedido central del cliente y el que tiene impacto directo en ventas
grandes. Por sí solo ya entrega valor.

**Independent Test**: programar un seguimiento a 48 h sobre un presupuesto pendiente, adelantar el
reloj y verificar que se envió exactamente un mensaje con el PDF al teléfono indicado y que queda
visible en el presupuesto y en la pantalla Seguimientos; repetir convirtiendo el presupuesto en venta
antes de la hora y verificar que no se envía nada.

**Acceptance Scenarios**:

1. **Given** un presupuesto pendiente sin venta y WhatsApp listo para enviar, **When** el vendedor
   programa un seguimiento "en 7 días" al teléfono propuesto, **Then** el presupuesto muestra
   "Seguimiento programado para el {fecha y hora}" y la pantalla Seguimientos lo lista como
   *Programado*.
2. **Given** un seguimiento programado cuya hora llegó, **When** corre el envío automático, **Then** el
   cliente recibe la plantilla de seguimiento con el PDF del presupuesto, el seguimiento pasa a
   *Enviado* y el mensaje aparece en "Envíos anteriores" del presupuesto.
3. **Given** un seguimiento programado, **When** antes de la hora el presupuesto se convierte en venta,
   se rechaza, se acepta o se elimina, **Then** el seguimiento pasa a *Cancelado* con el motivo y no se
   envía nada.
4. **Given** un seguimiento programado, **When** el vendedor lo cancela o le cambia la fecha desde el
   presupuesto o desde la pantalla Seguimientos, **Then** el cambio queda registrado y el envío sigue
   la nueva indicación.
5. **Given** un presupuesto que ya tiene un seguimiento programado, **When** el vendedor intenta
   programar otro, **Then** el sistema le muestra el existente y le ofrece cambiarle la fecha en lugar
   de duplicarlo.

---

### User Story 2 - Regla automática para presupuestos que no pasaron a venta (Priority: P2)

El administrador activa en la configuración de Seguimientos la regla "a los N días de emitido, todo
presupuesto pendiente que no pasó a venta recibe un seguimiento" (con un importe mínimo opcional para
que sólo aplique a presupuestos grandes). Desde ese momento, cada presupuesto nuevo que cumpla la
condición recibe su seguimiento automático, sin que el vendedor haga nada.

**Why this priority**: es la mitad "regla" del pedido. Depende del motor de la US1, pero agrega
cobertura sin trabajo del vendedor.

**Independent Test**: activar la regla con N = 3 días e importe mínimo $1.000.000; emitir un
presupuesto de $2.000.000 y otro de $500.000; adelantar el reloj 3 días y verificar que sólo el primero
recibió el seguimiento.

**Acceptance Scenarios**:

1. **Given** la regla activa con N días, **When** se emite un presupuesto pendiente que cumple el
   importe mínimo, **Then** queda un seguimiento *Programado* para N días después de la emisión, con
   origen "Regla".
2. **Given** la regla activa, **When** se activa por primera vez, **Then** **no** se programan
   seguimientos para los presupuestos emitidos antes de la activación (no se le manda un mensaje de
   golpe a todo el histórico).
3. **Given** un presupuesto con un seguimiento programado a mano, **When** la regla también lo
   alcanza, **Then** no se crea un segundo seguimiento.
4. **Given** la regla activa, **When** el administrador la desactiva, **Then** los seguimientos de
   origen "Regla" todavía no enviados se cancelan con el motivo "Regla desactivada"; los programados a
   mano no se tocan.

---

### User Story 3 - Recordatorio anual de recambio de cartucho (Priority: P2)

El administrador marca el producto "Cartucho carbón activado CAG-10 H2O Natura" como **producto con
recambio cada 12 meses**. Desde ese momento, cada venta de ese producto programa un recordatorio para
el cliente de la venta, a los 12 meses. Cuando llega la fecha, el sistema le manda solo un mensaje
avisándole que le toca cambiar el cartucho. Además, el administrador puede sumar a mano clientes que
no figuran como compradores (por ejemplo, instalaciones viejas) y quitar a los que no quieren
recibirlo.

**Why this priority**: es el segundo caso pedido; valor recurrente, pero menos urgente que los
presupuestos grandes.

**Independent Test**: marcar un producto con recambio cada 12 meses, registrar una venta de ese
producto a un cliente con celular, adelantar el reloj 12 meses y verificar que se envió el
recordatorio; luego agregar a mano un cliente con fecha de recambio y verificar que también recibe el
suyo.

**Acceptance Scenarios**:

1. **Given** un producto con recambio cada 12 meses, **When** se registra una venta que lo incluye,
   **Then** queda un recordatorio *Programado* para el cliente de la venta a los 12 meses de la fecha
   de la venta, con origen "Compra".
2. **Given** un cliente con un recordatorio programado para ese producto, **When** vuelve a comprarlo
   antes de la fecha, **Then** el recordatorio existente se reprograma desde la nueva compra (no quedan
   dos).
3. **Given** que se marca un producto con recambio por primera vez, **When** el administrador elige
   "Incluir compras anteriores", **Then** se programan recordatorios para los clientes cuya última
   compra de ese producto más el intervalo cae en el futuro; las que ya quedaron en el pasado se listan
   para que el administrador decida si los suma con una fecha próxima.
4. **Given** un recordatorio enviado, **When** pasa el intervalo sin una nueva compra, **Then** se
   programa el siguiente recordatorio para un intervalo después (el aviso es anual mientras el cliente
   siga en la lista).
5. **Given** un cliente en la lista de recambio, **When** el administrador lo quita, **Then** sus
   recordatorios pendientes de ese producto se cancelan y no se vuelven a programar por compras
   futuras hasta que se lo vuelva a sumar.
6. **Given** una venta que generó un recordatorio, **When** la venta se elimina, **Then** el
   recordatorio que generó se cancela (y se recalcula desde la compra anterior válida, si existe).

---

### User Story 4 - Pantalla Seguimientos: ver y gestionar lo programado y lo enviado (Priority: P2)

Un vendedor o el administrador abre la pantalla Seguimientos y ve en una tabla todos los seguimientos y
recordatorios con su tipo, cliente, documento o producto, teléfono, fecha programada, origen y estado
(*Programado, Enviado, Entregado, Leído, Respondido, Cancelado, Fallido, Omitido*). Puede filtrar,
cancelar, cambiar la fecha, mandar ahora o reintentar un fallido. Ve si el cliente respondió y qué
respondió.

**Why this priority**: sin esta pantalla los envíos automáticos serían una caja negra; es la forma de
controlar qué salió y qué falló.

**Independent Test**: con seguimientos en distintos estados, verificar que la tabla los muestra, que
los filtros por estado/tipo/fecha funcionan y que cada acción cambia el estado sin recargar la página.

**Acceptance Scenarios**:

1. **Given** seguimientos programados, enviados, cancelados y fallidos, **When** se abre la pantalla,
   **Then** se ven todos con contadores por estado y se pueden filtrar.
2. **Given** un seguimiento *Fallido* (por ejemplo, "el número no tiene WhatsApp"), **When** se corrige
   el teléfono y se elige "Reintentar", **Then** se envía de nuevo y queda registrado como un nuevo
   intento.
3. **Given** un seguimiento enviado, **When** el cliente contesta por WhatsApp, **Then** el seguimiento
   muestra *Respondido* y el texto de la respuesta.
4. **Given** un seguimiento *Omitido* porque el cliente no tenía teléfono, **When** se carga un teléfono
   y se reprograma, **Then** vuelve a *Programado*.

---

### User Story 5 - Configuración de Seguimientos (Priority: P3)

El administrador configura en un solo lugar: la regla de presupuestos (activa, N días, importe
mínimo), los productos con recambio y su intervalo, la ventana horaria en la que se permite enviar, el
tope diario de envíos automáticos y la plantilla asignada a cada uso ("Seguimiento de presupuesto",
"Recordatorio de recambio"), pudiendo crear desde el CRM las dos plantillas sugeridas para enviarlas a
aprobación de Meta.

**Why this priority**: necesaria para encender las US2 y US3, pero los valores por defecto permiten
probar la US1 sin tocarla.

**Independent Test**: cambiar la ventana horaria a 10–18 h y programar un seguimiento para las 21 h;
verificar que sale a las 10 h del día siguiente.

**Acceptance Scenarios**:

1. **Given** la ventana horaria 9–20 h, **When** un seguimiento vence a las 22 h, **Then** se envía al
   comienzo de la ventana siguiente.
2. **Given** un tope diario de N envíos automáticos, **When** en un día vencen más de N, **Then** salen
   N y el resto se corre al día siguiente, en orden de vencimiento, sin perderse.
3. **Given** que falta asignar la plantilla de un uso, **When** vence un seguimiento de ese uso,
   **Then** no se envía, queda *Programado* con el aviso "Falta la plantilla aprobada" visible en la
   pantalla y se envía cuando se asigne.

---

### Edge Cases

- **Cliente sin teléfono utilizable** (sin celular, teléfono ni número en el nombre, o comodín
  "CONSUMIDOR FINAL"): la regla y la compra igual crean el seguimiento, pero al vencer queda *Omitido —
  sin teléfono* en la pantalla, para cargarlo y reprogramar.
- **Teléfono sin WhatsApp o rechazado por Meta**: *Fallido* con el motivo traducido; no se reintenta
  solo.
- **Meta no responde**: *Fallido — Meta no respondió*; no se reintenta solo (podría duplicar el
  mensaje), se reintenta a mano.
- **El cliente se dio de baja de los mensajes de marketing** (Meta lo informa al enviar): el seguimiento
  queda *Fallido — el cliente pidió no recibir promociones* y el cliente queda marcado "No enviar
  seguimientos"; no se le programan más hasta que alguien lo destilde.
- **Integración caída o WhatsApp sin configurar** (spec 119) cuando vencen: no se envía nada, los
  seguimientos siguen *Programados* y salen cuando vuelve (respetando el tope diario), salvo que el
  motivo de su envío ya no aplique.
- **Presupuesto que cambia de estado justo antes del envío**: la condición (pendiente, sin venta, no
  eliminado) se vuelve a verificar al momento de enviar, no sólo al programar.
- **Presupuesto editado después de programar**: se envía el PDF **vigente** al momento del envío, no el
  del momento en que se programó.
- **Presupuesto vencido (validez pasada) pero todavía pendiente**: el seguimiento se envía igual; un
  presupuesto vencido sigue siendo una venta posible.
- **El mismo cliente con varios seguimientos el mismo día** (por ejemplo, dos presupuestos): se envían
  todos; cada uno es un mensaje con su PDF.
- **Dos procesos de envío al mismo tiempo**: un seguimiento nunca se envía dos veces.
- **Producto con recambio que se desmarca**: los recordatorios pendientes de ese producto se cancelan
  con el motivo "Producto sin recambio".
- **Venta de un producto con recambio a un cliente comodín** ("CONSUMIDOR FINAL", "NO USAR MAS…",
  "ENVIOS"): **no** genera recordatorio — ese cliente agrupa a muchas personas distintas. Si el
  comprador real interesa, se lo agrega a mano a la lista.
- **Meta limita los mensajes de marketing a ese cliente** (tope por persona): *Fallido — Meta limitó los
  mensajes de marketing a este cliente*; reintentar antes de 24 h extiende el bloqueo, así que la acción
  Reintentar propone una fecha al menos 24 h posterior.
- **Se cambia el intervalo de un producto con recambio**: los recordatorios programados que nacieron de
  una compra se recalculan con el intervalo nuevo; los agregados a mano conservan su fecha.
- **Ventas importadas de Contagram e históricas**: no generan recordatorios por sí solas; sólo si se usa
  "Incluir compras anteriores" al marcar el producto.

## Requirements *(mandatory)*

### Functional Requirements

**Motor de seguimientos**

- **FR-001**: El sistema MUST registrar cada seguimiento con: tipo (*Seguimiento de presupuesto* o
  *Recordatorio de recambio*), cliente, documento o producto de origen, teléfono (si se eligió al
  programar), fecha y hora programada, origen (*Botón*, *Regla*, *Compra*, *Manual*), estado, quién lo
  programó y, si corresponde, motivo de cancelación u omisión y el mensaje de WhatsApp resultante.
- **FR-002**: El sistema MUST enviar automáticamente, sin aprobación humana, cada seguimiento
  *Programado* cuya fecha llegó, dentro de la ventana horaria configurada y hasta el tope diario (que
  cuenta los envíos automáticos del día, en hora de Argentina), en orden de fecha programada.
- **FR-003**: Antes de enviar, el sistema MUST volver a verificar que el motivo del seguimiento sigue
  vigente (presupuesto pendiente, sin venta y no eliminado; cliente no excluido; producto todavía con
  recambio) y, si no, cancelarlo con el motivo en lugar de enviarlo.
- **FR-004**: El sistema MUST garantizar que un seguimiento se envía como máximo una vez, aunque el
  proceso de envío corra superpuesto o se reinicie a mitad de camino.
- **FR-005**: Cada envío MUST quedar registrado en el historial de mensajes de WhatsApp existente (spec
  117) con su estado real posterior (enviado, entregado, leído, fallido) y visible en "Envíos
  anteriores" del documento cuando lo hay.
- **FR-006**: El teléfono de destino MUST ser el elegido al programar (botón) o, si no se eligió, el
  propuesto para el cliente al momento del envío con el mismo criterio del envío manual (celular →
  teléfono → contactos → número escrito en el nombre), normalizado a `+54 9`. Si no hay ninguno
  confiable, el seguimiento queda *Omitido — sin teléfono*.
- **FR-007**: El sistema MUST NOT reintentar automáticamente un envío fallido; el reintento es una
  acción manual.
- **FR-008**: Cuando Meta informe que el cliente pidió no recibir mensajes de marketing, el sistema MUST
  marcar al cliente como "No enviar seguimientos" y no programarle ni enviarle más seguimientos hasta
  que un usuario lo desmarque.

**Seguimiento de presupuestos**

- **FR-010**: Desde el menú de fila y el detalle de un presupuesto pendiente sin venta, un usuario con
  permiso MUST poder programar un seguimiento eligiendo "en 48 h", "en 72 h", "en 7 días" o una fecha y
  hora, el teléfono (mismo selector y normalización que el envío manual, con `+54 9` fijo) y el nombre
  para el saludo, viendo la vista previa del mensaje.
- **FR-011**: Un presupuesto MUST tener como máximo un seguimiento *Programado* a la vez; si ya existe,
  la acción ofrece cambiar su fecha o cancelarlo.
- **FR-012**: El detalle del presupuesto MUST mostrar el seguimiento programado (fecha, teléfono, quién
  lo programó) con acciones Cambiar fecha y Cancelar, y los seguimientos ya enviados en "Envíos
  anteriores".
- **FR-013**: El mensaje de seguimiento de presupuesto MUST llevar el PDF vigente del presupuesto como
  documento adjunto y poder incluir, además de los datos ya disponibles en la spec 117 (cliente, número,
  fecha, total, negocio, vendedor), la cantidad de días desde la emisión.
- **FR-014**: Convertir el presupuesto en venta, cambiar su estado a Rechazado o Aceptado, o eliminarlo
  MUST cancelar sus seguimientos programados, con el motivo correspondiente.
- **FR-015**: La configuración MUST permitir activar una regla "a los N días de la emisión, si el
  presupuesto sigue pendiente y sin venta", con N entre 1 y 90 y un importe mínimo opcional del total.
- **FR-016**: La regla MUST aplicar sólo a presupuestos emitidos desde su activación, MUST NOT duplicar
  un seguimiento ya programado para el mismo presupuesto y genera como máximo un seguimiento por
  presupuesto.
- **FR-016b**: Los seguimientos que nacen de una fecha (regla y recambio) se programan a las 10:00 hora
  de Argentina de ese día; los del botón guardan la hora exacta elegida. En todos los casos, si la hora
  cae fuera de la ventana de envío, sale al comienzo de la ventana siguiente.
- **FR-017**: Desactivar la regla MUST cancelar los seguimientos de origen "Regla" todavía no enviados;
  los de origen "Botón" no se tocan.

**Recordatorio de recambio**

- **FR-020**: La configuración MUST permitir marcar productos como "con recambio" con un intervalo en
  meses (1 a 36), y desmarcarlos.
- **FR-021**: Cada venta (no eliminada) que incluya un producto con recambio MUST programar un
  recordatorio para el cliente de la venta a la **fecha de emisión** de la venta más el intervalo, salvo
  que el cliente esté excluido de ese producto, marcado "No enviar seguimientos" o sea un cliente comodín
  ("CONSUMIDOR FINAL", "NO USAR MAS…", "ENVIOS"). Aplica a ventas de cualquier origen (manual, desde
  presupuesto, Mercado Libre, Tiendanube).
- **FR-021b**: Cambiar el intervalo de un producto con recambio MUST recalcular los recordatorios
  programados de origen "Compra"; los de origen "Manual" conservan su fecha.
- **FR-022**: Un cliente MUST tener como máximo un recordatorio *Programado* por producto con recambio;
  una compra nueva reprograma el existente desde la fecha de esa compra.
- **FR-023**: Al marcar un producto con recambio, el administrador MUST poder elegir "Incluir compras
  anteriores": se programan recordatorios desde la última compra de cada cliente cuando esa fecha más el
  intervalo cae en el futuro, y se le listan los clientes cuyo recambio ya está vencido para que decida,
  uno por uno o todos juntos, si los suma con una fecha próxima.
- **FR-024**: El administrador MUST poder agregar a mano un cliente a la lista de recambio de un producto
  con la fecha del próximo recordatorio (y opcionalmente el teléfono), y quitarlo; quitarlo cancela sus
  recordatorios pendientes de ese producto y lo excluye de los que generarían compras futuras hasta que
  se lo vuelva a sumar.
- **FR-025**: Al enviarse un recordatorio, el sistema MUST programar el siguiente para un intervalo
  después, mientras el cliente siga en la lista y el producto siga con recambio.
- **FR-026**: Si una venta que originó un recordatorio se elimina (las ventas no tienen anulación: se eliminan con borrado lógico), ese recordatorio MUST
  cancelarse y recalcularse desde la compra válida anterior del mismo cliente y producto, si la hay.
- **FR-027**: El mensaje de recambio MUST poder incluir el nombre del cliente, el nombre del producto y
  la fecha de la última compra. No lleva PDF.

**Pantalla Seguimientos**

- **FR-030**: Una pantalla Seguimientos MUST listar todos los seguimientos en una tabla con carga desde
  el servidor, filtros por estado, tipo, origen, cliente y rango de fecha programada, contadores por
  estado, selector y reordenamiento de columnas y estado guardado (mismas reglas que el resto de los
  listados).
- **FR-031**: Desde la tabla, un usuario con permiso MUST poder: cancelar, cambiar la fecha, enviar ahora
  (respetando las verificaciones de FR-003; ignora la ventana horaria y no cuenta para el tope diario,
  porque es una decisión de una persona), reintentar un fallido u omitido (pudiendo corregir el
  teléfono) y abrir el documento de origen — todo en modales y sin recargar la página.
- **FR-031b**: Desde la tabla, un usuario con permiso MUST poder marcar y desmarcar a un cliente como
  "No enviar seguimientos"; marcarlo cancela sus seguimientos programados.
- **FR-032**: La pantalla MUST mostrar, para cada seguimiento enviado, si el cliente respondió por
  WhatsApp después del envío, con el texto de la respuesta (de los mensajes entrantes que ya guarda la
  spec 117). Cuenta como respuesta el primer mensaje entrante del mismo teléfono dentro de los 7 días
  posteriores al envío y antes de otro seguimiento enviado a ese teléfono.
- **FR-034**: Reintentar un seguimiento *Fallido* u *Omitido* MUST crear un seguimiento nuevo vinculado
  al anterior, que conserva su estado como registro del intento.
- **FR-035**: La pantalla Seguimientos MUST estar en el sidebar en Mensajería → Seguimientos (desplegable propio que comparte con la bandeja del bot de Mercado Libre); la
  configuración del módulo es una pestaña de esa pantalla visible sólo para Admin.
- **FR-033**: La pantalla MUST tener una sección de lista de recambio por producto: clientes, fecha de la
  última compra, próximo recordatorio, y las acciones de agregar y quitar.

**Configuración**

- **FR-040**: La configuración de Seguimientos (sólo Admin) MUST incluir: regla de presupuestos (activa,
  N días, importe mínimo), productos con recambio e intervalo, ventana horaria de envío (hora desde y
  hasta, días de la semana; por defecto 9 a 20 h, lunes a sábado, hora de Argentina) y tope diario de
  envíos automáticos (por defecto 100).
- **FR-041**: La configuración de WhatsApp existente MUST sumar los usos "Seguimiento de presupuesto"
  (plantilla con encabezado documento) y "Recordatorio de recambio" (plantilla sin documento), con su
  asignación de plantilla y datos por variable, y ofrecer crear las dos plantillas sugeridas en categoría
  Marketing.
- **FR-042**: Si al asignar o sincronizar, Meta informa que la plantilla de un uso cambió de categoría o
  fue pausada/rechazada, el sistema MUST mostrarlo en la configuración y en la pantalla Seguimientos, y
  no enviar con una plantilla no aprobada.

**Permisos y visibilidad**

- **FR-050**: La función MUST estar disponible sólo con WhatsApp configurado (credenciales cargadas; revisado por la spec 119, antes "función avanzada WhatsApp activa").
- **FR-051**: El sistema MUST incorporar los permisos "Ver seguimientos" y "Gestionar seguimientos"
  (programar, cancelar, reprogramar, enviar ahora, reintentar). Programar desde un presupuesto requiere
  además poder ver ese presupuesto. La configuración, la regla y la lista de recambio son sólo Admin.
  Los permisos nuevos no se asignan por defecto a ningún rol además de Admin.

### Key Entities *(include if feature involves data)*

- **Seguimiento**: un envío programado por WhatsApp. Tipo, cliente, origen del documento (presupuesto o
  venta que lo originó), producto (si es recambio), teléfono elegido, nombre para el saludo, fecha y hora
  programada, origen (Botón/Regla/Compra/Manual), estado (Programado, Enviado, Cancelado, Fallido,
  Omitido; el detalle Entregado/Leído/Respondido sale del mensaje asociado), motivo, intento anterior
  (para reintentos), mensaje de WhatsApp asociado, quién lo creó y quién lo modificó por última vez.
- **Configuración de Seguimientos**: fila única con la regla de presupuestos, la ventana horaria, el
  tope diario y la fecha de activación de la regla.
- **Producto con recambio**: un producto marcado con su intervalo en meses.
- **Integrante de la lista de recambio**: la relación cliente ↔ producto con recambio: fecha de la última
  compra, próxima fecha, si fue agregado a mano o por compra, y si está excluido.
- **Cliente** (existente): suma la marca "No enviar seguimientos" con su fecha y motivo.
- **Uso de plantilla / Mensaje de WhatsApp** (existentes, spec 117): se suman dos usos y nuevos datos de
  variable; los mensajes enviados por un seguimiento quedan con su origen.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Un vendedor programa el seguimiento de un presupuesto en menos de 30 segundos y sin salir
  del presupuesto.
- **SC-002**: El 100 % de los seguimientos programados cuyo motivo sigue vigente salen dentro de los 15
  minutos de su hora (o del comienzo de la ventana horaria siguiente), sin intervención humana.
- **SC-003**: Ningún presupuesto convertido en venta, rechazado, aceptado o eliminado recibe un
  seguimiento después de ese cambio.
- **SC-004**: Ningún seguimiento se envía dos veces, aun con el envío automático corriendo superpuesto.
- **SC-005**: Activar la regla o marcar un producto con recambio no envía mensajes a clientes del
  histórico sin una acción explícita del administrador.
- **SC-006**: Cada envío fallido u omitido queda visible con un motivo comprensible y puede reintentarse
  en menos de 1 minuto desde la pantalla Seguimientos.
- **SC-007**: El administrador puede responder en menos de 1 minuto "¿qué salió ayer, a quién, y quién
  contestó?" desde la pantalla Seguimientos.

## Assumptions

- La integración de WhatsApp de la spec 117 está configurada y con plantillas aprobadas. Para mandarles
  a clientes reales hace falta la **línea propia de Pompei**: hoy producción usa la línea de prueba de
  BL Studio, "sólo para pruebas internas".
- Las plantillas de Seguimiento se aprueban en Meta como **Marketing** (más caras por mensaje que las de
  Utilidad, con baja voluntaria del cliente y tope de mensajes de marketing por persona que fija Meta).
- El envío automático corre en el servidor de forma periódica (al menos cada 5 minutos).
- "Pendiente" usa el estado del presupuesto (pendiente, sin venta). Un presupuesto vencido pero pendiente
  sigue recibiendo seguimiento.
- La hora de referencia es la de Argentina (UTC-3).
- El recordatorio de recambio es anual (o del intervalo configurado) mientras el cliente siga en la
  lista; no hay serie de recordatorios dentro del mismo intervalo.
- No se agregan registros de auditoría (`logs_auditoria`) para este módulo: el historial de
  seguimientos y de mensajes ya es su trazabilidad; la auditoría queda reservada a stock y precio
  (decisión del usuario, 08/12/2026).
- Fuera de alcance: bandeja de conversación para responder desde el CRM, secuencias de varios mensajes
  sobre un mismo presupuesto por regla, envíos masivos a una lista arbitraria de clientes (campañas),
  seguimientos de ventas impagas o de otros documentos, y el envío del recordatorio por otro canal (mail).
