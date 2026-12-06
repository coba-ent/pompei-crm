# Feature Specification: Planificaciones de Venta (Instalación / Envío / Otro)

**Feature Branch**: `107-planificaciones-ventas`

**Created**: 2026-09-19

**Status**: Draft

**Input**: User description: "Módulo de Planificaciones (eventos de Instalación / Envío / Otro) asociables a una Venta. Nueva entidad Planificación con tipo, estado, fecha, dirección, responsable, notas. Venta opcional. Nueva entidad Técnico con ABM propia. Reutilizar Transportista existente. Cumplir especificaciones de diseño obligatorias del proyecto. Fuera de alcance: la vista de Calendario (spec posterior)."

## Contexto y política

Una Venta del negocio suele ir acompañada de trabajo físico posterior: una **instalación** en el
domicilio del cliente, un **envío** de la mercadería, o ambos. Hoy ese trabajo no queda registrado en
ningún lado del CRM: se coordina por fuera (teléfono, papel, memoria), así que no hay forma de saber
qué hay planificado para mañana, quién lo hace, ni si ya se hizo.

Esta feature agrega esa capa de planificación, **sin tocar** lo fiscal ni el stock.

> **Funcionalidad propia, sin relevamiento de Contagram.** No existe `docs/informe_contagram_planificaciones.md`
> ni capturas de esta pantalla: Contagram no tiene (o no se relevó) un equivalente. Según el cambio de
> política del 19/09/2026 documentado en `docs/documentacion_principal_crm.md §3.6ter`, la
> funcionalidad nueva sin contraparte relevada **no exige fidelidad estructural a Contagram**: se
> diseña con criterio propio. El principio rector sigue vigente para todo módulo que sí tiene informe.

**Qué NO es una Planificación** (deslindes contra entidades existentes):

- **No es un Remito.** El Remito es el *documento* de entrega de mercadería (imprimible, con ítems y
  cantidades). La Planificación es el *evento agendado* (cuándo, quién, dónde). Un envío planificado
  puede terminar generando un Remito, pero son cosas distintas y esta spec **no** las vincula
  automáticamente.
- **No mueve stock.** Ni al crear, ni al completar, ni al cancelar. Igual que el Remito, y por el
  mismo motivo: el stock se afecta al vender (regla crítica de §11 del doc principal).
- **No es fiscal.** Sin CAE, sin ARCA, sin importes.

## Clarifications

### Session 2026-09-19

- Q: Una Planificación de tipo Envío, ¿debe poder abarcar varias ventas a la vez (el camión sale el
  jueves y entrega 5 ventas en la misma vuelta)? → A: **Varias ventas por evento** — la relación
  Planificación↔Venta es **muchos a muchos**. Un evento puede agrupar varias ventas, y una venta
  puede tener varias planificaciones (ej. un envío y una instalación).
- Q: ¿La dirección se precarga cuando el evento agrupa varias ventas de clientes distintos? → A: se
  precarga sólo cuando hay **exactamente una** venta asociada; con varias queda a cargo del usuario
  (típicamente una descripción de la zona o recorrido).
- Q: ¿Borrado físico o soft delete? → A: **borrado físico con confirmación** — la planificación no es
  documento fiscal ni contable, por lo que el principio III de la constitución no la alcanza.
- Q: ¿Control de solapamiento de agenda por técnico? → A: **no**, fuera de alcance por decisión
  consciente; se permite que un técnico tenga dos eventos simultáneos.

### Session 2026-12-05 — Ampliación: planificar desde la emisión de la Venta (US6)

Pedido del usuario tras la validación manual: poder dejar configurada la planificación **en el mismo
momento de emitir la venta**, sin tener que entrar después al detalle. Restricción explícita: la
pantalla de Nueva Venta ya está saturada y los usuarios están acostumbrados a ella — **no se agregan
inputs al formulario**, sólo un botón que abre un modal opcional.

- Q: ¿Dónde va el botón? → A: **debajo del campo "Métodos de Envío"** del formulario de venta, que es
  donde conceptualmente encaja el envío/instalación. Nada más cambia en la pantalla.
- Q: ¿Cuándo se graba la planificación? → A: **al guardar la venta**, en la misma operación (con
  Guardar y con Cobrar). El modal sólo retiene los datos; si la venta no se guarda, no queda una
  planificación huérfana.
- Q: ¿También en Editar Venta? → A: **no, sólo en Nueva Venta.** Para ventas existentes ya está la
  sección Planificaciones del detalle, que permite varias y su edición.
- Q: ¿Spec nueva o ampliación? → A: ampliación de esta spec 107 (la rama no está mergeada).

### Session 2026-12-05 — Correcciones surgidas de la validación manual (T044)

- **FR-019 no se cumplía al editar**: una planificación con técnico inactivo se abría con "Sin
  técnico" y al guardar sin tocar nada se borraba el técnico. Se precisa FR-019 (ver abajo).
- **FR-007 no se cumplía en repartos**: al sumar ventas quedaba el domicilio del primer cliente; y
  desde el Calendario nunca precargaba. Se precisa FR-007 (ver abajo).
- **Hora**: el `<input type="time">` nativo mostraba a.m./p.m. según el locale del navegador (mismo
  problema de fondo que la regla 6 de fechas). Pasa a texto `HH:MM` 24 h con normalización.
- **Calendario**: contraste insuficiente para los usuarios (personas mayores confundían los grises
  del template); se refuerza grilla, encabezados, números de día, hoy y colores de evento (spec 108).

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Agendar una instalación o un envío desde la Venta (Priority: P1)

Un vendedor termina de cargar una venta de, por ejemplo, un termotanque. El cliente pide que se lo
instalen el jueves. El vendedor entra al detalle de esa venta, y en la sección **Planificaciones**
agrega un evento: tipo Instalación, fecha jueves, técnico asignado, dirección (que viene precargada
con el domicilio del cliente pero puede corregir), y una nota con la referencia del timbre. Queda
guardado, visible en la venta, en estado Pendiente.

**Why this priority**: Es el caso de uso que motiva todo el módulo y el único imprescindible. Sin
esto no hay nada; con sólo esto ya hay valor real (queda registrado qué hay que hacer y para cuándo).

**Independent Test**: Se puede probar completo entrando a una venta existente, agregando una
planificación de tipo Instalación, y verificando que queda listada en la sección de la venta con sus
datos. No requiere Calendario ni ABM de técnicos previos (el técnico puede quedar sin asignar).

**Acceptance Scenarios**:

1. **Given** una venta existente con un cliente que tiene domicilio cargado, **When** el usuario abre
   el modal de nueva planificación desde el detalle de la venta, **Then** la venta queda asociada
   automáticamente y el campo dirección viene precargado con el domicilio del cliente y es editable.
2. **Given** el modal de nueva planificación abierto, **When** el usuario completa tipo Instalación,
   fecha y guarda, **Then** la planificación se crea en estado Pendiente, la tabla de la sección se
   actualiza sin recargar la página, y se muestra una notificación de éxito.
3. **Given** una planificación creada sobre una venta, **When** se corrige el domicilio de entrega en
   la planificación, **Then** la ficha del cliente **no** se modifica.
4. **Given** el modal abierto, **When** el usuario intenta guardar sin fecha o sin tipo, **Then** se
   muestran los errores de validación en el modal sin recargar la página y sin crear nada.

---

### User Story 2 - Registrar que la instalación/envío ya se hizo (Priority: P1)

Al día siguiente de la instalación, quien coordina entra a la planificación y la marca como
**Realizada**. Si en cambio el cliente canceló, la marca como **Cancelada** dejando la nota del
motivo. La planificación no se borra: queda el registro histórico de que estuvo agendada.

**Why this priority**: Sin cierre del ciclo, la lista de planificaciones crece indefinidamente y deja
de servir para saber "qué falta hacer" — que es justamente para lo que se agenda. Es tan P1 como
crear el evento.

**Independent Test**: Sobre una planificación en estado Pendiente, cambiarla a Realizada y verificar
que el estado persiste y se distingue visualmente. Testeable sin Calendario.

**Acceptance Scenarios**:

1. **Given** una planificación Pendiente, **When** el usuario la edita y la marca Realizada, **Then**
   el estado queda guardado y la fila lo refleja sin recargar la página.
2. **Given** una planificación Realizada, **When** el usuario la vuelve a Pendiente, **Then** el
   cambio se permite (los estados no son de una sola vía).
3. **Given** una planificación Cancelada, **When** se consulta la lista, **Then** sigue visible y
   distinguible de las Pendientes y Realizadas.

---

### User Story 3 - Administrar el padrón de Técnicos (Priority: P2)

El negocio trabaja con un conjunto estable de técnicos (propios y contratados). Un usuario con
permiso entra a la pantalla de Técnicos y da de alta uno nuevo con su nombre y teléfono, edita el de
otro que cambió de número, o marca como inactivo al que dejó de trabajar — sin que eso rompa las
planificaciones históricas donde ya figura.

**Why this priority**: Es la diferencia explícita pedida contra Transportista (que es sólo un nombre
con alta al vuelo). Pero la US1 funciona con el técnico sin asignar o dado de alta al vuelo, así que
la pantalla de ABM puede llegar en segundo lugar.

**Independent Test**: Entrar a la pantalla de Técnicos, dar de alta uno, editarlo, desactivarlo.
Verificar que el desactivado ya no aparece como opción en planificaciones nuevas pero sigue
mostrándose en las viejas que lo tenían.

**Acceptance Scenarios**:

1. **Given** la pantalla de Técnicos, **When** el usuario da de alta un técnico con nombre y
   teléfono, **Then** queda disponible para asignar en planificaciones nuevas.
2. **Given** un técnico asignado a planificaciones existentes, **When** se lo marca inactivo,
   **Then** deja de ofrecerse en el selector de planificaciones nuevas pero las planificaciones que
   ya lo tenían siguen mostrándolo.
3. **Given** un técnico asignado a al menos una planificación, **When** el usuario intenta
   eliminarlo, **Then** el sistema lo impide y explica que tiene planificaciones asociadas
   (mismo criterio que una cuenta de tesorería con operaciones, §11 del doc principal).

---

### User Story 4 - Agrupar varias ventas en un mismo reparto (Priority: P2)

El jueves sale el camión a repartir. Quien coordina crea **una** planificación de tipo Envío para esa
fecha, con el transportista asignado, y le asocia las cinco ventas que se entregan en esa vuelta. En
el detalle de cada una de esas cinco ventas aparece ese mismo envío. Si una de las entregas se cae,
saca esa venta del evento sin tocar las otras cuatro.

**Why this priority**: Es el modo real en que se reparte (una salida, varias entregas). Cargar cinco
eventos separados para el mismo camión sería registro duplicado y ruido en el calendario. No es P1
porque la US1 ya entrega valor con un evento por venta.

**Independent Test**: Crear un evento de Envío, asociarle varias ventas, verificar que aparece en el
detalle de todas ellas, y quitar una comprobando que el resto queda intacto.

**Acceptance Scenarios**:

1. **Given** un evento de Envío con tres ventas asociadas, **When** se consulta el detalle de
   cualquiera de las tres, **Then** el evento aparece en la sección Planificaciones de las tres.
2. **Given** un evento con varias ventas, **When** se abre el formulario, **Then** la dirección
   **no** viene precargada (hay más de un cliente) y queda a cargo del usuario.
3. **Given** un evento con tres ventas, **When** se quita una de ellas, **Then** el evento sigue
   existiendo con las otras dos y la venta quitada deja de mostrarlo.
4. **Given** un evento con una sola venta asociada, **When** se quita esa venta, **Then** el evento
   sigue existiendo como planificación sin ventas (no se elimina solo).

---

### User Story 5 - Planificación suelta, sin venta asociada (Priority: P3)

Un usuario necesita agendar una visita técnica de presupuestación, o una instalación de garantía que
no corresponde a una venta nueva. Crea la planificación sin asociarla a ninguna venta: completa
tipo, fecha, dirección y responsable a mano.

**Why this priority**: Es el caso que habilita el Calendario como pantalla de gestión autónoma (spec
siguiente), pero no es necesario para el flujo principal venta→instalación. El modelo de datos debe
soportarlo desde el arranque (venta opcional) aunque la UI de alta suelta pueda ser mínima en esta
spec.

**Independent Test**: Crear una planificación sin venta y verificar que se guarda, se lista y se
puede editar igual que una asociada.

**Acceptance Scenarios**:

1. **Given** el formulario de planificación sin venta asociada, **When** el usuario completa los
   campos obligatorios y guarda, **Then** la planificación se crea sin venta y sin cliente.
2. **Given** una planificación sin venta, **When** se la consulta, **Then** no se muestra ningún
   enlace a venta ni datos de cliente vacíos que confundan.

---

### User Story 6 - Dejar planificada la instalación/envío al emitir la Venta (Priority: P2)

El vendedor está cargando una venta nueva y el cliente ya le dice "me lo instalan el jueves a la
mañana". En vez de guardar la venta, entrar al detalle y recién ahí agendar, debajo de "Métodos de
Envío" toca **Agendar instalación / envío**: se abre el mismo modal de planificación de siempre (sin
el selector de ventas, porque la venta es la que está cargando), completa tipo, fecha, técnico, y
confirma. El botón pasa a mostrar un resumen ("Instalación · jueves 10/12 09:00 — Mauricio") con
opciones de editar o quitar. Al guardar (o cobrar) la venta, la planificación se crea asociada a
ella. Si no toca el botón, la venta se emite exactamente igual que hoy.

**Why this priority**: ahorra el segundo paso en el caso más común (venta con instalación), pero el
flujo desde el detalle (US1) ya cubre la necesidad. No toca el resto de la pantalla de venta.

**Independent Test**: emitir una venta nueva con la planificación cargada desde el botón y verificar
que en su detalle aparece la planificación asociada; emitir otra sin tocar el botón y verificar que
se comporta igual que antes.

**Acceptance Scenarios**:

1. **Given** la pantalla Nueva Venta, **When** el usuario la abre, **Then** la única diferencia
   visible respecto de hoy es el botón "Agendar instalación / envío" debajo de Métodos de Envío.
2. **Given** un cliente con domicilio elegido en la venta, **When** se abre el modal, **Then** la
   dirección viene precargada con ese domicilio y es editable; sin cliente elegido, arranca vacía.
3. **Given** el modal completo, **When** el usuario confirma, **Then** **no se graba nada** todavía:
   el botón muestra el resumen con opciones Editar y Quitar.
4. **Given** una planificación confirmada en el modal, **When** se guarda la venta (Guardar o
   Cobrar), **Then** se crea la venta y una planificación Pendiente asociada a ella, en una sola
   operación, y aparece en la sección Planificaciones del detalle.
5. **Given** datos de planificación inválidos (ej. hora mal escrita), **When** se guarda la venta,
   **Then** no se guarda **ni la venta ni la planificación**, y el modal se reabre con el error junto
   al campo.
6. **Given** que el usuario no tocó el botón, o tocó Quitar, **When** guarda la venta, **Then** el
   comportamiento es idéntico al actual y no se crea ninguna planificación.
7. **Given** un usuario sin permiso de crear planificaciones, **When** abre Nueva Venta, **Then** no
   ve el botón.

---

### Edge Cases

- **Venta eliminada (soft delete) con planificaciones asociadas**: las planificaciones deben seguir
  existiendo y ser consultables; no deben quedar apuntando a una venta inexistente ni romper el
  listado. Un evento que agrupaba varias ventas no se ve afectado en las restantes.
- **Cliente sin domicilio cargado**: el campo dirección arranca vacío y editable, sin error.
- **Evento con varias ventas de clientes distintos**: la dirección no se precarga (no hay un único
  domicilio correcto); la sección del detalle de cada venta muestra el evento igual.
- **Evento que se queda sin ventas asociadas**: sigue existiendo como planificación suelta; el
  sistema no lo elimina automáticamente.
- **Planificación con fecha en el pasado**: se permite (se puede cargar algo que ya pasó, para dejar
  registro). No se bloquea ni se advierte.
- **Técnico o transportista asignado a un tipo que no le corresponde**: el sistema no debe permitir
  asignar transportista a una Instalación ni técnico a un Envío por accidente — ver FR-008 para la
  regla exacta.
- **Dos planificaciones del mismo técnico el mismo día y horario**: se permite (el sistema no hace
  control de agenda/solapamiento en esta spec). Documentado como decisión, no como omisión.
- **Planificación asociada a una venta cuyo cliente cambió de domicilio después**: la dirección de la
  planificación es un snapshot editable; no se actualiza retroactivamente.

- **(US6) La venta no se llega a guardar** (error de validación, falla de red, el usuario cancela):
  no se crea ninguna planificación. Si en el modal se dio de alta un técnico o transportista al vuelo,
  ese alta del catálogo sí queda (es inmediata, igual que hoy desde cualquier modal) — no es una
  planificación huérfana, es un nombre más en el padrón.
- **(US6) Doble clic / reintento de Guardar** (mismo `submit_token`): no se crea una segunda
  planificación, igual que no se crea una segunda venta.
- **(US6) Se cambia el cliente de la venta después de confirmar el modal**: la dirección ya confirmada
  **no** se reescribe sola (puede haber sido editada a mano); el usuario la corrige con Editar si hace
  falta.

## Requirements *(mandatory)*

### Functional Requirements

**Entidad Planificación**

- **FR-001**: El sistema MUST permitir crear una Planificación con: tipo (Instalación / Envío /
  Otro), fecha, estado, dirección, responsable, técnico, transportista y notas.
- **FR-002**: El campo **tipo** MUST ser obligatorio y limitarse a los valores Instalación, Envío u
  Otro.
- **FR-003**: El campo **fecha** MUST ser obligatorio. El sistema MUST permitir además registrar una
  **hora** opcional (un evento puede estar agendado "el jueves" sin hora definida).
- **FR-004**: El campo **estado** MUST ser obligatorio, limitarse a Pendiente / Realizada /
  Cancelada, y arrancar en **Pendiente** al crear.
- **FR-005**: Los cambios de estado MUST ser libres en cualquier dirección (no es una máquina de
  estados de una sola vía).
- **FR-006**: La **asociación a Ventas** MUST ser opcional y **múltiple**: una Planificación puede
  estar asociada a cero, una o varias Ventas, y una Venta puede tener varias Planificaciones (por
  ejemplo un envío y una instalación). Un evento de reparto que entrega cinco ventas en la misma
  vuelta se registra como **una** planificación con esas cinco ventas asociadas.
- **FR-007**: Cuando la Planificación tiene **exactamente una** Venta asociada, el sistema MUST
  precargar la **dirección** con el domicilio del cliente de esa venta, dejándola **editable**.
  Cuando tiene varias (o ninguna), la dirección MUST quedar vacía y a cargo del usuario. Editarla
  MUST NOT modificar la ficha de ningún cliente. *(Precisión 05/12/2026)*: la regla MUST aplicarse
  al **agregar o quitar** ventas en el modal, venga de donde venga (detalle de Venta o Calendario):
  al pasar de una a varias, la dirección precargada se vacía; al volver a una, se precarga la de esa
  venta. Una dirección **escrita por el usuario** (distinta de la precargada) MUST respetarse y no
  pisarse. Al abrir una planificación existente para editar, la dirección guardada MUST NOT
  modificarse.
- **FR-007a**: El sistema MUST permitir agregar y quitar ventas de una Planificación existente sin
  recrearla, y MUST mostrar en el evento cuántas ventas agrupa y de qué clientes.
- **FR-008**: El sistema MUST vincular técnico y transportista al tipo de evento: **Técnico** aplica
  a Instalación, **Transportista** aplica a Envío. Para el tipo Otro, ambos MUST estar disponibles.
  Ambos campos son **opcionales** en todos los casos (se puede agendar sin saber todavía quién va).
- **FR-009**: El **responsable** MUST ser un usuario del sistema y es opcional.
- **FR-010**: El sistema MUST permitir eliminar una Planificación. Las Planificaciones **no** son
  documentos fiscales ni contables, por lo que el borrado físico es aceptable — pero MUST pedir
  confirmación al usuario antes de eliminar.
- **FR-011**: Una Planificación MUST NOT generar ningún movimiento de stock, movimiento de tesorería,
  ni comprobante fiscal, en ninguno de sus estados.

**Sección en el detalle de Venta**

- **FR-012**: El detalle de una Venta MUST incluir una sección **Planificaciones**, estructuralmente
  análoga a las secciones existentes de Cobranzas y Remitos, con las columnas: Id · Fecha · Tipo ·
  Estado · Responsable/Asignado · Dirección · acciones de fila.
  *(Precisión 05/12/2026)*: la columna Responsable/Asignado MUST mostrar el **asignado** (técnico en
  Instalación, transportista en Envío, el que haya en Otro) y debajo, más chico, el responsable;
  "Sin asignar" si no hay ninguno.
- **FR-013**: La sección MUST ofrecer un botón de alta que abre el modal de nueva planificación ya
  asociada a esa venta.
- **FR-014**: Las acciones de fila MUST incluir editar y eliminar. *(Precisión 05/12/2026)*: todo menú de acciones
  (fila del detalle, evento del Calendario, modal "Ver") MUST ofrecer además, a un clic y sin pasar
  por Editar, completar —con el verbo del tipo: "Marcar como enviado" / "Marcar como instalado" /
  "Marcar como realizado"—, "Cancelar" y "Volver a pendiente", según el estado actual. La etiqueta
  del estado realizado MUST leerse "Enviado" / "Instalado" / "Realizada" según el tipo.
- **FR-015**: El alta, la edición y la eliminación MUST realizarse por modal + AJAX, actualizando la
  tabla en el lugar, **sin recargar la página** en ningún caso.
- **FR-016**: El estado MUST distinguirse visualmente en la tabla (Pendiente / Realizada /
  Cancelada), para poder barrer la lista de un vistazo.

**Entidad Técnico (ABM propia)**

- **FR-017**: El sistema MUST proveer una pantalla de administración de Técnicos con listado, alta,
  edición y eliminación.
- **FR-018**: Un Técnico MUST tener: nombre (obligatorio), teléfono (opcional), especialidad
  (opcional) y un indicador de activo/inactivo.
- **FR-019**: El selector de técnico en Planificaciones MUST ofrecer sólo los técnicos **activos**;
  las planificaciones que ya referencian a un técnico inactivo MUST seguir mostrándolo correctamente.
  *(Precisión 05/12/2026)*: esto incluye el **formulario de edición**: el técnico inactivo asignado
  MUST verse seleccionado (marcado "(inactivo)") y guardar sin tocarlo MUST conservarlo. Ese técnico
  MUST NOT ofrecerse en el alta de otra planificación.
- **FR-020**: El sistema MUST impedir eliminar un Técnico que tenga Planificaciones asociadas,
  informando el motivo.
- **FR-021**: El acceso a la pantalla de Técnicos MUST estar sujeto al sistema de permisos existente.

**Transportista (reutilización)**

- **FR-022**: El sistema MUST reutilizar la entidad **Transportista existente** (`transportistas`,
  spec 064). MUST NOT crearse una entidad ni tabla nueva de transportistas.
- **FR-023**: El selector de transportista en Planificaciones MUST permitir el alta al vuelo, igual
  que en el formulario de Remito (Transportista sigue siendo sólo un nombre, sin ABM propia).

**Cumplimiento de las especificaciones de diseño obligatorias (CLAUDE.md)**

- **FR-024**: Todo listado (Planificaciones, Técnicos) MUST usar DataTables con procesamiento
  server-side vía AJAX. MUST NOT usar tablas estáticas renderizadas en la vista.
- **FR-025**: Toda alta, edición y eliminación MUST usar modales Bootstrap + AJAX, sin recarga de
  página.
- **FR-026**: Toda notificación de éxito, error o advertencia MUST usar las alertas toast del
  template. MUST NOT usar alerts nativos del navegador ni mensajes flash con recarga.
- **FR-027**: Todo selector de datos dinámicos (Técnico, Transportista, Responsable, Venta) MUST usar
  el componente de select con buscador del template, con el contenedor del desplegable apuntando al
  modal cuando esté dentro de uno.
- **FR-028**: Todo campo de fecha MUST usar el componente de fecha en formato argentino del proyecto.
  MUST NOT usar el input de fecha nativo del navegador. El contrato hacia el backend sigue siendo ISO.
- **FR-029**: Los errores de validación MUST devolverse en formato consumible por el modal, para
  mostrarse junto a cada campo sin recargar.

**Planificar desde la emisión de la Venta (US6, ampliación 05/12/2026)**

- **FR-032**: La pantalla **Nueva Venta** MUST ofrecer un botón "Agendar instalación / envío"
  ubicado **debajo del campo Métodos de Envío**. MUST NOT agregarse ningún otro campo, sección ni
  cambio de distribución al formulario de venta. El botón MUST NOT aparecer en **Editar Venta** (allí
  se usa la sección del detalle, FR-012/FR-013).
- **FR-033**: El botón MUST abrir **el mismo modal** de planificación de FR-013 (mismos campos,
  mismas reglas FR-002/FR-003/FR-008, mismos catálogos gestionables de técnico/transportista), en un
  modo "borrador" que oculta el selector de **Ventas asociadas** (la asociación es implícita: la venta
  que se está emitiendo) y el de **Estado** (arranca Pendiente, FR-004).
- **FR-034**: Confirmar el modal MUST NOT grabar nada en la base. Los datos quedan retenidos en la
  pantalla y el botón MUST pasar a mostrar un **resumen** (tipo, fecha, hora si hay, técnico o
  transportista si hay) con acciones **Editar** (reabre el modal con lo cargado) y **Quitar**.
- **FR-035**: Al abrir el modal sin dirección cargada, el sistema MUST precargarla con el domicilio
  del **cliente elegido en la venta** (FR-007 aplicado a la venta en curso); sin cliente elegido o sin
  domicilio, arranca vacía. Editable siempre; MUST NOT modificar la ficha del cliente.
- **FR-036**: Al guardar la venta (**Guardar** o **Cobrar**) con una planificación retenida, el
  sistema MUST crear la venta y la planificación asociada a ella **en la misma transacción**: o se
  graban las dos, o ninguna. Las validaciones de la planificación MUST ser las mismas que en el alta
  normal; si fallan, la venta MUST NOT guardarse, y el modal MUST reabrirse mostrando los errores
  junto a cada campo (FR-029).
- **FR-037**: Sin planificación retenida, el guardado de la venta MUST ser idéntico al actual
  (mismo contrato, ningún campo nuevo obligatorio).
- **FR-038**: El reintento del guardado con el mismo token de envío (protección de doble clic
  existente) MUST NOT crear una segunda planificación.
- **FR-039**: El botón MUST mostrarse sólo a usuarios con permiso de **crear planificaciones**; el
  backend MUST rechazar una planificación enviada por un usuario sin ese permiso, sin guardar la
  venta.
- **FR-040**: La planificación creada desde la emisión MUST cumplir FR-011 (sin efectos de stock,
  tesorería ni fiscales propios): los únicos efectos de esa operación son los que ya tenía guardar la
  venta.

**Navegación y permisos**

- **FR-030**: El sistema MUST registrar los permisos correspondientes al módulo (ver/crear/editar/
  eliminar planificaciones, y administrar técnicos) e integrarlos al esquema de roles existente.
- **FR-031**: La pantalla de Técnicos MUST ser accesible desde el sidebar, en el módulo que
  corresponda según la organización actual del menú.

### Key Entities

- **Planificación**: un evento de trabajo agendado. Atributos: tipo (Instalación/Envío/Otro), fecha,
  hora opcional, estado (Pendiente/Realizada/Cancelada), dirección, notas. Relaciones: **ventas
  (cero, una o varias — muchos a muchos)**, técnico (opcional), transportista (opcional),
  responsable/usuario (opcional), y usuario que la creó (auditoría).
- **Asociación Planificación↔Venta**: vínculo entre un evento y las ventas que atiende. Permite que
  un reparto agrupe varias ventas y que una venta tenga varios eventos. Al eliminarse una
  planificación se eliminan sus vínculos, sin afectar las ventas.
- **Técnico**: persona que ejecuta instalaciones. Atributos: nombre, teléfono, especialidad, activo.
  Relación: muchas planificaciones. Entidad con ABM propia.
- **Transportista**: *entidad existente* (spec 064), sólo nombre, alta al vuelo. Se le agrega la
  relación con planificaciones. No se modifica su estructura.
- **Venta**: *entidad existente*. Se le agrega la relación con sus planificaciones. No se modifica su
  estructura ni su lógica.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Un vendedor puede agendar una instalación desde una venta existente en menos de 30
  segundos, sin abandonar el detalle de la venta y sin que la página se recargue.
- **SC-002**: El 100% de las planificaciones creadas desde una venta arrancan con la dirección del
  cliente ya precargada, sin tipeo manual.
- **SC-003**: Desde el detalle de cualquier venta se puede saber, de un vistazo, si tiene trabajo
  físico pendiente y para qué fecha.
- **SC-004**: Ninguna operación sobre planificaciones (crear, editar, completar, cancelar, eliminar)
  produce cambios en stock, tesorería ni comprobantes fiscales — verificable por test automatizado.
- **SC-005**: Un técnico dado de baja deja de ofrecerse en planificaciones nuevas sin romper ni
  alterar ninguna planificación histórica que lo referencie.
- **SC-006**: Las planificaciones quedan disponibles como fuente de datos para la vista de Calendario
  (spec siguiente) sin requerir cambios de modelo.
- **SC-008**: Un vendedor puede emitir una venta con su instalación agendada **sin entrar al detalle
  de la venta**, y una venta emitida sin usar el botón no muestra ninguna diferencia de comportamiento
  respecto de la versión anterior.
- **SC-007**: Un reparto que entrega cinco ventas el mismo día se registra como **un solo** evento,
  visible desde el detalle de las cinco ventas, sin duplicar carga de datos.

## Assumptions

- **Domicilio del cliente**: se asume que la ficha de Cliente ya tiene un campo de domicilio
  utilizable para precargar la dirección. Si el cliente no lo tiene cargado, el campo arranca vacío.
- **Responsable = usuario del sistema**: se interpreta "responsable/asignado" como un usuario del
  CRM (quien coordina/se hace cargo), distinto del técnico (quien ejecuta físicamente). Un evento
  puede tener ambos, uno, o ninguno.
- **Hora en texto HH:MM (05/12/2026)**: la hora se carga como texto 24 h (acepta "9", "930",
  "9:30" y lo normaliza a "09:30"), no con el selector nativo, que se dibuja con el locale del
  navegador (a.m./p.m.). Contrato al backend sin cambios: `H:i`.
- **Hora opcional**: se agrega hora además de fecha porque una agenda de instalaciones sin horario es
  de uso limitado, y porque el Calendario de la spec siguiente la va a necesitar para ubicar el
  evento en las vistas de día/semana.
- **Sin control de solapamiento**: el sistema no valida que un técnico tenga dos eventos al mismo
  tiempo. Es una decisión consciente de alcance, no una omisión; puede revisarse si el uso real lo
  pide.
- **Sin notificaciones ni recordatorios**: queda fuera de alcance avisar al técnico o al cliente. Se
  relaciona con el futuro módulo de Notificaciones ya anotado en el doc principal §7.
- **Borrado físico aceptable**: a diferencia de ventas/compras/comprobantes, una planificación no
  tiene impacto fiscal ni contable, por lo que no requiere soft delete (principio III de la
  constitución aplica a documentos fiscales o con impacto contable).
- **Sin vínculo automático Planificación↔Remito**: un envío planificado no genera ni reclama un
  Remito. Se evalúa en una spec futura si el uso real lo justifica.
- **Reutilización de Transportista**: se asume que la tabla `transportistas` existente (sólo nombre)
  es adecuada tal cual. Si el uso real exigiera más datos del transportista, sería una spec aparte que
  afecta también a Remitos.

## Out of Scope

- **La vista de Calendario** (FullCalendar): pantalla, filtros, navegación entre vistas mes/semana/
  día, arrastrar eventos para reprogramar. Va en la spec 108, que consume estas planificaciones.
- Notificaciones/recordatorios automáticos al técnico, transportista o cliente.
- Control de disponibilidad o solapamiento de agenda por técnico.
- Vínculo automático entre Planificación de Envío y Remito.
- Planificar desde **Editar Venta** o desde **Presupuesto** (US6 se acota a Nueva Venta).
- Más de una planificación desde la emisión (ej. envío + instalación en el mismo alta): se agenda una
  desde el botón y las demás desde el detalle.
- Planificaciones sobre Compras (esta spec cubre sólo Ventas y eventos sueltos).
- Adjuntar fotos o comprobantes de la instalación realizada.
- App móvil o vista específica para el técnico en la calle.
