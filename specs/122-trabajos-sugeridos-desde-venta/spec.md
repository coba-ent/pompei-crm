# Feature Specification: Trabajos y técnico sugeridos desde la venta

**Feature Branch**: `122-trabajos-sugeridos-desde-venta`

**Created**: 2026-12-10

**Status**: Draft

**Input**: User description: "Al agendar una instalación desde una venta, que el CRM tilde solo los Trabajos a realizar que correspondan a los productos de trabajo cargados en esa venta (ej. 'Colocacion vanitory simple Mauricio') y precargue al técnico. Cada trabajo queda vinculado a su producto (los 44 de Mauricio, cargados el 10/12/2026, se vinculan solos); para los nuevos el vínculo se hace a mano en 'Editar lista'. El trabajo guarda también qué técnico lo hace. Sólo al crear la planificación (no al editar). Sobre la spec 120."

## Contexto

La spec 120 agregó a Planificaciones un catálogo de **Trabajos a realizar** con selección múltiple.
El 10/12/2026, a pedido de Pompei, se cargaron en producción los **44 trabajos de Mauricio**, sacados
de los productos de servicio del catálogo ("Colocacion vanitory simple Mauricio", "Visita Mauricio
p/presupuesto", etc.), que es como el negocio cobra esos trabajos en la venta.

Tania había pedido "qué trabajo hay que hacer… o lo que diga la venta en sí". Hoy, quien agenda la
instalación tiene que volver a elegir a mano los trabajos que ya figuran como productos en la venta.
Esta spec cierra ese hueco: si la venta tiene esos productos, la planificación arranca con los
trabajos ya tildados y con el técnico que los hace.

Funcionalidad propia, sin equivalente en Contagram (política del 19/09/2026, §3.6ter).

## Clarifications

### Session 2026-12-10

Preguntas hechas al usuario antes de arrancar la cadena:

- Q: ¿Cómo se vincula un trabajo nuevo a su producto? → A: A mano, en "Editar lista" (buscador de
  producto por trabajo). Los 44 cargados se vinculan solos en la actualización.
- Q: ¿Se precarga también el técnico? → A: Sí, si no eligieron otro; el trabajo guarda qué técnico
  lo hace.
- Q: ¿Cuándo se tildan solos? → A: Sólo al crear la planificación (detalle de venta, Nueva Venta o al
  sumar ventas en el alta). Al editar una ya guardada no se toca nada.

Resueltas con el default recomendado, sin interrumpir:

- Q: Si los trabajos sugeridos tienen técnicos distintos, ¿cuál se precarga? → A: Ninguno: sólo se
  precarga si todos los trabajos sugeridos que tienen técnico coinciden en el mismo.
- Q: ¿Un producto puede estar vinculado a dos trabajos? → A: No, un producto ↔ un trabajo como máximo.
- Q: ¿Qué pasa con los trabajos que el usuario ya eligió a mano? → A: Nunca se quitan: la sugerencia
  sólo agrega.
- Q: ¿Se avisa que se tildaron solos? → A: Sí, un texto chico bajo el campo ("Tildados según la venta").

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Trabajos tildados según la venta (Priority: P1)

Quien agenda la instalación de una venta que tiene, entre sus ítems, "Colocacion vanitory simple
Mauricio" y "Colocacion tabla inodoro Mauricio", abre "Nueva Planificación" y encuentra esos dos
trabajos ya elegidos en "Trabajos a realizar". Puede quitar o sumar otros antes de guardar.

**Why this priority**: es el pedido concreto del negocio; evita volver a cargar lo que ya está en la venta.

**Independent Test**: desde el detalle de una venta con esos productos, abrir Nueva Planificación y
ver los dos trabajos tildados; guardar y verificarlos en "Ver".

**Acceptance Scenarios**:

1. **Given** una venta con dos productos vinculados a trabajos, **When** se abre "Nueva Planificación"
   desde su detalle, **Then** esos dos trabajos aparecen elegidos y se ve "Tildados según la venta".
2. **Given** una venta sin productos vinculados, **When** se abre el alta, **Then** el campo queda vacío
   como hoy, sin aviso.
3. **Given** el alta abierta con trabajos sugeridos, **When** el usuario suma otra venta en "Ventas
   asociadas", **Then** se agregan los trabajos de esa venta sin quitar los que ya estaban.
4. **Given** el tipo Envío, **When** se abre el alta, **Then** no se sugiere nada (Envío no tiene trabajos).
5. **Given** una planificación ya guardada, **When** se la edita (aun sumando ventas), **Then** no se
   tilda nada solo.
6. **Given** Nueva Venta con productos vinculados en el detalle, **When** se toca "Agendar instalación /
   envío", **Then** el modal abre con esos trabajos tildados (según los ítems cargados en ese momento).

---

### User Story 2 - Técnico precargado (Priority: P2)

Si los trabajos sugeridos son todos de Mauricio, el campo Técnico arranca con Mauricio, salvo que ya
hubiera otro elegido.

**Why this priority**: completa la carga en un clic, pero el técnico es un solo campo fácil de elegir.

**Independent Test**: venta con trabajos de Mauricio → el alta abre con Técnico = Mauricio.

**Acceptance Scenarios**:

1. **Given** trabajos sugeridos todos con técnico Mauricio, **When** se abre el alta, **Then** Técnico =
   Mauricio.
2. **Given** trabajos sugeridos de técnicos distintos, **When** se abre el alta, **Then** el técnico no
   se precarga.
3. **Given** un técnico ya elegido en el formulario, **When** llegan sugerencias, **Then** no se cambia.
4. **Given** el técnico del trabajo está inactivo, **When** se abre el alta, **Then** no se precarga
   (no se ofrecen técnicos inactivos en altas, regla de la spec 107).

---

### User Story 3 - Vincular trabajos a productos y técnico (Priority: P1)

En "Editar lista", cada trabajo muestra su producto vinculado y su técnico, y se pueden cambiar con
buscadores. Los 44 trabajos de Mauricio ya vienen vinculados después de la actualización.

**Why this priority**: sin vínculo no hay sugerencia; es la base de US1/US2.

**Independent Test**: vincular un trabajo nuevo a un producto y a un técnico desde "Editar lista";
crear una venta con ese producto y ver la sugerencia.

**Acceptance Scenarios**:

1. **Given** la actualización aplicada en producción, **When** se abre "Editar lista", **Then** los 44
   trabajos de Mauricio muestran su producto y a Mauricio como técnico.
2. **Given** un trabajo sin producto, **When** el usuario elige un producto y guarda, **Then** queda
   vinculado.
3. **Given** un producto ya vinculado a otro trabajo, **When** se intenta vincularlo a un segundo
   trabajo, **Then** el sistema lo rechaza indicando a qué trabajo está vinculado.
4. **Given** un trabajo vinculado, **When** el usuario quita el producto, **Then** queda sin vínculo y
   deja de sugerirse.

---

### Edge Cases

- **Producto vinculado que después se da de baja**: el vínculo se conserva (las ventas viejas lo siguen
  teniendo); si el producto se borra, el trabajo queda sin vínculo.
- **Venta con el mismo producto dos veces** (dos renglones): el trabajo se tilda una vez.
- **Venta con productos "Más de 10 cuadras"** (variantes inactivas, no cargadas como trabajo): no
  sugieren nada. Como un producto se vincula a un solo trabajo, sugerirlas requeriría un trabajo por
  variante (fuera de alcance).
- **Cambiar de Envío a Instalación en el alta**: no se vuelve a sugerir (la sugerencia corre al abrir
  el alta y al sumar ventas); el usuario elige a mano.
- **Falla al pedir las sugerencias** (red/servidor): el formulario sigue funcionando vacío, sin error
  bloqueante.
- **Trabajos de la venta que el usuario quitó** y después suma otra venta: los quitados no vuelven a
  aparecer salvo que la nueva venta también los tenga.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: Cada Trabajo MUST poder tener **un producto vinculado** (opcional) y **un técnico**
  (opcional). Un producto MUST estar vinculado a lo sumo a un trabajo.
- **FR-002**: La actualización MUST vincular automáticamente los trabajos existentes cuyo nombre surge
  de un producto activo "… Mauricio" (los 44 cargados el 10/12/2026) a ese producto y al técnico
  activo llamado "Mauricio" si hay exactamente uno. Los que no coinciden quedan sin vínculo.
- **FR-003**: "Editar lista" MUST mostrar y permitir cambiar el producto (buscador de productos) y el
  técnico (sólo técnicos activos) de cada trabajo, y quitarlos.
- **FR-004**: Al **dar de alta** una planificación de tipo Instalación u Otro con ventas asociadas (desde
  el detalle de la venta o sumando ventas en el modal), el sistema MUST tildar los trabajos vinculados a
  los productos de esas ventas, sin quitar los ya elegidos, y mostrar "Tildados según la venta".
- **FR-005**: En **Nueva Venta**, el modal de planificación MUST abrirse con los trabajos vinculados a
  los productos cargados en el detalle de la venta en ese momento (sólo la primera vez que se abre en
  alta; si ya hay un borrador confirmado, se respeta lo confirmado).
- **FR-006**: Si todos los trabajos sugeridos que tienen técnico coinciden en un mismo técnico activo y
  el campo Técnico está vacío, el sistema MUST precargarlo. Si hay técnicos distintos o el campo ya
  tiene valor, MUST NOT cambiarlo.
- **FR-007**: Al **editar** una planificación ya guardada el sistema MUST NOT tildar trabajos ni cambiar
  el técnico automáticamente.
- **FR-008**: En tipo Envío MUST NOT sugerirse trabajos ni técnico.
- **FR-009**: Si la sugerencia falla, el formulario MUST seguir usable sin bloquear el alta.
- **FR-010**: Nada de esto genera movimientos de stock, tesorería ni comprobantes (garantía del módulo).

### Key Entities

- **Trabajo** (se amplía): suma **producto vinculado** (opcional, único) y **técnico** (opcional).
- **Producto**, **Técnico**, **Venta** e ítems de venta: sin cambios; se leen.

## Success Criteria *(mandatory)*

- **SC-001**: Agendar la instalación de una venta con trabajos de Mauricio no requiere elegir trabajos
  ni técnico a mano (0 clics en esos campos) en el caso común.
- **SC-002**: Los 44 trabajos de Mauricio quedan vinculados a su producto y técnico tras la actualización
  (44/44).
- **SC-003**: Ningún trabajo elegido a mano se pierde por una sugerencia.

## Assumptions

- El vínculo es por **producto** (lo que tiene la venta), no por texto de la descripción del renglón.
- Las variantes "Más de N cuadras" están inactivas y no se cargaron como trabajos; no se sugieren.
- No se agrega pantalla propia de Trabajos: todo se administra desde "Editar lista" (spec 120).
- Fuera de alcance: sugerir desde el presupuesto, duración estimada por trabajo, y precio del trabajo.
