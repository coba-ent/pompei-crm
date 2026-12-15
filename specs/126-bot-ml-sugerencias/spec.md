# Feature Specification: Bot de mensajería de Mercado Libre — sugerencias en producción

**Feature Branch**: `126-bot-ml-sugerencias`

**Created**: 2026-12-15

**Status**: Implementada en local (15/12/2026), sin desplegar

**Input**: User description: "sí, de acuerdo, arrancá con la spec de sugerencias" — paso 4 del plan del
bot (`docs/bot_mensajeria_ml/decisiones-pendientes.md` §"Plan del bot — 14/12/2026"): el bot reconoce el
caso del mensaje y propone el texto fijo aprobado; **una persona aprieta enviar**. Sirve además para medir
con mensajes reales si algún caso está listo para contestarse solo (paso 5).

## Contexto

Pasos ya hechos: bandeja en tiempo real con la venta asociada (spec 124, en producción), estudio de 132
conversaciones reales (`docs/bot_mensajeria_ml/estudio-historial.md`) y cerebro del bot probado en el
laboratorio (spec 125): 95,5–96,2 % de aciertos y 0 errores graves con las etiquetas corregidas, que el
usuario aprobó el 15/12/2026. El bot se afinó con las mismas conversaciones con las que se lo examinó, así
que la medida que vale es la de este paso.

Hoy en la bandeja existe, oculta porque el bot está apagado, la versión vieja de las sugerencias (spec
033): una IA que **redacta** un texto libre para cada mensaje. No sirve para lo que pidió Pompei ("derivar
para dar tranquilidad") y además su clave de IA está rechazada. Esta spec la reemplaza.

**Vocabulario**: *tanda* = mensajes seguidos del comprador, separados por menos de 10 minutos y sin
respuesta del negocio en el medio. *Sugerencia* = lo que el bot decidió para una tanda: un caso y, si
corresponde, un texto. *Gestión* = algo que el negocio tiene que hacer por lo que pidió el comprador
(hacer la factura, gestionar el cambio…).

## Clarifications

### Session 2026-12-15

Decididas sin preguntar, con el default más seguro; quedan a la vista para que el usuario las revise
antes de implementar:

- Q: Cuando el bot detecta un caso, ¿qué queda hecho en el CRM? → A: una **gestión** abierta ("Factura
  pedida", "Cambio pendiente", "Indicación de entrega", "Embalaje extra") que se ve en la bandeja y en la
  venta, y que una persona marca como resuelta. No se modifica la venta, ni se emite ni se pide nada solo.
- Q: ¿La gestión se crea al detectar el caso o al enviar la respuesta? → A: **al detectar**. El pedido
  del comprador existe aunque se le conteste desde la app de Mercado Libre o con otro texto.
- Q: ¿Qué se muestra cuando el mensaje es para una persona? → A: el caso detectado y el aviso "lo tiene
  que ver una persona", sin texto sugerido.
- Q: ¿Qué pasa con las sugerencias de texto libre y con las preguntas de antes de comprar? → A: la
  versión vieja se elimina. Las preguntas pre-venta no tienen sugerencias (fuera del primer alcance,
  estudio §4).
- Q: ¿Se puede corregir al bot? → A: sí, con un botón **"No corresponde"**: descarta la sugerencia y su
  gestión, y cuenta como error en la medición.
- Q: ¿Cuándo se considera que un caso está listo para el paso 5? → A: **15 o más** sugerencias
  enviadas de ese caso, **95 % o más** de ellas sin cambios y **ningún** "No corresponde". Las que nadie
  usó se informan aparte y se revisan a mano: contestar desde la app de Mercado Libre no quiere decir que
  la sugerencia estuviera mal. Es una recomendación: lo decide el usuario, caso por caso, en otra spec.
- Q: ¿Cuánto espera el bot antes de decidir? → A: **1 minuto** desde el último mensaje del comprador, para
  que termine de escribir.
- Q: ¿Qué hace si una persona contestó en las últimas 24 h? → A: no sugiere nada, igual que haría el bot
  automático (así lo medido en este paso vale para el 5). Mandar una sugerencia sin cambios no cuenta como
  "una persona contestó". Siempre se puede pedir la sugerencia a mano.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Contestar con la sugerencia del bot (Priority: P1)

Entra un mensaje de un comprador después de la compra. Al minuto, en la conversación aparece el caso
reconocido y el texto propuesto. La persona lo revisa, aprieta "Usar sugerencia", lo cambia si quiere y
aprieta enviar.

**Why this priority**: es el corazón del paso 4; sin esto no hay nada que usar ni que medir.

**Independent Test**: con el bot encendido en local y la API de Mercado Libre simulada, recibir "necesito
factura A" y comprobar que aparece la sugerencia de factura, que nada se envía solo y que al enviarla
queda registrado quién la mandó y si la cambió.

**Acceptance Scenarios**:

1. **Given** el bot encendido, **When** un comprador escribe "necesito factura A, CUIT …" en la mensajería
   de una venta, **Then** en menos de 2 minutos la conversación muestra "Pide factura" y el texto aprobado,
   sin recargar la página y sin que se haya enviado nada.
2. **Given** una sugerencia con texto, **When** la persona aprieta "Usar sugerencia" y envía, **Then** el
   comprador recibe ese texto y queda registrado que salió de la sugerencia, sin cambios.
3. **Given** una sugerencia con texto, **When** la persona la modifica antes de enviar, **Then** se envía
   lo modificado y queda registrado como "con cambios".
4. **Given** una venta con cadetería propia, **When** el comprador da un horario, **Then** se sugiere el
   texto de cadetería; con Mercado Envíos, el otro; si no se pudo saber el envío, no hay texto y lo ve una
   persona.
5. **Given** un comprador que pregunta cuándo llega, **When** Mercado Libre informa el estado del envío,
   **Then** el texto trae ese estado en palabras ("en camino", "listo para despachar"); si figura
   entregado o no se pudo consultar, no hay texto y lo ve una persona.
6. **Given** un comprador que manda una foto y tres mensajes en dos minutos, **When** termina de escribir,
   **Then** hay una sola sugerencia para todo eso.
7. **Given** un mensaje con una amenaza o un reclamo, **When** el bot lo procesa, **Then** muestra "lo
   tiene que ver una persona" con el motivo y ningún texto.
8. **Given** una pregunta de antes de comprar, **When** llega, **Then** no se genera ninguna sugerencia.
9. **Given** el bot apagado, **When** llega un mensaje, **Then** la bandeja funciona igual que hoy, sin
   nada del bot a la vista.

---

### User Story 2 - Que lo prometido no se pierda (Priority: P1)

El texto de factura dice "ya solicitamos tu factura". Para que sea cierto, el pedido queda anotado como
gestión pendiente, con lo que escribió el comprador, donde lo ve quien tiene que hacerla.

**Why this priority**: sin esto el bot promete cosas que nadie hace. Factura, entrega y dañado son más
del 60 % de las conversaciones.

**Independent Test**: recibir un pedido de factura, ver la gestión "Factura pedida" en la bandeja y en la
venta, marcarla resuelta y comprobar que desaparece de las pendientes y queda quién y cuándo.

**Acceptance Scenarios**:

1. **Given** un caso de factura, dañado, entrega o embalaje detectado con confianza suficiente, **When**
   el bot decide, **Then** queda una gestión abierta con el texto del comprador.
2. **Given** una conversación con gestión abierta, **When** se contesta, **Then** la conversación pasa a
   Respondida pero la gestión **sigue abierta** hasta que alguien la marque resuelta.
3. **Given** gestiones abiertas, **When** se filtra la bandeja por "Con gestión pendiente", **Then** se ven
   sólo esas conversaciones, estén o no respondidas.
4. **Given** una venta con gestión abierta, **When** se mira el listado de ventas o su detalle, **Then** se
   ve el aviso con el tipo de gestión; en el detalle, también lo que escribió el comprador.
5. **Given** una conversación con "Factura pedida" abierta, **When** el comprador vuelve a pedirla, **Then**
   no se duplica: se agrega lo nuevo a la misma gestión.
6. **Given** un mensaje cuya venta todavía no está en el CRM, **When** la venta se crea después, **Then** el
   aviso aparece en la venta sin que nadie lo cargue.

---

### User Story 3 - Corregir al bot (Priority: P2)

La sugerencia está mal. La persona aprieta "No corresponde" y contesta a mano.

**Why this priority**: es la señal más clara para saber si un caso puede pasar a automático.

**Independent Test**: descartar una sugerencia y comprobar que desaparece, que su gestión se cancela y que
el informe la cuenta como error.

**Acceptance Scenarios**:

1. **Given** una sugerencia a la vista, **When** la persona aprieta "No corresponde", **Then** desaparece,
   queda registrado quién y cuándo, y la gestión que había creado queda descartada.
2. **Given** una conversación sin sugerencia a la vista o con error, **When** la persona aprieta "Pedir
   sugerencia", **Then** el bot la evalúa aunque una persona haya contestado hace poco o ya se haya
   atendido ese caso; las reglas de riesgo siguen valiendo.

---

### User Story 4 - Medir si está listo (Priority: P2)

Después de unas semanas, el desarrollador corre un comando y ve, por caso, cuántas sugerencias hubo,
cuántas salieron sin cambios, con cambios, sin usar o descartadas, y qué casos cumplen el criterio.

**Why this priority**: es la información para decidir el paso 5; no hace falta el primer día, pero los
datos se tienen que guardar desde el primer día.

**Independent Test**: con sugerencias de prueba de todos los resultados, el informe da los totales
esperados y marca correctamente qué caso cumple.

**Acceptance Scenarios**:

1. **Given** sugerencias ya contestadas, **When** se corre el informe de un período, **Then** muestra la
   tabla por caso, el costo de IA y los casos que cumplen el criterio.
2. **Given** el informe sin pedir detalle, **When** se lee la salida, **Then** no contiene textos ni datos
   de compradores.

---

### User Story 5 - Encender y apagar (Priority: P3)

En Configuración → Bot de Mercado Libre el administrador enciende o apaga el bot y ve qué contesta en cada
caso.

**Why this priority**: el interruptor ya existe; hay que corregir lo que dice la pantalla, que describe la
versión vieja.

**Independent Test**: apagar el bot y comprobar que la bandeja no muestra nada del bot; sin clave de IA
cargada, no deja encenderlo y explica por qué.

**Acceptance Scenarios**:

1. **Given** la pantalla de configuración, **When** el administrador entra, **Then** ve el interruptor, la
   aclaración de que el bot **no envía nada solo** y la lista de casos con su texto, de sólo lectura.
2. **Given** que falta la clave de la IA, **When** se intenta encender, **Then** se rechaza con un mensaje
   claro.

### Edge Cases

- **Llega otro mensaje mientras el bot espera o piensa**: decide una sola vez, sobre la tanda completa; una
  decisión anterior sobre parte de la misma tanda queda reemplazada.
- **Pidió factura a las 10 y a las 10:30 escribió "gracias" o mandó una foto**: la sugerencia de factura
  sigue a la vista, porque nadie contestó todavía.
- **Dos pedidos distintos en tandas distintas sin contestar**: se muestran las dos sugerencias, la más nueva
  primero; se responde con una y quedan las dos gestiones.
- **Alguien contestó desde la app de Mercado Libre antes del minuto**: no se genera sugerencia; si ya
  estaba generada, deja de mostrarse y cuenta como "sin usar".
- **La IA falla, tarda o responde cualquier cosa**: se muestra "no se pudo generar" con "Reintentar"; la
  bandeja sigue funcionando.
- **Se supera el tope de gasto del día**: no se consulta más a la IA hasta el día siguiente y se avisa en la
  conversación.
- **Una compra con varios envíos de distinto tipo**: el envío se considera desconocido → persona.
- **Compra con productos distintos y uno solo es botiquín**: en instalación se sugiere sólo si **todos** los
  productos son botiquín; si no, persona.
- **Mensajes importados del historial**: no generan sugerencias ni gestiones.
- **Bot encendido con conversaciones viejas pendientes**: no las procesa solas; se puede pedir a mano.
- **El comprador escribe algo pensado para confundir a la IA**: la IA sólo elige un caso de la lista; el
  texto siempre es uno aprobado y lo revisa una persona.

## Requirements *(mandatory)*

### Functional Requirements

**Sugerencias**

- **FR-001**: Con el bot encendido, el sistema MUST evaluar cada tanda nueva de mensajes del comprador en la
  mensajería post-venta, con el mismo motor, catálogo, reglas y umbrales de la spec 125.
- **FR-002**: El sistema MUST NOT enviar ningún mensaje al comprador sin que una persona con permiso de
  responder apriete enviar.
- **FR-003**: El sistema MUST esperar 1 minuto sin mensajes nuevos antes de decidir, y decidir una sola vez
  por tanda. Si en ese lapso el negocio ya contestó, no decide nada.
- **FR-004**: El sistema MUST armar el contexto real de la decisión: mensajes anteriores, si hubo foto, si
  una persona contestó en las últimas 24 h, qué casos ya se contestaron con una sugerencia, si la conversación
  ya se derivó por riesgo, tipo de envío y si todos los productos son botiquín.
- **FR-005**: Una respuesta enviada desde una sugerencia sin cambios MUST NOT contar como "una persona
  contestó"; cualquier otra respuesta del negocio sí.
- **FR-006**: En "¿cuándo llega?" el texto MUST traer el estado del envío informado por Mercado Libre en
  ese momento. Si figura entregado, no entregado, cancelado o devuelto, si hay envíos en estados distintos
  o si no se pudo consultar, MUST derivar a una persona sin texto.
- **FR-007**: La conversación MUST mostrar, sin recargar, cada sugerencia vigente: caso, texto o aviso "lo
  tiene que ver una persona", y motivo. Es vigente mientras el negocio no conteste y no se descarte ni se
  reemplace. Lo que el bot decide no atender (cierre, sólo foto, persona reciente) no se muestra.
- **FR-008**: Al abrir una conversación, la pantalla MUST mostrar las sugerencias que ya existían.
- **FR-009**: "Usar sugerencia" MUST copiar el texto al cuadro de respuesta, editable, sin enviarlo. En post-venta
  el cuadro MUST limitarse a los 350 caracteres que acepta Mercado Libre (hoy deja escribir 2000).
- **FR-010**: Al enviar, el sistema MUST registrar qué sugerencia se usó, quién la envió y si la cambió.
- **FR-011**: La persona MUST poder pedir una sugerencia a mano en una conversación post-venta pendiente;
  en ese caso no se aplican "persona reciente", "caso ya atendido" ni "ya derivada", pero sí las demás
  reglas.
- **FR-012**: Las preguntas pre-venta MUST NOT tener sugerencias.
- **FR-013**: Los textos del catálogo, ya armados, MUST NOT superar los 350 caracteres que acepta Mercado
  Libre en la mensajería post-venta.
- **FR-014**: El sistema MUST dejar de usar la generación de texto libre de la spec 033 y quitar de la
  pantalla de configuración las instrucciones de tono.

**Gestiones**

- **FR-015**: Cuando el bot detecta un caso con gestión asociada (factura, dañado, entrega, embalaje) con
  confianza suficiente, MUST dejar una gestión abierta con el texto del comprador y la fecha, aunque no haya
  texto para sugerir por falta de datos del envío.
- **FR-016**: MUST haber como máximo una gestión abierta por conversación y tipo; un pedido repetido agrega
  lo nuevo a la existente. Si la anterior ya estaba cerrada, se abre una nueva, aunque el bot no vuelva a
  sugerir el texto.
- **FR-017**: Las gestiones abiertas MUST verse en la fila de la bandeja, en la conversación, en el listado
  de ventas (aviso junto al número) y en el detalle de la venta.
- **FR-018**: La bandeja MUST poder filtrarse por "Con gestión pendiente", sin importar si la conversación
  está respondida.
- **FR-019**: Una persona con permiso de responder MUST poder marcar una gestión como resuelta o reabrirla,
  sin recargar la página; queda registrado quién y cuándo. Responder al comprador no la cierra.
- **FR-020**: Las gestiones MUST NOT modificar la venta ni su facturación, stock, cobros o remitos.

**Corrección, medición y control**

- **FR-021**: "No corresponde" MUST descartar la sugerencia y la gestión que esa sugerencia creó, con
  usuario y fecha. Si la gestión ya existía de antes, no se toca.
- **FR-022**: El sistema MUST guardar de cada decisión: caso, modo, confianza, motivo, modelo, costo, si fue
  pedida a mano y si hubo error, incluidas las que no se muestran.
- **FR-023**: MUST existir un comando de informe por período con, por caso: total, sin cambios, con cambios,
  sin usar, descartadas y pendientes; casos derivados a una persona; errores; costo; y qué casos cumplen el
  criterio (≥ 15 enviadas desde la sugerencia, ≥ 95 % de ellas sin cambios, 0 descartadas). Las no usadas
  se informan aparte, y las pedidas a mano no cuentan para el criterio.
- **FR-024**: El informe MUST NOT mostrar textos ni datos de compradores salvo que se pida el detalle.
- **FR-025**: El sistema MUST dejar de consultar a la IA cuando el gasto del día supere un tope configurable
  (USD 0,50 por defecto).
- **FR-026**: El bot MUST poder encenderse y apagarse desde la configuración (sólo administradores). Apagado,
  la bandeja no muestra sugerencias ni consulta a la IA; las gestiones ya abiertas siguen visibles.
- **FR-027**: El sistema MUST impedir encender el bot si falta la clave de la IA, explicando el motivo.
- **FR-028**: La configuración MUST mostrar, de sólo lectura, los casos con su modo y sus textos.
- **FR-029**: Una falla del bot o de la IA MUST NOT afectar la recepción de mensajes ni la respuesta manual.
- **FR-030**: Los registros técnicos (logs) MUST NOT contener textos de compradores ni la clave de la IA.

### Key Entities

- **Sugerencia**: decisión del bot sobre una tanda; pertenece al último mensaje de esa tanda. Caso, modo,
  texto, motivo, confianza, costo, estado, quién la descartó.
- **Gestión**: pendiente del negocio nacido de una conversación. Tipo, texto del comprador, estado (abierta,
  resuelta, descartada), quién y cuándo la cerró. Se relaciona con la venta a través de la compra de ML.
- **Respuesta enviada** (ya existe): guarda qué sugerencia se usó y si se cambió.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: 0 mensajes enviados a compradores sin que una persona apriete enviar.
- **SC-002**: El 95 % de las sugerencias aparece en la conversación antes de los 2 minutos del último mensaje
  del comprador.
- **SC-003**: Contestar un caso conocido lleva como máximo 2 clics después de abrir la conversación.
- **SC-004**: El 100 % de los pedidos de factura, cambio, entrega o embalaje detectados con confianza
  suficiente queda como gestión visible hasta que alguien la cierra.
- **SC-005**: Dentro de las 4 semanas de encendido, el informe permite decidir con datos reales si factura,
  entrega y dañado pasan al paso 5.
- **SC-006**: El costo de la IA no supera USD 0,50 por día.

## Out of Scope

- Que el bot conteste solo (paso 5), e identificar y apagar el contestador que ya tiene la cuenta.
- Sugerencias para preguntas pre-venta.
- Editar casos o textos desde la pantalla: se cambian por código, con su paso por el laboratorio.
- Emitir la factura, crear notas de crédito, avisar a la cadetería o enviar mails en forma automática.
- Crear gestiones a mano o para casos que van a una persona (esa conversación ya queda Pendiente).
- Encender el bot en producción: es un paso aparte, con OK explícito del usuario.

## Assumptions

- El volumen es bajo (unas 4 o 5 conversaciones post-venta por día): factura junta 15 envíos en pocas
  semanas; instalación y embalaje pueden tardar meses.
- El texto para Mercado Envíos y el de tornillos N° 8 siguen siendo **provisorios** (preguntas 2 y 4 a
  Pompei). Se usan porque los revisa una persona; no pueden pasar al paso 5 sin confirmación.
- La medición sólo ve lo que se contesta desde la bandeja del CRM: si Pompei sigue contestando desde la
  app de Mercado Libre, los casos no juntan los 15 envíos.
- El estudio de los pasos anteriores cubre sólo post-venta; las preguntas pre-venta quedan como hoy.
- La regla "persona contestó en las últimas 24 h" puede dejar sin gestión un pedido hecho ese mismo día. Se
  acepta: esa conversación ya la está atendiendo alguien y queda Pendiente en la bandeja.
- Antes de encender en producción hay que cargar la clave de OpenRouter en el servidor; se recomienda una
  clave propia de Pompei con límite de gasto.

## Dependencies

- Spec 124 (bandeja) y spec 125 (motor y catálogo). Reemplaza las sugerencias de la spec 033.
- Cola de trabajos del servidor, ya en funcionamiento en producción.
