# Feature Specification: Planificaciones — trabajos a realizar y rangos de fecha/hora

**Feature Branch**: `120-planificaciones-rangos-trabajos`

**Created**: 2026-12-09

**Status**: Draft

**Input**: User description: "Planificaciones: trabajo a realizar y rangos de fecha/hora (pedido de Tania, 09/12/2026, sobre el módulo de las specs 107/108). Tres cambios: (1) 'Trabajo a realizar': lista de trabajos (catálogo editable tipo Colocación de vanitory, Cambio de filtro, con '＋ Crear'/editar/eliminar inline como Técnicos/Transportistas), se puede elegir más de uno; aparece sólo en planificaciones de tipo Instalación y Otro (no en Envío). Sirve para decidir si toman el día entero. (2) Fecha desde/hasta: una planificación puede abarcar varios días (ej. Desde 14/12/26 Hasta 15/12/26) en vez de cargar dos instalaciones; fecha hasta opcional, por defecto igual a desde; el Calendario la muestra como evento de varios días. (3) Hora desde/hasta, más una casilla 'Todo el día' que oculta las horas (en el Calendario va a la franja de día completo). Las planificaciones existentes migran con fecha hasta = fecha y hora desde = hora actual. Aplica en todos los lugares donde se carga/ve una planificación: modal de alta/edición (detalle de Venta, Calendario, Nueva Venta en modo borrador), modal Ver, tabla del detalle de Venta, Calendario (incluido arrastrar para reprogramar, que debe mover el rango completo). Decisiones tomadas: lista de trabajos (no texto libre), sólo Instalación y Otro, casilla Todo el día."

## Contexto

El módulo Planificaciones (specs 107 y 108, `docs/documentacion_principal_crm.md` §3.6ter) agenda
instalaciones, envíos y otros trabajos asociados a ventas. Hoy cada planificación tiene **una sola
fecha** y **una sola hora opcional** (sin hora = todo el día), y no dice **qué trabajo** hay que
hacer: eso queda, si acaso, en Notas.

Al probar el módulo, Tania (Pompei) pidió por WhatsApp el 09/12/2026:

1. **Qué trabajo hay que hacer cuando es instalación** ("Colocación de vanitory", "Cambio de filtro"
   o lo que diga la venta): con eso deciden si se toma el día entero o no.
2. **Hora desde / hasta**, en vez de una sola hora.
3. **Fecha desde / hasta**: una instalación de dos días hoy obliga a cargar dos planificaciones
   ("doble instalación"); prefieren una sola con "Desde: 14/12/26 Hasta: 15/12/26".

Planificaciones no tiene equivalente en Contagram: es funcionalidad propia, diseñada con criterio
propio (política del 19/09/2026, §3.6ter). No aplica el principio rector de fidelidad a capturas.

## Clarifications

### Session 2026-12-09

Las preguntas de alcance se hicieron al usuario antes de arrancar la cadena (regla del proyecto:
preguntas todas al principio). Las ambigüedades que quedaban se resolvieron con el default
recomendado, sin interrumpir:

- Q: ¿Cómo se cargan los trabajos? → A: Lista editable (catálogo), selección múltiple; no texto
  libre ni precarga desde la venta (respuesta del usuario).
- Q: ¿En qué tipos aparece? → A: Instalación y Otro; no en Envío (respuesta del usuario).
- Q: ¿"Todo el día" es casilla explícita? → A: Sí, casilla que oculta las horas (respuesta del usuario).
- Q: ¿Dónde se ven los trabajos en el Calendario, donde el espacio es chico? → A: En el texto del
  evento, después del técnico ("Instalación — Juan · Colocación de vanitory, Cambio de filtro"); si
  no entra, se corta con "…" como hoy y la lista completa está en "Ver" (FR-008).
- Q: ¿Dónde se ven en la tabla del detalle de Venta? → A: Debajo del tipo, en letra chica, sin
  agregar una columna (la tabla ya es ancha y respeta colvis/colReorder).
- Q: ¿Qué pasa con el horario al arrastrar un evento a una franja horaria? → A: Conserva la
  cantidad de días y toma la hora desde de la franja; la hora hasta se desplaza lo mismo si existía
  y deja de valer si quedaría pasada la medianoche (FR-013 y Edge Cases).
- Q: ¿El límite de días del rango? → A: 31 días (FR-010).
- Q: Con selección múltiple, ¿dónde van renombrar/eliminar trabajo? → A: En un acceso "Editar
  lista" junto a la etiqueta, con renombrar/eliminar por fila (FR-001); "＋ Crear…" sigue en el
  buscador como en Técnico/Transportista.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Indicar qué trabajos hay que hacer (Priority: P1)

Quien agenda una instalación (o un trabajo de tipo Otro) elige de una lista uno o más trabajos a
realizar —por ejemplo "Colocación de vanitory" y "Cambio de filtro"—. Si el trabajo no está en la
lista, lo crea en el momento sin salir del formulario; también puede renombrar o eliminar uno de la
lista desde ahí. Después, en el Calendario, en el detalle "Ver" y en la tabla de planificaciones de
la venta, se ve qué hay que hacer sin abrir las notas.

**Why this priority**: es lo que el negocio usa para decidir cuánto tiempo bloquear al técnico; sin
este dato la agenda no sirve para planificar la jornada.

**Independent Test**: crear una instalación con dos trabajos elegidos (uno existente y uno creado al
vuelo), guardarla y verificar que los dos trabajos aparecen en el modal Ver, en el Calendario y en la
tabla del detalle de la venta.

**Acceptance Scenarios**:

1. **Given** el modal de nueva planificación con tipo Instalación, **When** el usuario elige
   "Colocación de vanitory" y "Cambio de filtro" en Trabajos a realizar y guarda, **Then** la
   planificación queda con esos dos trabajos y se muestran en todas las vistas de la planificación.
2. **Given** un trabajo que no está en la lista, **When** el usuario elige "＋ Crear…", escribe
   "Instalación de termotanque" y confirma, **Then** el trabajo se agrega a la lista, queda
   seleccionado en la planificación, y el formulario sigue abierto con lo que ya había cargado.
3. **Given** el tipo Envío, **When** el usuario abre o cambia el formulario a Envío, **Then** el
   campo Trabajos a realizar no se muestra y la planificación se guarda sin trabajos.
4. **Given** una instalación con trabajos cargados, **When** el usuario cambia el tipo a Envío y
   guarda, **Then** los trabajos se quitan de esa planificación.
5. **Given** un trabajo usado en alguna planificación, **When** el usuario intenta eliminarlo de la
   lista, **Then** el sistema no lo elimina y le avisa que está en uso (puede renombrarlo).
6. **Given** un trabajo que no se usa en ninguna planificación, **When** el usuario lo elimina,
   **Then** desaparece de la lista.

---

### User Story 2 - Agendar un trabajo de varios días (Priority: P1)

Quien agenda una instalación que lleva dos o más días carga **una sola** planificación con fecha
desde y fecha hasta, en vez de duplicarla. El Calendario la muestra ocupando todos esos días.

**Why this priority**: hoy la única forma es cargar una planificación por día, lo que duplica el
trabajo y confunde (dos instalaciones que en realidad son una, con dos estados que hay que mantener
por separado).

**Independent Test**: crear una planificación del 14/12/2026 al 15/12/2026, verificarla en el
Calendario como un único evento que cubre los dos días, y verificar que en la vista del día 15 sola
también aparece.

**Acceptance Scenarios**:

1. **Given** el modal de planificación, **When** el usuario carga Fecha desde 14/12/2026 y Fecha
   hasta 15/12/2026 y guarda, **Then** queda una sola planificación que el Calendario muestra
   cubriendo el 14 y el 15.
2. **Given** el modal con Fecha desde cargada y Fecha hasta vacía, **When** guarda, **Then** la
   planificación queda de un solo día (fecha hasta = fecha desde).
3. **Given** Fecha hasta anterior a Fecha desde, **When** intenta guardar, **Then** el sistema
   rechaza el guardado con un mensaje claro en el campo Fecha hasta.
4. **Given** una planificación del 14 al 15/12, **When** el usuario mira el Calendario en una vista
   que sólo incluye el 15 (vista día del 15 o la semana que empieza el 15), **Then** la
   planificación aparece.
5. **Given** una planificación del 14 al 15/12 en el Calendario, **When** el usuario la arrastra
   para que empiece el 21/12, **Then** queda del 21 al 22/12 (se mueve el rango completo, conserva
   la cantidad de días) y el cambio se guarda; si el guardado falla, el evento vuelve a su lugar.
6. **Given** el modal "Ver" y la tabla del detalle de Venta, **When** la planificación es de varios
   días, **Then** muestran "14/12/2026 al 15/12/2026"; si es de un día, muestran una sola fecha
   como hoy.

---

### User Story 3 - Horario desde/hasta o todo el día (Priority: P2)

Quien agenda indica el horario de trabajo con hora desde y hora hasta, o marca "Todo el día" cuando
el técnico queda tomado la jornada completa. Con "Todo el día" marcado no se piden horas.

**Why this priority**: completa la información de la agenda; el día entero ya existe implícitamente
(planificación sin hora), así que es menos urgente que los trabajos y el rango de días.

**Independent Test**: crear una planificación de 09:00 a 13:00 y otra con "Todo el día"; verificar
cómo se muestran en el Calendario (franja horaria vs. franja de día completo), en Ver y en la tabla.

**Acceptance Scenarios**:

1. **Given** el modal con "Todo el día" desmarcado, **When** el usuario carga hora desde 09:00 y
   hora hasta 13:00 y guarda, **Then** la planificación queda con ese horario y el Calendario (vista
   semana o día) la dibuja de 09:00 a 13:00.
2. **Given** el modal, **When** el usuario marca "Todo el día", **Then** los campos de hora se
   ocultan y la planificación se guarda sin horario; en el Calendario va a la franja de día completo.
3. **Given** "Todo el día" desmarcado, **When** el usuario intenta guardar sin hora desde, **Then**
   el sistema pide la hora desde.
4. **Given** hora hasta menor o igual que hora desde, **When** intenta guardar, **Then** el sistema
   rechaza el guardado con un mensaje en el campo Hora hasta.
5. **Given** hora desde cargada y hora hasta vacía, **When** guarda, **Then** se acepta (se sabe a
   qué hora empieza, no a qué hora termina).
6. **Given** una planificación de varios días con horario 09:00 a 17:00, **When** se muestra, **Then**
   se entiende que el horario es el de cada jornada (de 9 a 17 todos los días del rango), no un
   bloque continuo desde las 9 del primer día hasta las 17 del último.

---

### User Story 4 - Planificaciones existentes sin pérdida de datos (Priority: P1)

Las planificaciones ya cargadas en producción se siguen viendo igual que hoy tras el cambio.

**Why this priority**: el módulo ya está en uso; cualquier dato que se pierda o cambie de día es una
cita con un cliente que se pierde.

**Independent Test**: comparar, antes y después de la actualización, la fecha y la hora de cada
planificación existente.

**Acceptance Scenarios**:

1. **Given** una planificación existente con fecha 10/12/2026 y hora 15:30, **When** se aplica la
   actualización, **Then** queda desde 10/12/2026 hasta 10/12/2026, hora desde 15:30, sin hora
   hasta, sin trabajos, y no "Todo el día".
2. **Given** una planificación existente sin hora, **When** se aplica la actualización, **Then**
   queda como "Todo el día" de un solo día.

---

### Edge Cases

- **Un rango largo por error** (ej. hasta 2027 en vez de 2026): se acepta, pero se limita a un
  máximo de 31 días entre desde y hasta para que un error de tipeo no llene el Calendario de un año.
- **Cambiar de tipo con trabajos cargados**: pasar de Instalación a Otro conserva los trabajos;
  pasar a Envío los quita al guardar (FR-004).
- **Trabajo renombrado**: las planificaciones que lo usan muestran el nombre nuevo (es el mismo
  trabajo, no una copia).
- **Nombre de trabajo repetido**: crear un trabajo con el mismo nombre que uno existente (sin
  distinguir mayúsculas) reutiliza el existente en lugar de duplicarlo; renombrar a un nombre ya
  usado por otro trabajo se rechaza.
- **Arrastrar en el Calendario a una franja horaria** un evento de "Todo el día": pasa a tener hora
  desde igual a la franja donde se soltó y sigue sin hora hasta; un evento con horario soltado en
  otra franja corre hora desde y hora hasta lo mismo (si la hora hasta pasaría la medianoche, queda
  vacía); arrastrar un evento con horario a
  la franja de día completo lo deja como "Todo el día". En ambos casos se conserva la cantidad de
  días del rango.
- **Cambiar la fecha desde a una posterior a la fecha hasta** en el formulario: la fecha hasta se
  ajusta sola a la nueva fecha desde (no se deja un rango inválido para que lo descubra el guardado);
  si fecha hasta estaba vacía, se completa con la fecha desde.
- **Un trabajo eliminado desde "Editar lista" mientras estaba elegido** en el formulario abierto: se
  quita también de la selección (no puede eliminarse si estaba guardado en otra planificación, FR-005).
- **Planificación de varios días con estado**: el estado (Pendiente / Instalado / Cancelada) es uno
  solo para toda la planificación, no por día.
- **Filtros por fecha** de la tabla del detalle de Venta y del Calendario: una planificación entra en
  un período si **alguno** de sus días cae dentro de él.
- **Nueva Venta (modo borrador)**: el resumen del botón "Agendar instalación / envío" muestra el
  rango y los trabajos elegidos; si la planificación no valida, la venta no se guarda (comportamiento
  actual de la spec 107, sin cambios).

## Requirements *(mandatory)*

### Functional Requirements

**Trabajos a realizar**

- **FR-001**: El sistema MUST mantener una lista de **Trabajos** (nombre) que el negocio puede
  ampliar, renombrar y depurar desde el propio formulario de planificación, sin salir de él: opción
  "＋ Crear…" al final del buscador (mismo patrón que Técnico y Transportista) y un acceso "Editar
  lista" junto a la etiqueta que muestra todos los trabajos con renombrar y eliminar por fila. (A
  diferencia de Técnico/Transportista, que son de selección única, acá se eligen varios: un ícono de
  lápiz/tacho junto a la etiqueta no sabría sobre cuál de los elegidos actuar.)
- **FR-002**: Una planificación de tipo **Instalación** u **Otro** MUST poder tener **cero, uno o
  varios** trabajos de la lista. El campo es opcional.
- **FR-003**: En planificaciones de tipo **Envío** el campo Trabajos a realizar MUST NOT mostrarse
  en el formulario.
- **FR-004**: Al guardar una planificación de tipo Envío, el sistema MUST dejarla sin trabajos, aunque
  antes los tuviera.
- **FR-005**: El sistema MUST impedir eliminar un trabajo que esté asignado a alguna planificación
  (cualquier estado), avisando que está en uso.
- **FR-006**: Crear un trabajo con un nombre que ya existe (sin distinguir mayúsculas ni espacios
  de los extremos) MUST reutilizar el existente; renombrar uno con el nombre de otro existente MUST
  rechazarse con un mensaje.
- **FR-007**: La lista MUST arrancar con dos trabajos de ejemplo pedidos por el negocio:
  "Colocación de vanitory" y "Cambio de filtro".
- **FR-008**: Los trabajos de una planificación MUST mostrarse en: el modal "Ver" (lista completa),
  el Calendario (en el texto del evento, después del técnico, separados por coma; si no entra se
  corta como el resto del título) y la tabla de planificaciones del detalle de Venta (debajo del
  tipo, en letra chica, sin columna nueva). En todos los casos se listan en orden alfabético.

**Rango de fechas**

- **FR-009**: Una planificación MUST tener **fecha desde** (obligatoria) y **fecha hasta**
  (opcional en el formulario; si se deja vacía, se guarda igual a la fecha desde).
- **FR-010**: El sistema MUST rechazar una fecha hasta anterior a la fecha desde, y un rango de más
  de 31 días.
- **FR-011**: El Calendario MUST mostrar una planificación de varios días como **un único evento**
  que cubre todos sus días, y MUST incluirla en cualquier período visible que toque alguno de ellos.
- **FR-012**: Los filtros por fecha de la tabla de planificaciones MUST incluir una planificación si
  alguno de sus días cae dentro del período filtrado.
- **FR-013**: Arrastrar un evento en el Calendario MUST mover el rango completo (desde y hasta) la
  misma cantidad de días, conservando la duración; si el guardado falla, el evento MUST volver a su
  posición anterior (comportamiento actual).
- **FR-014**: El modal "Ver", la tabla del detalle de Venta y el resumen del borrador en Nueva Venta
  MUST mostrar el rango como "dd/mm/aaaa al dd/mm/aaaa" cuando la planificación abarca más de un día,
  y una sola fecha cuando es de un día.

**Horario**

- **FR-015**: El formulario MUST ofrecer la casilla **"Todo el día"**; marcada, oculta los campos de
  hora y la planificación se guarda sin horario.
- **FR-016**: Con "Todo el día" desmarcado, **hora desde** MUST ser obligatoria y **hora hasta**
  opcional; si se carga hora hasta, MUST ser posterior a la hora desde.
- **FR-017**: Las horas MUST seguir cargándose como texto de 24 h (acepta "9", "930" o "9:30", como
  hoy), nunca con el selector nativo del navegador.
- **FR-018**: El horario MUST interpretarse como la **jornada de cada día** del rango. En el
  Calendario, una planificación de un solo día con horario se dibuja en su franja horaria (de hora
  desde a hora hasta); una de varios días se dibuja como barra de días completos con el horario
  escrito en el texto del evento; una "Todo el día" va en la franja de día completo.
- **FR-019**: El modal "Ver" y la tabla del detalle de Venta MUST mostrar el horario como
  "09:00 a 13:00", "desde las 09:00" (sin hora hasta) o "Todo el día".

**Alcance y datos existentes**

- **FR-020**: Los cambios MUST aplicarse en todos los lugares donde hoy se carga o se ve una
  planificación: modal de alta/edición (desde el detalle de Venta, desde el Calendario y en modo
  borrador desde Nueva Venta), modal "Ver", menú flotante del Calendario, tabla del detalle de Venta
  y el Calendario.
- **FR-021**: Las planificaciones existentes MUST conservarse: fecha → fecha desde y fecha hasta;
  hora → hora desde (sin hora hasta); sin hora → "Todo el día"; sin trabajos.
- **FR-022**: El sistema MUST seguir sin generar movimientos de stock, de tesorería ni comprobantes
  fiscales por ninguna operación de planificaciones o de trabajos (garantía central del módulo,
  spec 107).
- **FR-023**: Quien puede crear planificaciones MUST poder crear, renombrar y eliminar trabajos desde
  el formulario (mismo criterio que Transportista: sin permisos propios).

### Key Entities *(include if feature involves data)*

- **Trabajo**: tarea que se realiza en una planificación (ej. "Colocación de vanitory"). Atributo:
  nombre (único). Se relaciona con muchas planificaciones.
- **Planificación** (existente, se amplía): pasa de "fecha + hora" a **fecha desde, fecha hasta,
  todo el día, hora desde, hora hasta**, y se relaciona con **cero o más Trabajos** (sólo si es de
  tipo Instalación u Otro). El resto (tipo, estado, técnico/transportista, responsable, ventas,
  dirección, notas) no cambia.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Una instalación de dos días se agenda con **una** planificación en lugar de dos, y se
  marca como instalada con **un** solo cambio de estado.
- **SC-002**: En el Calendario y en el modal "Ver", quien mira la agenda identifica qué trabajos hay
  que hacer y el horario sin abrir el formulario de edición ni leer las notas.
- **SC-003**: El 100 % de las planificaciones existentes al momento de actualizar conservan su día y
  su hora (verificable comparando antes/después).
- **SC-004**: Cargar un trabajo nuevo que no está en la lista lleva menos de 30 segundos y no obliga
  a salir del formulario ni a perder lo ya cargado.
- **SC-005**: Ninguna planificación de varios días deja de verse en el Calendario por estar mirando
  sólo uno de sus días intermedios o finales.

## Assumptions

- "Lo que diga la venta en sí" (mensaje de Tania) se cubre con la lista editable: el usuario elige
  o crea el trabajo; no se precarga automáticamente desde los productos de la venta (decisión del
  usuario, 09/12/2026: lista de trabajos, no texto libre).
- Los trabajos no llevan duración estimada, precio ni técnico asociado: son sólo un nombre. Decidir
  si se toma el día entero sigue siendo decisión de quien agenda (con la casilla "Todo el día").
- El estado de la planificación es único para todo el rango (no hay estado por día).
- El límite de 31 días por planificación alcanza para cualquier trabajo real del negocio; se puede
  ampliar si aparece un caso.
- El horario de un rango de varios días es la jornada diaria (mismo horario todos los días); no se
  contempla un horario distinto por día.
- Fuera de alcance: estirar/achicar un evento desde el Calendario para cambiar la fecha hasta (se
  cambia desde Editar), filtrar el Calendario por trabajo, control de solapamiento de horarios
  (sigue fuera, como en la spec 107) y una pantalla de administración propia de Trabajos.
- La casilla "Todo el día" no se ofrece como filtro: es sólo cómo se agenda.
