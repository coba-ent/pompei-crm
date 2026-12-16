# Feature Specification: Bot ML — respuesta encontrada para las preguntas de publicaciones

**Feature Branch**: `128-sugerencias-preguntas-ml`

**Created**: 2026-12-15

**Status**: Lista para implementar

**Input**: User description: "cuando hacen una pregunta que el modelo analice y capaz que en el contexto ya
tiene la respuesta y le facilitás al que lo va a responder manual la información… 'che, esto lo tenés en
negro', y lo tenés en negro efectivamente, y eso ya lo puede saber el modelo… Lo que no se puede responder,
no pasa nada."

## Contexto

Las preguntas de publicaciones (antes de comprar) se contestan a mano. El bot de la spec 126 sólo sugiere en
la mensajería de una compra, con textos fijos. Acá no sirve un texto fijo: se pregunta por medidas, stock,
colores, compatibilidad. Pero la respuesta suele estar en la publicación (medidas, material, garantía,
horarios), en el stock del CRM o en una pregunta anterior que Pompei ya contestó.

Volumen real: unas 3 preguntas por día, 448 en 7 meses sobre 101 publicaciones.

**Regla de Mercado Libre que manda**: cada pregunta admite **una sola respuesta**. Por eso el bot nunca
propone un "recibimos tu consulta, te contestamos después": gastaría la única respuesta.

**Vocabulario**: *fuente* = dato real que se le da al bot (publicación, producto del CRM, producto parecido,
respuesta anterior). *Respuesta encontrada* = sugerencia cuyo texto se apoya en
fuentes. *Dato útil* = algo relacionado que no alcanza para contestar.

## Clarifications

### Session 2026-12-15

Decididas con lo que ya dijo el usuario o con el valor más seguro:

- Q: ¿Qué pasa si no encuentra la respuesta? → A: no propone texto; queda pendiente como hoy, con una línea
  discreta que lo dice (para que no parezca una falla).
- Q: ¿Y si encuentra algo que no alcanza? → A: muestra el dato para el vendedor, sin proponer texto.
- Q: ¿Puede redactar libremente? → A: sí, es un cambio respecto de la spec 126, sólo para preguntas y sólo con
  lo que esté en las fuentes; el sistema lo comprueba antes de mostrarlo.
- Q: ¿Puede ver toda la base? → A: ve los productos, su stock y lo publicado. **No** costos, proveedores,
  clientes, ventas ni precios internos: el texto termina en una página pública.
- Q: ¿Ofrece productos que no están publicados? → A: no en el texto; se los muestra al vendedor como dato.
- Q: ¿Dice cuántas unidades hay? → A: no, dice si hay o no hay. El vendedor sí ve la cantidad.
- Q: ¿Esto habilita que conteste solo? → A: no. Queda fuera de alcance.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Encontrar la respuesta lista (Priority: P1)

Entra una pregunta. Al abrirla, el vendedor ve un texto propuesto y de dónde salió. Lo usa, lo cambia si
quiere y aprieta enviar.

**Why this priority**: es lo que se pidió.

**Independent Test**: con Mercado Libre y la IA simulados, recibir "¿qué medidas tiene?" y ver la sugerencia
con el dato y su fuente, sin que se envíe nada.

**Acceptance Scenarios**:

1. **Given** una publicación que dice 20 x 30 x 80 cm, **When** preguntan las medidas, **Then** en menos de 2
   minutos aparece el texto con esas medidas y la fuente "Publicación".
2. **Given** un producto parecido publicado, en negro y con stock, **When** preguntan "¿lo tenés en negro?",
   **Then** el texto dice que sí y cuál es; la fuente muestra el producto y su stock.
3. **Given** ese producto en negro con stock 0, **When** preguntan lo mismo, **Then** no dice que hay.
4. **Given** una pregunta igual ya contestada por una persona, **When** vuelven a hacerla, **Then** la propone
   y la fuente muestra la pregunta anterior y su fecha.
5. **Given** "¿tenés la misma más baja?" y después "¿y cuánto sale?", **When** decide, **Then** entiende la
   segunda con la primera.
6. **Given** una respuesta encontrada, **When** la persona aprieta "Usar sugerencia" y envía, **Then** sale por
   el circuito actual y queda registrado si la cambió.

---

### User Story 2 - Que nunca invente (Priority: P1)

La respuesta es pública y compromete a Pompei. Si el dato no está, no se propone.

**Why this priority**: una medida o un stock inventado es peor que no sugerir nada.

**Independent Test**: simular respuestas de la IA con un número inventado, una cita inexistente, un teléfono y
una promesa de fecha, y comprobar que ninguna aparece como texto propuesto.

**Acceptance Scenarios**:

1. **Given** que la IA propone un número que no está en las fuentes, **When** se comprueba, **Then** no se
   muestra ese texto.
2. **Given** que cita algo que la fuente no dice, **When** se comprueba, **Then** esa cita no cuenta; sin citas
   válidas no hay texto.
3. **Given** "¿cuándo les vuelve a entrar?", **When** no hay fecha en las fuentes, **Then** no promete ninguna.
4. **Given** una respuesta anterior que dice "sí, hay stock", **When** preguntan por stock, **Then** vale el
   stock de hoy y no la respuesta vieja.

---

### User Story 3 - Dato útil o nada (Priority: P2)

El bot encontró algo relacionado pero no la respuesta, o no encontró nada.

**Why this priority**: le ahorra al vendedor buscar en el CRM, y explica por qué no hay texto.

**Independent Test**: preguntar por una cajonera más baja de 3 cajones, con una parecida sin stock y sin dato de
cajones, y ver el dato sin texto propuesto.

**Acceptance Scenarios**:

1. **Given** ese caso, **When** decide, **Then** muestra "No alcanza para contestar, pero encontré esto" con el
   producto, su medida y su stock, sin botón de usar.
2. **Given** que no hay nada relacionado, **When** decide, **Then** muestra una línea discreta: "No encontré la
   respuesta en la publicación ni en el CRM".
3. **Given** cualquiera de los dos, **When** pasa el tiempo, **Then** la pregunta sigue Pendiente y el bot no
   creó ningún aviso en la campanita ni gestión.

---

### User Story 4 - Pedir, descartar y medir (Priority: P2)

El vendedor puede pedirla en preguntas anteriores, marcar "No corresponde", y después se mide cuánto sirvió.

**Why this priority**: sin medición no se sabe si vale la pena.

**Independent Test**: pedirla en una pregunta pendiente vieja, descartarla, y ver ambas cosas en el informe.

**Acceptance Scenarios**:

1. **Given** una pregunta pendiente sin sugerencia, **When** aprieta "Pedir sugerencia", **Then** el bot la
   analiza con los datos de ese momento.
2. **Given** preguntas de un período, **When** se corre el informe, **Then** salen en una fila propia: con
   respuesta (sin cambios, con cambios, descartadas, sin usar), con dato útil y sin respuesta.

### Edge Cases

- **El contestador que ya tiene la cuenta responde antes del minuto**: no se analiza nada.
- **Dos preguntas seguidas sin contestar**: desde la bandeja se contesta la última; el texto responde las dos
  si puede.
- **Publicación pausada o sin stock**: el dato va en la fuente; no dice que hay.
- **Publicación con variantes**: el stock y el precio son los de cada variante.
- **Mercado Libre no entrega la publicación**: no propone texto; muestra "No se pudo leer la publicación" con
  Reintentar.
- **Publicación sin vincular**: se usa sólo lo publicado y los productos parecidos.
- **Respuestas viejas del contestador automático**: no se usan, su calidad es despareja.
- **La publicación se contradice (ficha y descripción con medidas distintas)**: no propone texto; muestra los dos
  datos.
- **Mensaje agresivo o de riesgo, o "gracias"**: no propone nada.
- **Contestan horas después**: se ve a qué hora se consultaron los datos.
- **Preguntas pendientes de antes**: no se analizan solas; se piden a mano.
- **El comprador intenta manipular a la IA**: no tiene datos privados para revelar, se comprueba el texto y lo
  revisa una persona.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: Con el bot encendido, el sistema MUST analizar cada pregunta nueva de una publicación, un minuto
  después de la última, si sigue sin contestar.
- **FR-002**: El sistema MUST NOT enviar nada sin que una persona apriete enviar.
- **FR-003**: Las fuentes MUST ser: la publicación consultada en el momento (título, ficha, descripción, precio,
  stock, variantes, garantía, estado), el stock del producto vinculado, productos parecidos del CRM, respuestas
  anteriores de personas en esa publicación. La charla previa con ese comprador se usa para entender la pregunta,
  pero no respalda un texto.
- **FR-004**: El sistema MUST NOT pasarle a la IA costos, proveedores, precios internos, clientes, ventas ni el
  nombre del comprador.
- **FR-005**: Los productos parecidos MUST buscarse entre los productos activos, con palabras de la publicación
  y de la pregunta, e indicar si están publicados y su stock. Los no publicados MUST NOT respaldar un texto
  propuesto.
- **FR-006**: El precio MUST salir de lo publicado en Mercado Libre, nunca del precio de venta del CRM.
- **FR-007**: Stock, precio y fechas de ingreso MUST NOT tomarse de respuestas anteriores. Una medida que sólo está en
  una respuesta anterior se muestra como dato útil, sin texto. El costo del envío MUST NOT afirmarse nunca.
- **FR-008**: Antes de mostrar un texto, el sistema MUST comprobar que: cada cita existe en su fuente; hay al
  menos una cita válida; todo número del texto está en las fuentes citadas o en la pregunta; no tiene teléfonos,
  mails ni links; no promete plazos, reservas ni descuentos; no informa cantidades de stock; y no supera los 500
  caracteres. Si falla algo, no hay texto propuesto.
- **FR-009**: El resultado MUST ser uno de tres: respuesta encontrada (texto y fuentes), dato útil (sólo
  fuentes) o sin respuesta. Con confianza menor a 0,7, una respuesta pasa a dato útil.
- **FR-010**: La pantalla MUST mostrar, debajo del texto, cada fuente en palabras con su dato y la hora de
  consulta.
- **FR-011**: "Dato útil" y "sin respuesta" MUST mostrarse sin alarma, sin crear gestiones ni avisos en la
  campanita, y sin cambiar el estado de la conversación.
- **FR-012**: "Usar sugerencia", "No corresponde", "Pedir sugerencia" y "Reintentar" MUST funcionar como en la
  spec 126. Pedirla a mano vale también para preguntas anteriores pendientes.
- **FR-013**: El sistema MUST NOT proponer textos que sólo avisen que se recibió la consulta.
- **FR-014**: El gasto MUST contar para el tope diario de IA que ya existe, compartido.
- **FR-015**: Una falla del bot, la IA o Mercado Libre MUST NOT afectar la recepción ni la respuesta manual.
- **FR-016**: Los registros técnicos MUST NOT contener textos de compradores.
- **FR-017**: El informe del bot MUST mostrar las preguntas en fila propia y MUST NOT marcarlas "listas para
  contestarse solas".
- **FR-018**: MUST existir un comando para probar una pregunta suelta y para correr un examen con preguntas
  históricas, sin enviar nada y sin usar respuestas posteriores a cada pregunta examinada.
- **FR-019**: La pantalla de configuración MUST explicar qué hace el bot con las preguntas.
- **FR-020**: La mensajería post-venta MUST seguir funcionando igual.

### Key Entities

- **Sugerencia** (ya existe): suma las *fuentes* que la respaldan. Para preguntas, el caso es "pregunta".
- **Fuente**: tipo, título en palabras, dato citado.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: 0 respuestas enviadas sin que una persona apriete enviar.
- **SC-002**: En el examen con al menos 60 preguntas reales revisadas, 0 textos con un dato inventado y 90 % o
  más de los textos propuestos correctos. Si no llega, no se sube a producción.
- **SC-003**: El examen informa qué proporción de preguntas recibe respuesta, dato útil o nada.
- **SC-004**: El 95 % de los análisis aparece antes de 2 minutos de la pregunta.
- **SC-005**: El costo medio es menor a USD 0,02 por pregunta y entra en el tope de USD 0,50 por día.

## Out of Scope

- Que el bot conteste preguntas solo.
- Identificar o apagar el contestador que ya tiene la cuenta.
- Leer las fotos de la publicación.
- Avisar cuando vuelve a haber stock.
- Aplicar esta búsqueda a las consultas de producto de la mensajería post-venta (puede ser el paso siguiente).

## Assumptions

- La publicación está al día: si está mal, la sugerencia también; por eso se muestra la fuente.
- Los productos del CRM casi no tienen descripción: lo que aporta el CRM es nombre, código y stock.
- Las preguntas históricas sobre stock y precio no se pueden corregir contra los datos de hoy: el examen las
  aparta del puntaje.

## Dependencies

- Specs 124, 126 y 127, en producción. Cambia FR-012 de la 126 ("las preguntas no tienen sugerencias").
