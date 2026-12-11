# Feature Specification: Agenda — horario de trabajo y bloqueos (feriados)

**Feature Branch**: `123-agenda-horario-y-bloqueos`

**Created**: 2026-12-10

**Status**: Draft

**Input**: User description: "En el Calendario de Planificaciones: (1) horario de trabajo configurable desde Configuración, partido en franjas por día (ej. 8 a 12 y 14 a 18, porque pueden cerrar al mediodía); por ahora lunes a sábado de 8:00 a 13:30 — siempre trabajan medio día y la tarde (13:30 a 19:00) no se tiene que poder agendar; (2) bloqueos puntuales (feriados, vísperas, días sin trabajo) de día entero o de una franja, en rojo en el Calendario, con botón para cargar los feriados nacionales del año. Bloqueo duro: no deja agendar ni fuera del horario ni en un bloqueo. Pago y estado de la mercadería: por ahora no."

## Contexto

Tania organiza la agenda de Mauricio en una planilla: una columna por día, turno de mañana y de tarde,
y en rojo los días o medios días en que no se trabaja (feriado del 25/12, tarde del 24/12). Además
"siempre trabajan medio día", así que la tarde no se tiene que poder ocupar. El Calendario del CRM
(specs 107, 108 y 120) hoy deja agendar cualquier día a cualquier hora, y eso es justamente lo que
genera confusión ("para que no se confundan y no tomen trabajo").

Funcionalidad propia, sin equivalente en Contagram (política del 19/09/2026, §3.6ter).

## Clarifications

### Session 2026-12-10

Preguntas hechas al usuario antes de la cadena:

- Q: ¿Cuál es el horario de trabajo? → A: Por ahora lunes a sábado de 08:00 a 13:30; se cambia desde
  Configuración. Cada día puede tener **varias franjas** (ej. cerrar al mediodía).
- Q: ¿El bloqueo impide agendar o sólo avisa? → A: **Impide** (bloqueo duro). Vale también para lo que
  queda fuera del horario de trabajo.
- Q: ¿Se suman "pago" y "estado de la mercadería" a la planificación? → A: Por ahora no.

Resueltas con el default recomendado, sin interrumpir:

- Q: ¿Bloqueos por técnico o generales? → A: Generales (hoy trabaja sólo Mauricio). Se podrá agregar
  "técnico" más adelante sin rehacer nada.
- Q: ¿Domingo? → A: Sin franjas = no se trabaja = no se puede agendar.
- Q: ¿Qué pasa si se crea un bloqueo sobre un día que ya tiene planificaciones? → A: Se crea igual, y se
  avisa cuáles quedan dentro del bloqueo (con link para verlas), para que las reprogramen o cancelen.
  No se borran ni se mueven solas.
- Q: ¿Una planificación ya guardada que quedó dentro de un bloqueo (o fuera de horario) se puede seguir
  editando? → A: Sí, mientras no se cambien sus fechas ni su horario; cambiar estado, notas, trabajos,
  etc. no se impide. Si se cambian fecha u horario, la nueva ubicación tiene que estar libre.
- Q: ¿Qué feriados trae el botón? → A: Los nacionales del año (inamovibles y trasladables) marcados para
  cargar; los "puente turístico" se muestran desmarcados (cada negocio decide). Se elige antes de
  guardar. Fuente: API pública de feriados de Argentina; si no responde, se avisa y se cargan a mano.
- Q: ¿"Todo el día" en una planificación qué significa ahora? → A: Toda la jornada de trabajo de cada
  día del rango. Se puede agendar si todos los días del rango tienen horario de trabajo y ninguno tiene
  un bloqueo que pise su jornada.
- Q: ¿Quién administra? → A: El horario de trabajo, quien tiene acceso a Configuración. Los bloqueos,
  quien puede crear planificaciones (crear/editar) y eliminarlas (borrar), igual que el resto de la agenda.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - No agendar fuera del horario de trabajo (Priority: P1)

Quien agenda una instalación a las 15:00 recibe un aviso de que está fuera del horario de trabajo y no
se guarda. En el Calendario (vista Semana y Día) la franja de la tarde aparece sombreada.

**Why this priority**: es lo que hoy genera la confusión: se toman trabajos a la tarde, cuando no se trabaja.

**Independent Test**: con el horario por defecto (lun–sáb 08:00–13:30), intentar agendar a las 15:00 y
un domingo; ver el sombreado en la vista Semana.

**Acceptance Scenarios**:

1. **Given** el horario lun–sáb 08:00–13:30, **When** se agenda un martes de 09:00 a 12:00, **Then** se guarda.
2. **Given** el mismo horario, **When** se agenda un martes a las 15:00 (o de 12:00 a 14:00), **Then** no se
   guarda y el aviso dice que está fuera del horario de trabajo ("Martes: de 08:00 a 13:30").
3. **Given** el mismo horario, **When** se agenda un domingo, **Then** no se guarda: "El domingo no se trabaja".
4. **Given** "Todo el día" un martes, **When** se guarda, **Then** se acepta (es toda la jornada).
5. **Given** la vista Semana o Día del Calendario, **When** se mira, **Then** lo que está fuera del horario
   aparece sombreado y no se puede soltar ahí un evento al arrastrar (si se suelta, vuelve a su lugar
   con el aviso).

---

### User Story 2 - Bloquear feriados y medios días (Priority: P1)

Tania marca el 25/12 como bloqueado ("Navidad") y la tarde del 24/12. En el Calendario esos días se ven
en rojo con el motivo, y no se puede agendar ahí.

**Why this priority**: es el pedido explícito ("los feriados los anulo todos del calendario").

**Independent Test**: bloquear el 25/12 entero y el 24/12 de 10:00 a 13:30; intentar agendar en cada uno.

**Acceptance Scenarios**:

1. **Given** el Calendario, **When** se crea un bloqueo del 25/12 "Todo el día" con motivo "Navidad",
   **Then** el día se ve en rojo con "Navidad" y agendar ese día se rechaza: "El 25/12/2026 está
   bloqueado: Navidad".
2. **Given** un bloqueo del 24/12 de 10:00 a 13:30, **When** se agenda el 24/12 de 08:00 a 10:00, **Then**
   se guarda; **When** se agenda de 09:00 a 11:00 o "Todo el día", **Then** se rechaza.
3. **Given** un bloqueo de varios días (vacaciones del 02/01 al 10/01), **When** se agenda una
   planificación de varios días que toca alguno de ellos, **Then** se rechaza indicando el día bloqueado.
4. **Given** un día con planificaciones ya agendadas, **When** se lo bloquea, **Then** el bloqueo se crea y
   se avisa "Quedaron 2 planificaciones dentro del bloqueo", con la lista.
5. **Given** un bloqueo, **When** se lo abre desde el Calendario, **Then** se puede editar o eliminar; al
   eliminarlo el día vuelve a estar disponible.
6. **Given** arrastrar una planificación a un día bloqueado, **When** se suelta, **Then** vuelve a su lugar
   con el aviso del bloqueo.

---

### User Story 3 - Cargar los feriados nacionales (Priority: P2)

En vez de cargar los feriados uno por uno, se toca "Cargar feriados nacionales", se elige el año, se ve
la lista (con los "puente turístico" desmarcados), se ajusta y se guarda: cada feriado queda como
bloqueo de día entero con su nombre de motivo.

**Why this priority**: ahorra trabajo una vez por año; se puede hacer a mano igual.

**Independent Test**: cargar los feriados de 2027 y verlos en rojo en el Calendario.

**Acceptance Scenarios**:

1. **Given** el botón, **When** se elige 2027, **Then** se muestra la lista de feriados nacionales con
   fecha, nombre y tipo; inamovibles y trasladables marcados, puentes desmarcados.
2. **Given** la lista, **When** se confirma, **Then** se crean los bloqueos marcados; los días que ya tenían
   un bloqueo de día entero no se duplican.
3. **Given** que la fuente de feriados no responde, **When** se toca el botón, **Then** se avisa que no se
   pudo obtener la lista y se puede cargar a mano.

---

### User Story 4 - Configurar el horario de trabajo (Priority: P2)

En Configuración → Agenda, se define para cada día de la semana una o varias franjas (ej. lunes de 08:00
a 12:00 y de 14:00 a 18:00) o se lo deja sin franjas (no se trabaja).

**Why this priority**: el horario por defecto cubre lo que pidieron hoy; cambiarlo es menos frecuente.

**Independent Test**: cambiar el sábado a 09:00–12:00, guardar y comprobar que agendar el sábado a las
12:30 se rechaza.

**Acceptance Scenarios**:

1. **Given** la pantalla, **When** se agrega una segunda franja al lunes (14:00–18:00) y se guarda, **Then**
   el lunes se puede agendar en cualquiera de las dos franjas y no en el medio (12:00–14:00).
2. **Given** franjas que se pisan o una franja con fin anterior al inicio, **When** se guarda, **Then** se
   rechaza con el error en la franja.
3. **Given** un día sin franjas, **When** se guarda, **Then** ese día queda como no laborable.
4. **Given** un cambio de horario, **When** ya había planificaciones fuera del nuevo horario, **Then** se
   guardan igual y se avisa cuántas quedaron fuera (no se borran ni se mueven).

---

### Edge Cases

- **Planificación sin hora hasta** (sólo "desde las 09:00"): alcanza con que la hora desde esté dentro de
  una franja y no caiga en un bloqueo.
- **Planificación con horario que cruza el corte del mediodía** (11:00 a 15:00 con franjas 8–12 y 14–18):
  se rechaza: el horario tiene que entrar entero en una franja.
- **Rango de varios días con horario**: el horario se valida en cada día del rango (jornada diaria, spec 120).
- **Rango de varios días que pasa por un día no laborable** (ej. viernes a lunes, con el domingo sin
  horario): se acepta; ese día simplemente no se trabaja. El **primer y el último** día sí tienen que ser
  laborables. Un **bloqueo** dentro del rango, en cambio, sí rechaza (es un aviso explícito de que ese día
  no se puede). Decidido en la implementación (10/12/2026): sin esto, cualquier trabajo de más de una
  semana quedaba imposible de agendar.
- **Planificación ya guardada en un lugar ahora bloqueado**: sigue en la agenda; se puede editar todo
  menos moverla a otro lugar bloqueado.
- **Bloqueo que ya existe para ese día** al cargar feriados: no se duplica.
- **Nueva Venta (borrador)**: la misma regla rechaza al guardar la venta; la venta no se guarda y el modal
  se reabre con el error (comportamiento de la spec 107).
- **Sin horario configurado** (tabla vacía): no se restringe por horario (sólo bloqueos), para no dejar la
  agenda inutilizable por error de configuración. La actualización carga el horario por defecto.

## Requirements *(mandatory)*

### Functional Requirements

**Horario de trabajo**

- **FR-001**: El sistema MUST guardar un horario de trabajo semanal: para cada día de la semana, cero, una
  o varias franjas (hora desde – hora hasta). Un día sin franjas es no laborable.
- **FR-002**: La actualización MUST cargar por defecto lunes a sábado 08:00–13:30 y domingo sin franjas.
- **FR-003**: Configuración MUST tener una sección "Agenda" para editar las franjas por día (agregar,
  quitar, cambiar horas), con validación de que cada franja termina después de empezar y que las franjas
  de un mismo día no se pisan; guarda por AJAX con aviso.
- **FR-004**: Al guardar el horario, MUST avisarse cuántas planificaciones pendientes futuras quedaron
  fuera del nuevo horario (sin modificarlas).
- **FR-005**: El Calendario MUST sombrear, en las vistas Semana y Día, todo lo que esté fuera del horario
  de trabajo.

**Bloqueos**

- **FR-006**: El sistema MUST permitir crear bloqueos con: fecha desde, fecha hasta (opcional, por defecto
  igual), "Todo el día" o franja (hora desde – hora hasta), y motivo (obligatorio, ej. "Navidad").
- **FR-007**: Los bloqueos MUST verse en el Calendario como fondo rojo con el motivo, en todas las vistas.
- **FR-008**: Se MUST poder crear un bloqueo desde el Calendario (botón "Bloquear días"), y abrir uno
  existente para editarlo o eliminarlo haciendo clic en un día (o franja) bloqueado: en vez del alta de
  planificación, se ofrece "Ver bloqueo" (si hay más de uno ese día, la lista para elegir).
- **FR-009**: Al crear o editar un bloqueo que pisa planificaciones pendientes (de cualquier fecha dentro
  del bloqueo), MUST avisarse cuáles son
  (fecha, tipo, cliente) sin modificarlas.
- **FR-010**: Botón "Cargar feriados nacionales": elegir año, ver la lista de la fuente pública con
  inamovibles y trasladables marcados y puentes desmarcados, confirmar y crear un bloqueo de día entero
  por feriado (motivo = nombre del feriado), sin duplicar días que ya tienen un bloqueo de día entero.
  Si la fuente falla, avisar.

**Regla de disponibilidad (bloqueo duro)**

- **FR-011**: Al crear una planificación, o al cambiar las fechas o el horario de una existente (formulario,
  arrastre en el Calendario y bloque de Nueva Venta), el sistema MUST rechazar el guardado si, en
  cualquier día del rango:
  - el día no tiene horario de trabajo;
  - el horario de la planificación no entra entero en una franja (o, sin hora hasta, la hora desde no cae
    dentro de una franja);
  - el horario (o la jornada completa, si es "Todo el día") se superpone con un bloqueo.
- **FR-012**: El mensaje MUST decir qué día y por qué ("El 25/12/2026 está bloqueado: Navidad", "Martes
  23/12: fuera del horario de trabajo (de 08:00 a 13:30)", "El domingo no se trabaja").
- **FR-013**: Editar una planificación sin cambiar sus fechas ni su horario MUST NOT rechazarse por esta
  regla, y cambiar su estado tampoco.
- **FR-014**: Con el horario de trabajo vacío (sin ninguna franja en toda la semana), la regla de horario
  MUST NOT aplicarse (los bloqueos sí).

**Alcance**

- **FR-015**: Los bloqueos son generales (no por técnico) en esta versión.
- **FR-016**: Nada de esto genera movimientos de stock, tesorería ni comprobantes.

### Key Entities

- **Franja de horario de trabajo**: día de la semana, hora desde, hora hasta.
- **Bloqueo de agenda**: fecha desde, fecha hasta, todo el día o franja (hora desde/hasta), motivo, origen
  (manual o feriado nacional), quién lo creó.
- **Planificación** (existente): se valida contra las dos anteriores; no cambia su estructura.

## Success Criteria *(mandatory)*

- **SC-001**: No se puede guardar ninguna planificación nueva fuera del horario de trabajo ni sobre un
  bloqueo (0 casos), desde ningún punto de alta (detalle de venta, Calendario, Nueva Venta, arrastre).
- **SC-002**: Cargar los feriados de un año lleva menos de 1 minuto.
- **SC-003**: Quien mira el Calendario distingue de un vistazo los días/franjas no disponibles (rojo) y el
  horario no laborable (sombreado), sin abrir nada.

## Assumptions

- El horario es único para todo el equipo (no por técnico) y semanal (no por fecha); las excepciones son
  bloqueos.
- La fuente de feriados es la API pública ArgentinaDatos (`api.argentinadatos.com/v1/feriados/{año}`),
  verificada el 10/12/2026; los feriados provinciales o municipales se cargan a mano.
- Fuera de alcance: bloqueos por técnico, horario por técnico, "pago" y "estado de la mercadería" en la
  planificación, control de superposición entre planificaciones (sigue fuera, como en la spec 107).
