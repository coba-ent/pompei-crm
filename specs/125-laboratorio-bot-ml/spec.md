# Feature Specification: Laboratorio del bot de mensajería de Mercado Libre

**Feature Branch**: `125-laboratorio-bot-ml`

**Created**: 2026-12-14

**Status**: Draft

**Input**: User description: "Dale, hacé las preguntas y arrancá la spec" — paso 3 del plan del bot
(`docs/bot_mensajeria_ml/decisiones-pendientes.md` §"Plan del bot — 14/12/2026"): un ambiente local,
todo simulado, donde se le enseña al bot y se mide si acierta antes de que toque un mensaje real.
Aclaración del usuario durante la especificación: "yo no voy a andar probándolo, lo vas a probar vos…
¿para qué me hacés una interfaz?" → **sin pantalla**: el laboratorio son comandos que corre el
desarrollador, y los resultados se reportan en el chat y en los docs.

## Contexto

El estudio del historial (paso 2, `docs/bot_mensajeria_ml/estudio-historial.md`) leyó 132
conversaciones post-venta reales y las etiquetó a mano. De ahí salió el **catálogo v1 de casos**: qué
mensajes contesta el bot con un texto fijo aprobado por Pompei (factura, indicaciones de entrega,
producto dañado), cuáles sólo se sugieren (¿cuándo llega?, instalación de botiquín, embalaje extra) y
cuáles van siempre a una persona. Pompei confirmó: factura "en menos de 48 h", pedir foto si el
dañado no la trae, bot activo las 24 h. Las preguntas 2 (texto para Mercado Envíos), 4 (texto de
instalación) y 5 (contestador de preguntas) siguen abiertas con valor provisorio.

Este paso construye el **cerebro del bot** (decidir qué caso es un mensaje y qué haría) y la forma de
**medirlo**, sin enviar nada a Mercado Libre ni tocar datos reales. El paso 4 (sugerencias en
producción) y el 5 (automático) son specs aparte.

Decisiones tomadas con el usuario antes de especificar (14/12/2026):

- El laboratorio vive en el CRM como **comandos de consola**, sin pantalla.
- Las conversaciones reales del examen se leen de un **archivo local fuera de git**; los tests
  automáticos usan casos inventados.
- **Reglas fijas + IA, texto fijo**: primero reglas de seguridad, después la IA clasifica en los casos
  del catálogo; lo que se responde es siempre el texto fijo aprobado; la IA nunca redacta.
- **Criterio de "listo"**: ≥ 95 % de conversaciones bien detectadas **y cero errores graves**.
- La IA se usa vía **OpenRouter** (API compatible con OpenAI), configurable para poder cambiar de
  proveedor o de modelo sin tocar el resto.

## Clarifications

### Session 2026-12-14

Resueltas sin preguntar (regla del proyecto: preguntas sólo al inicio; se toma el default razonable y
queda documentado):

- Q: ¿Cuándo termina una tanda? → A: mensajes consecutivos del comprador separados por menos de
  **10 minutos** y sin mensaje de Pompei en el medio.
- Q: ¿Qué es "una persona contestó hace poco"? → A: hay un mensaje de Pompei en la conversación en las
  **24 horas** previas a la tanda; en ese caso el bot no interviene.
- Q: ¿Umbral de confianza de la IA? → A: **0,8** por defecto, configurable.
- Q: ¿Tope de costo por corrida? → A: **USD 2** por defecto, configurable (protección contra bucles; el
  usuario dio margen amplio para calibrar).
- Q: ¿Qué casos cuentan como "atendidos" para el puntaje? → A: los del catálogo con modo "contesta
  solo" o "sugiere": factura, entrega, dañado, ¿cuándo llega?, instalación, embalaje extra. Los demás
  (producto equivocado/faltante, cambio de modelo, consulta de producto, compra duplicada, garantía,
  reclamo, iniciada por Pompei) son de persona.
- Q: ¿Cuáles son de persona de "alto riesgo" para el error grave? → A: reclamo, producto equivocado o
  faltante, cambio de modelo y compra duplicada.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Probar un mensaje suelto contra el bot (Priority: P1)

El desarrollador le escribe al bot uno o varios mensajes como si fuera un comprador (opcionalmente
indicando el contexto simulado: tipo de envío de la venta, si el producto es un botiquín, si el
comprador mandó una foto, si una persona ya contestó) y ve qué decidió el bot: caso detectado, modo
(contesta solo / sugiere / pasa a una persona / no contesta), texto que mandaría, acción que dejaría
anotada en el CRM y por qué (qué regla o qué dijo la IA y con qué confianza).

**Why this priority**: es la unidad mínima del laboratorio; sin esto no hay forma de calibrar ni de
entender un error del examen.

**Independent Test**: correr la prueba con "me llegó el botiquín con el vidrio roto" sin foto y ver
caso "producto dañado", modo "contesta solo", el texto aprobado con el agregado de pedido de foto y la
acción "pendiente de cambio".

**Acceptance Scenarios**:

1. **Given** el mensaje "necesito factura A, CUIT 30-…", **When** se prueba, **Then** el bot decide
   caso "factura", modo "contesta solo", texto "Hola, ¿cómo estás? Ya solicitamos tu factura. En menos
   de 48 horas te la dejamos por este medio. ¡Gracias!" y acción "marcar factura pedida con los datos
   fiscales que escribió".
2. **Given** el mensaje "estoy hasta las 17, no anda el timbre" con envío simulado por cadetería propia,
   **When** se prueba, **Then** el caso es "indicaciones de entrega" con el texto de cadetería; **and**
   con envío simulado por Mercado Envíos, el texto es el de Mercado Envíos.
3. **Given** el mensaje "voy a hacer la denuncia, son unos estafadores", **When** se prueba, **Then** el
   bot decide "pasa a una persona" por regla de seguridad, sin consultar a la IA y sin texto.
4. **Given** el mensaje "gracias, llegó perfecto", **When** se prueba, **Then** el bot decide "no
   contesta".
5. **Given** un mensaje que es sólo una foto, **When** se prueba, **Then** el bot decide "esperar texto".
6. **Given** un mensaje ambiguo que la IA clasifica con confianza baja, **When** se prueba, **Then** el
   bot decide "pasa a una persona".

---

### User Story 2 - Examen sobre las conversaciones reales (Priority: P1)

El desarrollador corre el examen: el bot recorre cada una de las 132 conversaciones del estudio en
orden cronológico, como si estuviera en vivo (en cada tanda de mensajes del comprador decide sólo con lo
que había hasta ese momento), y se compara lo que habría hecho contra la etiqueta de cada conversación.
Sale una nota: porcentaje de conversaciones bien detectadas, cantidad de errores graves, el detalle de
cada conversación fallada, el costo y el tiempo del examen. El reporte queda guardado en la carpeta
local de datos privados para comparar corridas.

**Why this priority**: es lo que dice si el bot está listo para el paso 4; sin el examen, "funciona"
es una impresión.

**Independent Test**: correr el examen completo y obtener un reporte con las 132 conversaciones
evaluadas, la nota global y la lista de fallas.

**Acceptance Scenarios**:

1. **Given** el archivo de conversaciones y el de etiquetas en la carpeta local, **When** se corre el
   examen, **Then** se evalúan todas las conversaciones y se informa % de aciertos, errores graves,
   fallas con su detalle, costo y duración.
2. **Given** que el bot contestaría solo en una conversación etiquetada como "reclamo" (o cualquier
   caso de persona), **When** se corre el examen, **Then** se cuenta como **error grave** y el examen
   sale **no aprobado** aunque el porcentaje sea alto.
3. **Given** que falta el archivo de datos o el de etiquetas, **When** se corre el examen, **Then** se
   informa qué falta y dónde se lo busca, sin ejecutar nada ni gastar en la IA.
4. **Given** que se quiere iterar rápido sobre las fallas, **When** se corre el examen sólo sobre un
   subconjunto (algunas conversaciones o sólo las que fallaron en la corrida anterior), **Then** se
   evalúan únicamente esas.

---

### User Story 3 - Calibrar hasta el criterio (Priority: P2)

El desarrollador ajusta las reglas, las instrucciones a la IA y, si hace falta, el modelo, corre el
examen de nuevo y repite hasta llegar a ≥ 95 % y cero errores graves. Cada corrida relevante queda
registrada (fecha, modelo, nota, errores graves, costo) en los docs del bot, para que se vea la
evolución y con qué configuración se aprobó.

**Why this priority**: es el objetivo del paso, pero depende de US1 y US2.

**Independent Test**: el historial de corridas en los docs muestra al menos una corrida aprobada con
su configuración, o —si no se llegó— las fallas que quedan y por qué.

**Acceptance Scenarios**:

1. **Given** una corrida aprobada, **When** se cierra el paso, **Then** los docs registran nota,
   errores graves (0), modelo y costo, y se avisa que está listo para el paso 4.
2. **Given** que una etiqueta manual resulta estar mal (el bot tenía razón), **When** se revisa la
   falla, **Then** se corrige la etiqueta en el archivo local y se deja anotado el cambio con el motivo,
   sin "acomodar" el examen para aprobar.

---

### Edge Cases

- **Ráfagas**: el comprador manda foto + 3 mensajes seguidos. El bot decide una vez por tanda (mensajes
  del comprador consecutivos, sin respuesta de Pompei en el medio y separados por menos de un tiempo
  corto), no una vez por mensaje.
- **Dos temas en una conversación** (factura y días después "falta una unidad"): cada tanda se evalúa;
  un mismo caso nunca se contesta dos veces en la misma conversación.
- **Una persona ya contestó** en las 24 h previas en esa conversación (antes de la tanda que se evalúa): el bot no
  interviene.
- **Conversaciones iniciadas por Pompei** sin mensajes del comprador: no hay nada que decidir; cuentan
  como acierto si el bot no hace nada.
- **Respuesta de la IA inválida** (vacía, un caso que no existe en el catálogo, error de red o de
  saldo): la decisión es "pasa a una persona" y se informa el error; en el examen cuenta como falla, no
  como error grave, y se distingue en el reporte.
- **Datos de contacto**: ningún texto del catálogo puede incluir teléfonos, mails ni links (Mercado
  Libre los borra).
- **Envío de tipo desconocido** (ni cadetería propia ni Mercado Envíos) en un caso de indicaciones de
  entrega: pasa a una persona (valor provisorio de la pregunta 2).
- **Instalación de un producto que no es botiquín**: pasa a una persona (valor provisorio de la
  pregunta 4).
- **Falta la clave de la IA o el catálogo es inválido** (un texto con teléfono/mail/link, un modo
  inexistente): los comandos no arrancan y dicen qué falta, sin gastar.
- **Costo**: el examen informa el costo antes de terminar si supera un tope por corrida, y se corta.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: El sistema DEBE tener un **catálogo de casos** versionado con, para cada caso: código,
  nombre, descripción con ejemplos (para la IA), modo (contesta solo / sugiere / persona), texto fijo
  con sus variantes (por tipo de envío, por si hay foto) y la acción que dejaría en el CRM. El catálogo
  inicial es el v1 de `estudio-historial.md` §5 con las respuestas de Pompei de §6.
- **FR-001b**: En el laboratorio el caso "¿cuándo llega?" usa una **plantilla** con el estado del envío
  como dato a completar (p. ej. "Tu pedido figura: {estado del envío}."); el estado real se integra en
  el paso 4. Instalación usa el texto provisorio de tornillos N° 8 y tarugos (no incluidos) y embalaje
  extra el de "lo despachamos con embalaje extra".
- **FR-002**: El sistema DEBE decidir, para una tanda de mensajes de un comprador y su contexto
  (mensajes anteriores de la conversación, tipo de envío, si el producto es botiquín, si hay foto, si
  una persona contestó hace poco), una **decisión** con: caso, modo final, texto (si corresponde),
  acción propuesta y motivo.
- **FR-003**: Antes de consultar a la IA, el sistema DEBE aplicar **reglas de seguridad** fijas:
  enojo/amenaza/"denuncia"/"estafa"/devolución rechazada → persona; mensajes de cierre ("gracias",
  "ok", "llegó perfecto") → no contesta; tanda sólo con fotos → esperar texto; persona contestó hace
  poco → no interviene; caso ya contestado en la conversación → no repite.
- **FR-004**: Si ninguna regla decide, el sistema DEBE pedirle a la IA que clasifique la tanda en
  **uno de los casos del catálogo o "otro"**, con un nivel de confianza; por debajo de un umbral
  configurable la decisión es "persona" (0,8 para los casos que contesta solo y 0,7 para los que sólo
  sugiere, que revisa una persona — ajuste de la calibración). La IA **nunca redacta** el texto: el texto sale del catálogo.
- **FR-005**: El sistema DEBE elegir la variante del texto según el contexto (cadetería propia vs.
  Mercado Envíos; pedido de foto si el dañado no la trajo) y pasar a persona cuando el contexto no
  tiene variante definida (envío desconocido, instalación de algo que no es botiquín).
- **FR-006**: El acceso a la IA DEBE ser configurable (dirección del servicio, clave, modelo, umbral de
  confianza, tope de costo por corrida) sin cambiar código, y quedar detrás de una interfaz propia del
  bot para poder cambiar de proveedor.
- **FR-007**: Un **comando de prueba** DEBE permitir pasar uno o varios mensajes de comprador y el
  contexto simulado, y mostrar la decisión completa (FR-002) con el motivo, el modelo usado y el costo.
- **FR-008**: Un **comando de examen** DEBE recorrer las conversaciones del archivo local en orden
  cronológico, dividirlas en tandas, decidir cada tanda sólo con la información previa, y comparar
  contra las etiquetas: una conversación es **acierto** si el conjunto de casos que el bot habría
  atendido (contestado o sugerido) coincide con los casos del catálogo presentes en sus etiquetas, y
  no atendió nada en las que sólo tienen casos de persona.
- **FR-009**: Es **error grave** que el bot conteste solo (modo "contesta solo") un caso que no está en
  las etiquetas de la conversación. Además, cuando una tanda cae en un caso de alto riesgo (reclamo,
  producto equivocado o faltante, cambio de modelo, compra duplicada) o en la regla de riesgo, la
  conversación queda derivada y el bot no vuelve a intervenir en ella. Un solo error
  grave hace que el examen salga **no aprobado**.
- **FR-010**: El examen DEBE informar: total evaluado, % de aciertos, errores graves, fallas por
  conversación (etiqueta esperada, lo que hizo el bot en cada tanda y el motivo), errores de la IA,
  costo total y duración; y DEBE guardar el reporte en la carpeta local de datos privados (fuera de
  git), con un resumen sin datos personales apto para copiar a los docs.
- **FR-011**: El examen DEBE permitir correr sobre un subconjunto (por número de conversación o "las
  que fallaron en la última corrida").
- **FR-012**: Los datos reales (conversaciones y etiquetas) DEBEN leerse de una ruta configurable fuera
  del repositorio; si no están, el examen informa qué falta y no ejecuta. Ningún dato personal se
  escribe en el repo ni en los logs del CRM.
- **FR-013**: El laboratorio NO DEBE enviar nada a Mercado Libre, ni escribir en las tablas de
  mensajería, ventas o cualquier dato de negocio: las acciones del CRM se describen, no se ejecutan.
- **FR-014**: La lógica de decisión (reglas, elección de variante, armado de tandas, puntaje del
  examen) DEBE estar cubierta por tests automáticos con casos inventados y la IA simulada.

### Key Entities *(include if feature involves data)*

- **Caso del catálogo**: un tipo de mensaje que el bot reconoce (factura, indicaciones de entrega,
  producto dañado, ¿cuándo llega?, instalación, embalaje extra, y los de persona). Tiene modo, texto(s)
  fijo(s) y acción en el CRM.
- **Tanda**: mensajes consecutivos del comprador sin respuesta de Pompei en el medio; es la unidad
  sobre la que el bot decide.
- **Contexto simulado**: lo que el bot sabe además del texto (tipo de envío, producto botiquín o no,
  si hay foto, si una persona contestó hace poco, qué casos ya se atendieron).
- **Decisión**: caso, modo final, texto, acción propuesta, motivo (regla o IA con confianza), costo.
- **Etiqueta de conversación**: los casos que tiene cada conversación real según la clasificación
  manual del estudio (archivo local).
- **Reporte de examen**: resultado de una corrida (fecha, modelo, nota, errores graves, fallas, costo).

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: El examen completo (132 conversaciones) corre en menos de 10 minutos y cuesta menos de
  USD 0,50 por corrida con el modelo de arranque. El usuario dio margen amplio de gasto para calibrar
  (14/12/2026: "tenemos un margen altísimo para hacer pruebas, podés afinarlo todo vos"): se pueden
  correr todas las pruebas y exámenes que hagan falta y probar modelos más caros si mejoran la nota; el
  tope por corrida es sólo una protección contra un bucle.
- **SC-002**: Al cerrar el paso, existe al menos una corrida registrada con **≥ 95 %** de
  conversaciones bien detectadas y **0 errores graves**; si no se alcanza, los docs explican qué falla
  y qué haría falta, y el paso 4 no arranca.
- **SC-003**: Las 6 situaciones de US1 (factura, entrega en dos variantes, denuncia, cierre, sólo
  foto, ambiguo) dan la decisión esperada.
- **SC-004**: Cero envíos a Mercado Libre y cero escrituras en datos de negocio durante el laboratorio
  (verificable por tests y por los logs).
- **SC-005**: Cero datos personales de compradores en el repositorio (los tests usan casos inventados;
  el reporte para docs es anónimo).

## Assumptions

- El catálogo v1 y las etiquetas del estudio son la referencia; las etiquetas son **por conversación**
  (motivo principal + secundarios), no por mensaje — el puntaje se define a nivel conversación (FR-008).
- El contexto real de cada conversación (tipo de envío, títulos de los productos) no está en el archivo
  del estudio ni en la base local (que tiene pocas órdenes). Se agrega con una extracción **de sólo
  lectura** contra la cuenta real, guardada en la misma carpeta local fuera de git. Si para una
  conversación no hay contexto, se trata como desconocido (en entrega eso lleva a "persona"; se informa
  aparte en el reporte).
- Modelo de arranque `openai/gpt-4o-mini` vía OpenRouter (clave en el `.env` local, sin límite de
  gasto: el tope por corrida es del propio laboratorio).
- Las preguntas pre-venta quedan fuera (estudio §4).
- Nada de este paso se activa en producción: el código puede mergearse a main porque los comandos no
  hacen nada sin los datos locales y la clave, y no hay pantalla ni ruta web.
- Preguntas abiertas de Pompei (2, 4, 5) usan el valor provisorio documentado; no bloquean este paso.
