# Feature Specification: Calendario de Planificaciones

**Feature Branch**: `108-calendario-planificaciones`

**Created**: 2026-09-19

**Status**: Draft

**Input**: User description: "Una vista nueva que sea un calendario, usando la librería de calendario del template, donde también se pueda gestionar todo esto (las planificaciones)."

## Contexto y dependencia

La spec 107 registra las **Planificaciones** (instalaciones, envíos y otros eventos) y las muestra
dentro del detalle de cada Venta. Eso responde *"¿qué trabajo tiene esta venta?"*, pero no responde
la pregunta con la que se opera el día a día: ***"¿qué hay que hacer esta semana?"***.

Esta spec agrega esa vista: un **calendario** que muestra todas las planificaciones en el tiempo y
permite gestionarlas desde ahí, sin tener que entrar venta por venta.

> ⚠️ **Depende de la spec 107.** Esta spec **no** define la entidad Planificación, ni Técnico, ni las
> reglas de negocio del evento — todo eso vive en `specs/107-planificaciones-ventas/`. Acá se define
> únicamente la **vista de calendario** que las consume y opera. La 107 debe estar implementada antes.

> **Funcionalidad propia, sin relevamiento de Contagram**, según el cambio de política del 19/09/2026
> documentado en `docs/documentacion_principal_crm.md §3.6ter`.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Ver qué hay planificado (Priority: P1)

Quien coordina el trabajo abre el Calendario y ve, sobre una grilla mensual, todos los eventos
agendados: las instalaciones del martes, los envíos del jueves. Cada evento se distingue de un
vistazo por su tipo y su estado. Puede moverse al mes siguiente o cambiar a vista semanal para ver
el detalle de los próximos días.

**Why this priority**: Es la razón de ser de la pantalla. Sin esto no hay módulo; con sólo esto ya
se resuelve la pregunta operativa central ("¿qué hay esta semana?").

**Independent Test**: con planificaciones ya cargadas (creadas según la spec 107), abrir el
Calendario y verificar que aparecen en sus fechas correctas, distinguibles por tipo y estado, y que
la navegación entre meses y vistas funciona.

**Acceptance Scenarios**:

1. **Given** planificaciones existentes en distintas fechas, **When** el usuario abre el Calendario,
   **Then** cada evento aparece en su fecha correspondiente.
2. **Given** el calendario abierto en vista mensual, **When** el usuario cambia a vista semanal o
   diaria, **Then** los mismos eventos se muestran en la nueva vista sin recargar la página.
3. **Given** eventos de distinto tipo y estado, **When** se los observa en la grilla, **Then** se
   distinguen visualmente entre sí (tipo y estado).
4. **Given** un evento **con hora** y otro **sin hora**, **When** se los ve en la vista semanal o
   diaria, **Then** el que tiene hora aparece ubicado en su franja horaria y el que no, como evento
   de día completo.
5. **Given** un mes sin ningún evento, **When** el usuario lo abre, **Then** el calendario se muestra
   vacío sin errores ni mensajes confusos.

---

### User Story 2 - Gestionar la planificación desde el calendario (Priority: P1)

Desde el propio calendario, el coordinador hace clic en un evento y abre su detalle: puede editarlo
(cambiar técnico, dirección, notas), marcarlo Realizado o Cancelado, o eliminarlo — sin salir de la
pantalla ni recargarla. También puede hacer clic en un día vacío para crear un evento nuevo en esa
fecha.

**Why this priority**: El pedido fue explícito — "en el calendario me gustaría también poder
gestionar todo esto". Un calendario de sólo lectura obligaría a volver a la venta para cada cambio,
que es justo la fricción que se quiere eliminar.

**Independent Test**: desde el calendario, abrir un evento, editarlo y marcarlo Realizado;
verificar que el cambio se refleja en la grilla y también en el detalle de la venta asociada.

**Acceptance Scenarios**:

1. **Given** un evento en el calendario, **When** el usuario hace clic sobre él, **Then** se abre el
   modal con sus datos, **sin recargar la página**.
2. **Given** el modal de un evento abierto, **When** el usuario lo edita y guarda, **Then** el cambio
   se refleja en la grilla en el lugar y se muestra una notificación de éxito.
3. **Given** un evento Pendiente, **When** el usuario lo marca Realizado desde el calendario,
   **Then** cambia su apariencia en la grilla según su nuevo estado.
4. **Given** un día vacío, **When** el usuario hace clic sobre él, **Then** se abre el modal de alta
   con esa fecha ya precargada.
5. **Given** un evento eliminado desde el calendario, **When** se consulta el detalle de la venta que
   lo tenía, **Then** ya no aparece allí (es el mismo dato, no una copia).

---

### User Story 3 - Filtrar el calendario (Priority: P2)

El coordinador quiere ver sólo las instalaciones, o sólo lo que tiene asignado un técnico
determinado, o esconder lo ya realizado para quedarse con lo pendiente. Aplica filtros y la grilla
se actualiza.

**Why this priority**: Con pocos eventos el calendario se lee sin filtros; a partir de cierto volumen
se vuelve necesario. Es mejora de usabilidad sobre una vista que ya funciona, no un requisito para
que funcione.

**Independent Test**: con eventos de varios tipos y técnicos, aplicar un filtro y verificar que la
grilla muestra sólo los que corresponden.

**Acceptance Scenarios**:

1. **Given** eventos de varios tipos, **When** el usuario filtra por tipo Instalación, **Then** la
   grilla muestra sólo instalaciones.
2. **Given** un filtro aplicado, **When** el usuario navega a otro mes, **Then** el filtro **se
   mantiene**.
3. **Given** filtros aplicados, **When** el usuario los borra, **Then** vuelven a verse todos los
   eventos.

---

### User Story 4 - Reprogramar arrastrando (Priority: P3)

Se cayó la instalación del martes y pasa al viernes. El coordinador arrastra el evento a la nueva
fecha y queda reprogramado, sin abrir ningún formulario.

**Why this priority**: Es la comodidad que justifica usar un calendario en vez de una lista, pero la
reprogramación ya es posible editando el evento (US2). Llega último porque agrega riesgo (arrastres
accidentales) sobre una funcionalidad que ya está cubierta.

**Independent Test**: arrastrar un evento a otra fecha y verificar que la fecha quedó guardada,
comprobándolo también desde el detalle de la venta.

**Acceptance Scenarios**:

1. **Given** un evento en una fecha, **When** el usuario lo arrastra a otra, **Then** la nueva fecha
   se guarda y se muestra una notificación de éxito.
2. **Given** un arrastre que falla al guardarse, **When** ocurre el error, **Then** el evento
   **vuelve visualmente a su fecha original** y se informa el error (no queda mostrando una fecha
   que no se guardó).
3. **Given** un evento arrastrado a una fecha, **When** se consulta el detalle de su venta asociada,
   **Then** figura la fecha nueva.

---

### Edge Cases

- **Un mes con muchísimos eventos en un mismo día**: la celda no debe desbordarse ni romper la
  grilla; debe ofrecer una forma de ver los que no entran.
- **Evento que agrupa varias ventas** (el reparto de la spec 107): debe verse como **un solo**
  evento en el calendario, no repetido una vez por venta.
- **Evento sin hora**: se muestra como evento de día completo, no a las 00:00.
- **Evento cancelado**: sigue visible pero claramente distinguible, para no confundirlo con trabajo
  pendiente.
- **Navegación rápida entre meses**: pedir varios meses seguidos no debe dejar la grilla mostrando
  datos de un mes distinto al que se está viendo.
- **Evento sin venta asociada** (planificación suelta): se muestra igual, sin enlaces rotos a venta.
- **Usuario sin permiso de edición**: puede ver el calendario pero no modificar eventos.

## Requirements *(mandatory)*

### Funcionalidad del calendario

- **FR-001**: El sistema MUST proveer una pantalla de Calendario que muestre las Planificaciones
  ubicadas en sus fechas.
- **FR-002**: El calendario MUST ofrecer vistas de **mes, semana y día**, y permitir alternar entre
  ellas sin recargar la página.
- **FR-003**: El calendario MUST estar en **español** (nombres de meses, días y textos de la
  interfaz).
- **FR-004**: Los eventos MUST distinguirse visualmente por **tipo** (Instalación / Envío / Otro) y
  reflejar su **estado** (Pendiente / Realizada / Cancelada).
- **FR-005**: Un evento **con hora** MUST ubicarse en su franja horaria en las vistas de semana y
  día; un evento **sin hora** MUST mostrarse como evento de día completo.
- **FR-006**: Un evento que agrupa varias Ventas MUST aparecer **una sola vez** en el calendario.
- **FR-007**: El calendario MUST cargar únicamente los eventos del **rango visible**, y recargarlos
  al navegar a otro período.
- **FR-008**: Al navegar rápidamente entre períodos, el calendario MUST mostrar siempre los datos del
  período visible (una respuesta que llega tarde no debe pisar la vista actual).

### Gestión desde el calendario

- **FR-009**: Al hacer clic en un evento, el sistema MUST abrir el modal con sus datos, sin recargar
  la página.
- **FR-010**: El usuario MUST poder **editar, cambiar de estado y eliminar** un evento desde el
  calendario, con los mismos campos y reglas que en el detalle de la Venta (spec 107).
- **FR-011**: Al hacer clic en un día vacío, el sistema MUST abrir el modal de alta con esa **fecha
  precargada**.
- **FR-012**: Toda operación hecha desde el calendario MUST reflejarse en la grilla en el lugar, sin
  recargar la página.
- **FR-013**: Los cambios hechos desde el calendario MUST operar sobre **el mismo dato** que el
  detalle de la Venta — no una copia ni un espejo.
- **FR-014**: El calendario MUST permitir **reprogramar arrastrando** un evento a otra fecha.
- **FR-015**: Si el guardado de un arrastre falla, el evento MUST volver visualmente a su posición
  original y el error MUST informarse.

### Filtros

- **FR-016**: El calendario MUST permitir filtrar por **tipo**, **estado**, **técnico** y
  **transportista**.
- **FR-017**: Los filtros aplicados MUST mantenerse al navegar entre períodos y al cambiar de vista.
- **FR-018**: El sistema MUST permitir borrar todos los filtros de una vez.

### Navegación y permisos

- **FR-019**: El Calendario MUST ser accesible desde el sidebar.
- **FR-020**: El acceso al Calendario MUST requerir el permiso de **ver planificaciones**; las
  acciones de edición, alta y borrado MUST requerir sus permisos respectivos (los mismos de la spec
  107). Un usuario que sólo puede ver MUST poder abrir el calendario sin acceder a las acciones de
  modificación.

### Cumplimiento de las especificaciones de diseño obligatorias (CLAUDE.md)

- **FR-021**: El alta, la edición y la eliminación MUST realizarse mediante modales + AJAX, **sin
  recargar la página** en ningún caso.
- **FR-022**: Toda notificación MUST usar las alertas toast del template. MUST NOT usarse alerts
  nativos del navegador.
- **FR-023**: Todo selector de datos dinámicos (técnico, transportista, responsable, ventas, y los
  selectores de filtro) MUST usar el componente de select con buscador del template.
- **FR-024**: Todo campo de fecha MUST usar el componente de fecha en formato argentino del proyecto.
  MUST NOT usarse el input de fecha nativo del navegador.
- **FR-025**: El calendario MUST usar la librería de calendario **ya incluida en el template**, sin
  incorporar una dependencia nueva.
- **FR-026**: El modal de planificación MUST ser **el mismo** que el de la spec 107, reutilizado —
  MUST NOT duplicarse un formulario paralelo que pueda divergir.

### Key Entities

Esta spec **no introduce entidades nuevas**. Consume las de la spec 107: Planificación, Técnico,
Transportista (existente), y su relación con Venta.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Desde una sola pantalla se puede responder "qué trabajo hay esta semana" sin entrar a
  ninguna venta.
- **SC-002**: Un evento se reprograma a otra fecha en menos de 10 segundos y sin abrir ningún
  formulario.
- **SC-003**: Un cambio hecho desde el calendario se ve reflejado en el detalle de la venta asociada,
  y viceversa, sin intervención manual.
- **SC-004**: El calendario muestra correctamente un mes con al menos 100 eventos sin degradarse ni
  desbordar la grilla.
- **SC-005**: Un evento que agrupa cinco ventas ocupa **un solo** lugar en el calendario.
- **SC-006**: Ninguna operación realizada desde el calendario produce cambios en stock, tesorería ni
  comprobantes fiscales — misma garantía que la spec 107.

## Assumptions

- **La spec 107 está implementada**: existen las planificaciones, sus endpoints y su modal. Esta
  spec consume esa base; si la 107 cambia el contrato, esta vista se ajusta.
- **Librería del template**: se usa la que ya trae NexaDash (presente en el proyecto y registrada en
  la configuración de assets), con su archivo de idioma español. No se agrega dependencia nueva.
- **Reutilización del modal**: el formulario de alta/edición es el mismo componente de la spec 107,
  para que las reglas (precarga de dirección, coherencia tipo↔asignado, validaciones) no se
  dupliquen ni diverjan.
- **Volumen esperado**: decenas de eventos por mes. La carga por rango visible (FR-007) es suficiente
  sin paginación adicional.
- **Sin vista por técnico**: no se incluye una vista de recursos (una columna por técnico). Si el uso
  real lo pide, es una spec futura.

## Out of Scope

- **Todo lo que define la spec 107**: la entidad Planificación, el ABM de Técnicos, la sección en el
  detalle de Venta, las reglas de negocio del evento.
- Vista de recursos/timeline con una columna por técnico.
- Sincronización con calendarios externos (Google Calendar, Outlook) o exportación iCal.
- Notificaciones o recordatorios automáticos (relacionado con el futuro módulo de Notificaciones,
  doc principal §7).
- Vista pública o enlace para que el cliente vea su instalación agendada.
- Reprogramación masiva (mover varios eventos a la vez).
- Control de disponibilidad o solapamiento de agenda por técnico (excluido también en la spec 107).
