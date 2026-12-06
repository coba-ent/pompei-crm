# Feature Specification: Envío masivo de Ventas a ARCA

**Feature Branch**: `109-envio-masivo-arca-ventas`

**Created**: 2026-09-20

**Status**: Implementada — ampliada el 2026-12-06 (selección persistente, confirmación detallada, exclusión de importadas). Envío real contra ARCA pendiente de validar en uso.

**Input**: User description: "hoy en día la tabla de productos tiene una manera de chequear elementos de la tabla, quiero que pase lo mismo con las ventas, o sea, con la tabla de ventas. Quiero que te permita, con esa selección de ventas, enviarlas masivamente a arca. Para eso quiero que se abra un modal y te vaya mostrando el estado del envío de cada una con todos sus errores o su éxito."

## Contexto y encuadre

Hoy el listado de Ventas sólo permite enviar a ARCA **de a una**, desde el menú de acciones de la
fila (spec 040). Cuando quedan muchas Ventas sin facturar —un día de mostrador, una tanda importada,
una corrida que quedó pendiente porque ARCA estaba caído— facturarlas implica repetir el mismo ciclo
de cuatro clics por cada Venta, sin forma de ver el conjunto.

El listado de Productos ya resolvió el problema general de "operar sobre varias filas a la vez"
(spec 004): checkbox por fila, checkbox de cabecera, barra flotante con la cantidad seleccionada,
link para extender la selección a **todas** las filas que matchean el filtro actual, y acciones
masivas en modal. Esta feature lleva ese mismo patrón a Ventas y le cuelga una única acción masiva:
**Enviar a ARCA**.

**Por qué esta feature merece más cuidado que una acción masiva común**: emitir un comprobante ante
ARCA es **irreversible** y tiene consecuencias legales e impositivas reales. Un comprobante emitido
por error no se borra: se corrige con una Nota de Crédito, que es otro trámite fiscal. La
constitución del proyecto (Principio III) trata la corrección fiscal como innegociable, y el
historial del proyecto tiene un incidente concreto —04/08/2026, una Venta de prueba que disparó sola
una solicitud de CAE contra ARCA **producción**— que es exactamente el riesgo que esta feature
multiplica por N. Todo el diseño de abajo está orientado a que el usuario sepa, antes de confirmar,
**cuántas y cuáles** Ventas van a irse al fisco.

## Clarifications

### Session 2026-09-20

- Q: ¿Cómo se procesan las Ventas dentro de cada tanda: secuencial o en paralelo, y de qué tamaño? → A: Secuencial, tandas de ~10 Ventas (una solicitud a ARCA por vez; el front pide la tanda siguiente al terminar la anterior).
- Q: Cuando el lote se detiene por caída de ARCA, ¿qué puede hacer el usuario con las Ventas que quedaron sin enviar? → A: El modal ofrece "Reintentar las no enviadas", que rearranca el proceso únicamente con las pendientes y las fallidas recuperables (sin rearmar la selección a mano).
- Q: Si el filtro cambia después de extender la selección a "todas las del filtro", ¿qué conjunto se envía? → A: Ninguno: cambiar el filtro limpia la selección completa, extendida incluida (FR-005 sin excepciones). Hay que volver a seleccionar sobre el filtro nuevo. **[REEMPLAZADA el 2026-12-06 — ver sesión siguiente]**
- Q: ¿El lote de envío se persiste como entidad auditable (quién, cuándo, sobre cuántas Ventas)? → A: No. El lote vive sólo durante la sesión del usuario; la evidencia fiscal son los comprobantes fiscales y los logs de auditoría que ya existen. Sin cambios al modelo de datos.

### Session 2026-12-06 (ampliación antes de mergear a main)

- Q: ¿La selección se pierde al pasar de página? → A: **No.** Pedido explícito del usuario: se marcan ventas en varias páginas y ninguna se puede perder, porque si no "no se les van a enviar todas las facturas". La selección es una lista explícita de ids que sobrevive a paginado, orden, búsqueda y filtros; se pierde sólo al recargar la página o con "Quitar selección". Reemplaza FR-005 y FR-007 originales.
- Q: ¿Cómo queda entonces "Seleccionar las N ventas del filtro"? → A: Resuelve el filtro **en el momento** a una lista de ids (con la misma DataTable del listado, incluido el buscador global) y los **suma** a la selección. Ya no existe un modo "todas las del filtro" que se resuelva de nuevo al enviar: así nunca se envía un conjunto distinto del que se confirmó.
- Q: ¿Qué tiene que mostrar la confirmación? → A: **Todas** las ventas que se van a enviar, una por una (id, N° de venta, emisión, cliente, total, letra), el importe total, y todas las omitidas con su motivo. El progreso muestra todas las del lote desde el arranque y actualiza cada fila en el lugar.
- Q: (Hallazgo del relevamiento, no pregunta) ~15.700 ventas importadas de Contagram no tienen su comprobante fiscal en el CRM y `puedeEnviarseAArca()` las ve "sin facturar". → Decisión: el envío **masivo** las excluye siempre (`legacy_id` o `sin_comprobante_fiscal`), con motivo visible. El envío individual no cambia.
- Q: (Hallazgo técnico) ARCA rechaza un comprobante con fecha anterior al último autorizado (10016). → Decisión: el lote se ordena por fecha de emisión y después por id.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Seleccionar varias Ventas del listado (Priority: P1)

Como usuaria del CRM, quiero marcar varias Ventas en la tabla del listado —igual que ya hago en
Productos— para después operar sobre todas juntas, viendo en todo momento cuántas llevo
seleccionadas.

**Why this priority**: es el cimiento de la feature. Sin selección múltiple no hay acción masiva
posible. Además tiene valor por sí sola: deja el listado de Ventas a la par del de Productos y abre
la puerta a futuras acciones masivas (imprimir, etiquetar, exportar) sin rehacer nada.

**Independent Test**: se puede probar entera sin tocar ARCA — marcar filas en varias páginas, usar
el checkbox de cabecera, sumar todas las del filtro, cerrar la selección, y verificar que paginar o
filtrar **la conserva**. Entrega valor porque deja visible y consistente el patrón de selección.

**Acceptance Scenarios**:

1. **Given** el listado de Ventas con resultados, **When** marco el checkbox de una fila, **Then**
   aparece una barra flotante que indica "1 venta seleccionada" y ofrece la acción masiva.
2. **Given** el listado con 10 filas visibles, **When** marco el checkbox de la cabecera, **Then**
   quedan marcadas las 10 filas de la página y la barra indica 10 seleccionadas.
3. **Given** todas las filas de la página marcadas y un filtro que devuelve 237 Ventas en total,
   **When** la barra ofrece "Seleccionar las 237 ventas" y hago clic, **Then** la barra pasa a
   indicar 237 seleccionadas y el link deja de ofrecerse.
4. **Given** dos ventas marcadas en la página 1, **When** paso a la página 2 y marco una más,
   **Then** la barra indica 3 seleccionadas (1 en esta página y 2 en otras), y al volver a la página 1
   sus dos ventas siguen marcadas. Lo mismo al reordenar, buscar o filtrar *(ampliación 2026-12-06)*.
5. **Given** una selección activa, **When** hago clic en el botón de cerrar de la barra, **Then** se
   destildan todas las filas y la barra desaparece.
6. **Given** las 237 ventas del filtro sumadas a la selección, **When** destildo una fila cualquiera,
   **Then** la selección pasa a 236 y esa venta no se envía.

---

### User Story 2 - Enviar la selección a ARCA viendo el resultado de cada Venta (Priority: P1)

Como usuaria, quiero enviar a ARCA todas las Ventas que seleccioné en una sola operación, y ver en
un modal cómo le fue a cada una: cuál obtuvo CAE y cuál falló, con el error concreto que devolvió
ARCA.

**Why this priority**: es el pedido central. La selección sin esta acción no resuelve el problema
que originó la feature.

**Independent Test**: seleccionar un puñado de Ventas facturables y ejecutar el envío, verificando
que el modal liste una fila por Venta con su desenlace y que las que obtuvieron CAE queden
efectivamente facturadas en el listado.

**Acceptance Scenarios**:

1. **Given** 5 Ventas facturables seleccionadas, **When** elijo "Enviar a ARCA", **Then** se abre un
   modal que me dice cuántas se van a enviar y me pide confirmación explícita antes de contactar a
   ARCA, advirtiendo que la emisión es irreversible.
2. **Given** el modal de confirmación abierto, **When** confirmo, **Then** el proceso arranca y el
   modal muestra el avance (cuántas van procesadas sobre el total) y una fila por Venta que pasa de
   pendiente a su desenlace final.
3. **Given** un envío en curso, **When** una Venta obtiene CAE, **Then** su fila aparece como exitosa
   e incluye el número de comprobante y el CAE obtenido.
4. **Given** un envío en curso, **When** ARCA rechaza una Venta, **Then** su fila aparece como
   fallida y muestra **el texto del rechazo tal como lo devolvió ARCA**, sin reformular ni resumir.
5. **Given** un envío que terminó, **When** miro el modal, **Then** veo un resumen final con cuántas
   se emitieron correctamente y cuántas fallaron, y el modal permanece abierto hasta que yo lo cierre.
6. **Given** un envío que terminó, **When** cierro el modal, **Then** el listado y los indicadores de
   la cabecera se actualizan para reflejar las Ventas que quedaron facturadas.
7. **Given** un envío en curso, **When** intento disparar la acción otra vez, **Then** el sistema no
   inicia un segundo envío del mismo lote.
8. **Given** un lote que se detuvo porque ARCA dejó de responder con 150 Ventas sin procesar,
   **When** miro el modal, **Then** se me ofrece reintentar sólo esas 150, sin tener que volver al
   listado a rearmar la selección.
9. **Given** un lote terminado con 8 emitidas y 3 fallidas, **When** uso el reintento, **Then** el
   proceso vuelve a correr únicamente sobre las 3 fallidas y las 8 ya emitidas quedan excluidas.

---

### User Story 3 - Saber de antemano qué Ventas no se van a enviar (Priority: P2)

Como usuaria, quiero que el sistema me avise antes de confirmar qué Ventas de mi selección **no**
corresponde enviar y por qué, para no arrancar un envío creyendo que va a cubrir cosas que no cubre.

**Why this priority**: sin esto la feature funciona, pero genera desconfianza: la usuaria selecciona
50 Ventas, se emiten 32 y no entiende qué pasó con las otras 18. Es la diferencia entre una
herramienta en la que se confía para operar con dinero y una que obliga a verificar a mano.

**Independent Test**: seleccionar una mezcla deliberada de Ventas facturables y no facturables (ya
con CAE, de tipo no fiscal) y verificar que la confirmación separe ambos grupos con el motivo de
cada exclusión.

**Acceptance Scenarios**:

1. **Given** una selección de 12 Ventas donde 4 ya tienen CAE aprobado, **When** abro la acción
   masiva, **Then** la confirmación indica que se enviarán 8 y que 4 se omiten, detallando para cada
   omitida cuál es y por qué.
2. **Given** una selección donde ninguna Venta es enviable, **When** abro la acción masiva, **Then**
   el sistema me lo informa y no ofrece confirmar el envío.
3. **Given** la facturación electrónica desactivada o sin certificado fiscal configurado, **When**
   abro la acción masiva, **Then** el sistema me avisa que no se puede enviar nada y no contacta a
   ARCA.
4. **Given** una Venta cuyo intento anterior fue rechazado por ARCA, **When** la incluyo en la
   selección, **Then** cuenta como enviable (un rechazo previo no bloquea el reintento).

---

### Edge Cases

- **Una Venta deja de ser enviable entre la selección y el envío** (otra persona la facturó desde
  otra pantalla mientras el lote estaba en curso): la Venta no se envía y su fila reporta el motivo.
  Bajo ninguna circunstancia se emite un segundo comprobante sobre una Venta que ya tiene CAE
  aprobado — es el riesgo de doble emisión ante el fisco documentado en el incidente del 14/08/2026.
- **ARCA deja de responder a mitad del lote**: las Ventas ya procesadas conservan su resultado, las
  restantes se reportan como no enviadas por caída del servicio, y el proceso se detiene en lugar de
  seguir golpeando un servicio caído. Lo ya emitido no se pierde ni se revierte. El modal ofrece
  reintentar sólo las que quedaron pendientes, cuando el usuario decida (FR-023a/FR-023c).
- **La selección abarca todo el filtro y son muchísimas Ventas**: el sistema debe advertir el volumen
  antes de confirmar y procesar el lote sin caerse ni quedar colgado sin señal de avance.
- **La usuaria cierra el modal o el navegador con el envío en curso**: lo ya emitido ante ARCA está
  emitido y queda registrado; el sistema no pierde ni duplica comprobantes por esto.
- **Ventas seleccionadas que ya no están a la vista** (quedaron en otra página o fuera del filtro
  actual): siguen seleccionadas, la barra lo indica ("N en otras páginas o filtros") y aparecen en la
  confirmación, que lista todas una por una. El usuario confirma sobre la lista completa, no sobre lo
  que ve en la tabla *(ampliación 2026-12-06)*.
- **Ventas importadas de Contagram**: se omiten siempre del envío masivo con motivo visible (FR-029).
- **Una venta seleccionada se eliminó antes de confirmar**: se informa como omitida ("La Venta ya no
  existe").
- **Una Venta sin condición de IVA o con datos fiscales incompletos**: falla individualmente con su
  motivo y no interrumpe el resto del lote.
- **Selección vacía**: la acción masiva no está disponible.

## Requirements *(mandatory)*

### Functional Requirements

#### Selección múltiple en el listado de Ventas

- **FR-001**: El listado de Ventas MUST ofrecer un control de selección por fila que permita marcar y
  desmarcar cada Venta individualmente.
- **FR-002**: El listado MUST ofrecer un control de selección en la cabecera que marque o desmarque
  todas las filas visibles en la página actual.
- **FR-003**: Cuando hay al menos una Venta seleccionada, el sistema MUST mostrar un indicador
  persistente con la cantidad seleccionada y el acceso a las acciones masivas disponibles.
- **FR-004**: Cuando todas las filas visibles están marcadas y el resultado filtrado excede la
  página, el sistema MUST ofrecer extender la selección a **todas** las Ventas que matchean el filtro
  actual, indicando explícitamente la cantidad total.
- **FR-005** *(reemplazado 2026-12-06)*: La selección MUST conservarse al paginar, ordenar, buscar y
  filtrar: es una lista explícita de ids que sólo se vacía con "Quitar selección" o al recargar la
  página. Al dibujar cada página, sus ventas seleccionadas MUST aparecer marcadas, y el indicador MUST
  mostrar cuántas están en la página visible y cuántas en otras páginas o filtros.
- **FR-006**: El usuario MUST poder cancelar la selección completa con una única acción.
- **FR-007** *(reemplazado 2026-12-06)*: "Seleccionar las N ventas del filtro" MUST resolver en ese
  momento el filtro y la búsqueda actuales a una lista de ids —con el mismo pipeline de la tabla, para
  que N coincida exactamente— y sumarlos a la selección. Desmarcar una fila después la saca de la
  selección como a cualquier otra.
- **FR-008**: La selección MUST comportarse de forma equivalente a la del listado de Productos, para
  que el usuario no tenga que aprender dos mecánicas distintas.

#### Acción masiva "Enviar a ARCA"

- **FR-009**: Con al menos una Venta seleccionada, el sistema MUST ofrecer la acción masiva "Enviar a
  ARCA".
- **FR-010**: La acción MUST estar sujeta al mismo permiso que gobierna el envío individual a ARCA;
  un usuario sin ese permiso no puede verla ni ejecutarla.
- **FR-011**: Antes de contactar a ARCA, el sistema MUST clasificar las Ventas seleccionadas en
  **enviables** y **omitidas**, aplicando exactamente los mismos criterios de elegibilidad que el
  envío individual (tipo de comprobante fiscal, ausencia de CAE aprobado, facturación electrónica
  activa).
- **FR-012**: El sistema MUST presentar esa clasificación al usuario antes de ejecutar: cuántas se
  enviarán, cuántas se omiten y el motivo de cada omisión, identificando cada Venta omitida.
  *(Ampliación 2026-12-06)* La confirmación MUST listar además **cada una** de las Ventas que se van a
  enviar (id, N° de venta, emisión, cliente, total y letra), en el orden en que se van a enviar, con
  el importe total del lote.
- **FR-013**: El sistema MUST requerir una confirmación explícita del usuario antes de contactar a
  ARCA, advirtiendo que la emisión de comprobantes es irreversible.
- **FR-014**: Si ninguna Venta de la selección es enviable, el sistema MUST informarlo y NO MUST
  ofrecer la confirmación de envío.
- **FR-015**: Si no hay certificado fiscal configurado o la facturación electrónica está desactivada,
  el sistema MUST informarlo y NO MUST contactar a ARCA.
- **FR-016**: El sistema MUST procesar **únicamente** las Ventas clasificadas como enviables.

#### Modal de progreso y resultado

- **FR-017**: Durante el envío, el sistema MUST mostrar en un modal el avance del proceso: cuántas
  Ventas se procesaron sobre el total a procesar.
- **FR-018**: El modal MUST mostrar una fila por cada Venta procesada, identificándola de forma
  inequívoca para el usuario (al menos número/identificador y cliente).
- **FR-019**: Para cada Venta emitida con éxito, el modal MUST mostrar el resultado positivo junto
  con el número de comprobante y el CAE obtenido.
- **FR-020**: Para cada Venta fallida, el modal MUST mostrar **el mensaje de error tal como lo
  devolvió ARCA**, sin reformularlo, truncarlo ni reemplazarlo por un texto genérico.
- **FR-021**: El fallo de una Venta NO MUST interrumpir el procesamiento de las restantes, salvo el
  caso de indisponibilidad de ARCA (FR-023).
- **FR-022**: Al finalizar, el modal MUST mostrar un resumen con la cantidad de emisiones exitosas y
  fallidas, y MUST permanecer abierto hasta que el usuario lo cierre explícitamente.
- **FR-023**: Ante indisponibilidad de ARCA, el sistema MUST detener el procesamiento del lote,
  conservar y mostrar los resultados ya obtenidos, e informar que el resto no se envió por esa causa.
- **FR-024**: El sistema MUST impedir que un mismo lote se dispare más de una vez en paralelo.
- **FR-024a**: Las Ventas de un lote MUST enviarse a ARCA **de a una por vez** (nunca en paralelo),
  para no exponer la numeración correlativa de comprobantes a condiciones de carrera ni saturar el
  servicio fiscal con solicitudes simultáneas.
- **FR-024b**: El lote MUST procesarse en tandas sucesivas de tamaño acotado (orientativo: 10
  Ventas), de modo que el usuario reciba señal de avance al completarse cada tanda y el proceso
  satisfaga SC-006 sin exceder los límites de duración de una única operación.
- **FR-023a**: Cuando un lote termina con Ventas sin enviar (por indisponibilidad de ARCA) o con
  Ventas fallidas, el modal MUST ofrecer reintentar **únicamente** esas Ventas, sin obligar al usuario
  a rearmar la selección en el listado.
- **FR-023b**: El reintento MUST excluir las Ventas que ya obtuvieron CAE en el intento anterior, y
  MUST reevaluar la elegibilidad de cada Venta igual que un envío nuevo (FR-027). En ningún caso un
  reintento puede emitir un segundo comprobante sobre una Venta ya aprobada.
- **FR-023c**: El reintento MUST requerir una acción explícita del usuario. El sistema NO MUST
  reintentar automáticamente contra ARCA.
- **FR-025**: Al cerrar el modal tras un envío que emitió al menos un comprobante, el listado y sus
  indicadores de cabecera MUST actualizarse para reflejar el nuevo estado, sin recargar la página.
- **FR-026**: El resultado de cada intento contra ARCA —exitoso o rechazado— MUST quedar registrado
  con la misma trazabilidad que el envío individual, conservando los rechazos como evidencia.
- **FR-027**: Cada Venta MUST ser reevaluada como enviable en el momento inmediatamente previo a su
  envío, de modo que una Venta que obtuvo CAE después de armada la selección no se envíe.
- **FR-028**: El envío masivo MUST producir, para cada Venta, exactamente el mismo resultado fiscal
  que habría producido el envío individual de esa misma Venta.

#### Ampliación 2026-12-06

- **FR-029**: El envío masivo MUST excluir las Ventas importadas de Contagram (`legacy_id` cargado) y
  las marcadas `sin_comprobante_fiscal`, informándolas como omitidas con su motivo, tanto en la
  confirmación como en la reevaluación de cada tanda (FR-027). El envío individual no cambia.
- **FR-030**: Las Ventas enviables MUST enviarse ordenadas por fecha de emisión y después por id, para
  que el orden del lote no provoque rechazos de ARCA por fecha anterior al último comprobante
  autorizado.
- **FR-031**: El modal de progreso MUST mostrar todas las Ventas del lote desde el arranque ("En
  cola"), marcar las de la tanda en curso ("Enviando…") y actualizar cada fila en el lugar con su
  desenlace; MUST mostrar contadores en vivo (emitidas / rechazadas / sin enviar / en cola) y, al
  terminar, permitir filtrar los resultados por desenlace.
- **FR-032**: Si ARCA deja de responder, las Ventas que seguían en cola MUST marcarse como "No
  enviada" (no quedar en "En cola").
- **FR-033**: Mientras el lote está en curso, el sistema MUST advertir antes de abandonar la página.
- **FR-034**: Al cerrar el modal, las Ventas que obtuvieron CAE MUST salir de la selección.
- **FR-035**: Un envío masivo MUST aceptar como máximo 1.000 Ventas; una selección mayor se rechaza
  con un mensaje que sugiere achicarla con los filtros.
- **FR-036**: Un id seleccionado que ya no existe MUST informarse como omitido ("La Venta ya no
  existe"), para que el usuario vea el destino de todas las que marcó.

### Key Entities

- **Venta**: documento comercial que puede requerir un comprobante fiscal. Su elegibilidad para
  envío depende de su tipo de comprobante y de si ya cuenta con un comprobante fiscal aprobado.
- **Comprobante Fiscal**: resultado de un intento de emisión ante ARCA. Una Venta puede acumular
  **varios**: los rechazos se conservan como evidencia y un reintento exitoso agrega un registro
  aprobado sin reemplazar a los anteriores. El vigente es el aprobado si existe; si no, el último
  intento.
- **Lote de envío**: conjunto de Ventas que el usuario seleccionó y confirmó enviar en una operación,
  junto con el desenlace individual de cada una. Es el objeto que el modal refleja. **No se persiste**
  como entidad propia: existe durante la sesión del usuario y desaparece al cerrar el modal. La
  evidencia durable de lo ocurrido son los Comprobantes Fiscales resultantes (aprobados y rechazados)
  y los registros de auditoría de ARCA que el envío individual ya genera. Esta feature **no agrega
  entidades ni tablas** al modelo de datos.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Facturar 20 Ventas pendientes pasa de requerir ~80 interacciones (cuatro por Venta) a
  requerir menos de 6 en total.
- **SC-002**: El usuario puede facturar un lote de 20 Ventas en menos de 2 minutos de trabajo propio,
  sin intervenir entre una Venta y la siguiente.
- **SC-003**: El 100% de las Ventas de un lote termina con un desenlace visible y explícito: emitida
  con su CAE, fallida con su motivo, u omitida con su motivo. Ninguna queda sin reportar.
- **SC-004**: En el 100% de los casos, la cantidad de comprobantes emitidos ante ARCA coincide
  exactamente con la cantidad de Ventas que el usuario vio como "a enviar" al confirmar, menos las
  fallidas reportadas. Cero emisiones no reportadas, cero emisiones duplicadas.
- **SC-005**: Ante un lote con Ventas no elegibles, el usuario conoce cuántas y cuáles quedarán fuera
  **antes** de confirmar, sin tener que ejecutar el envío para descubrirlo.
- **SC-006**: El usuario nunca observa un período mayor a 10 segundos sin señal de avance mientras el
  lote se procesa.
- **SC-007**: Una caída de ARCA a mitad de lote no produce pérdida de comprobantes ya emitidos ni
  emisiones duplicadas al reintentar.

## Assumptions

- **Reutilización de la lógica fiscal existente**: el envío masivo se apoya en el mismo mecanismo de
  emisión que ya usa el envío individual (spec 040). Esta feature NO redefine cómo se arma el payload
  fiscal, cómo se deriva el tipo de comprobante ni cómo se calcula el IVA; sólo orquesta múltiples
  envíos. Cualquier corrección fiscal existente se hereda automáticamente.
- **Alcance limitado a Ventas**: quedan fuera Compras y Notas de Crédito/Débito, que tienen su propio
  envío manual (spec 097). Si más adelante se quiere envío masivo ahí, será otra spec.
- **Una sola acción masiva por ahora**: el patrón de selección queda armado de forma genérica, pero la
  única acción masiva que esta feature entrega es "Enviar a ARCA". Otras acciones (imprimir masivo,
  etiquetar) quedan fuera de alcance.
- **Procesamiento por tandas**: dado que el usuario optó por procesamiento del lado del servidor y que
  el alcance incluye seleccionar todo el filtro (potencialmente cientos de Ventas), el lote se
  procesa en tandas sucesivas de ~10 Ventas para poder mostrar avance real y no exceder los límites de
  tiempo de una única operación. El usuario percibe una sola acción continua. Dentro de cada tanda las
  Ventas se envían **de a una** (FR-024a): la numeración de comprobantes que asigna ARCA es
  correlativa por punto de venta, así que la concurrencia introduciría condiciones de carrera sobre un
  recurso fiscal, además del riesgo de que el propio organismo rechace solicitudes simultáneas.
- **Permisos**: se reutiliza el permiso que hoy gobierna el listado y el envío individual de Ventas;
  no se crea un permiso nuevo para la acción masiva.
- **Sin cambios al modelo de datos**: la feature no crea entidades ni tablas. Se apoya enteramente en
  los Comprobantes Fiscales y los registros de auditoría que el envío individual ya produce. Si en el
  futuro aparece la necesidad de auditar lotes como tales ("qué envió fulano el martes"), será una
  spec propia.
- **Orden de procesamiento**: las Ventas se procesan en un orden estable y predecible, de modo que el
  usuario pueda seguir el avance en el modal.
- **Sin envío automático**: esta feature no introduce ningún disparo automático de emisión. Todo
  envío nace de una selección y una confirmación explícita del usuario, en línea con la corrección
  documentada tras el incidente del 04/08/2026.
