# Feature Specification: Integración con WhatsApp (Meta) y envío del PDF de Ventas y Presupuestos

**Feature Branch**: `117-whatsapp-cloud-api`

**Created**: 2026-12-06

**Status**: Implementada (06/12/2026). Envío real contra Meta pendiente de validar con el número de prueba de Meta.

**Input**: User description: "Integración con WhatsApp Cloud API (Meta, directo sin BSP) para enviar por WhatsApp el PDF de una Venta o de un Presupuesto, uno por vez, desde el menú de fila / detalle, con un modal que precarga el teléfono del cliente (editable, normalizado) y muestra la vista previa del mensaje. Incluye una pantalla de configuración genérica Configuración → WhatsApp (credenciales cifradas, webhook, probar conexión, registrar número con PIN, plantillas sincronizadas desde Meta y asignación por tipo de documento, mensaje de prueba, historial de envíos con estado). Webhook que actualiza estados y GUARDA los mensajes entrantes sin construir bandeja (los usará el futuro módulo Seguimientos). Número nuevo dedicado, sin coexistencia. La integración debe quedar genérica y reutilizable por Seguimientos. Investigación en docs/investigacion_whatsapp_cloud_api.md."

## Contexto

Contagram tiene "Enviar WhatsApp" en el menú de fila de Ventas, pero **deshabilitado** en la cuenta
relevada (`docs/informe_contagram_ingresos.md` §3.6): no hay estructura de pantalla que calcar. Por eso
—igual que Mercado Libre (§5.2) y Tiendanube (§5.3) de la documentación principal— esta integración es
**diseño propio**, documentado como divergencia deliberada.

La integración es la **base de WhatsApp de toda la plataforma**: el próximo módulo (Seguimientos)
también va a mandar y leer mensajes de WhatsApp. Venta y Presupuesto son sólo los primeros
consumidores; la configuración, el registro de mensajes y la recepción de eventos de Meta no pueden
quedar atados a ellos.

Datos de dominio que condicionan el diseño (detalle y fuentes en `docs/investigacion_whatsapp_cloud_api.md`):

- Fuera de las 24 h posteriores al último mensaje del cliente, Meta **sólo** permite enviar
  **plantillas aprobadas**. Enviar un comprobante es casi siempre fuera de esa ventana: el PDF viaja
  como **encabezado de documento** de una plantilla de categoría *utilidad*.
- El estado real del mensaje (entregado, leído, fallido) **no** se conoce al enviar: llega después,
  como evento de Meta.
- Se usa un **número nuevo dedicado** al CRM (decisión del negocio, 06/12/2026). No hay coexistencia con
  la app WhatsApp Business del celular.

## Clarifications

### Session 2026-12-06 (preguntas previas a la cadena)

- Q: ¿Qué número se conecta? → A: Un **número nuevo dedicado** al CRM. Sin coexistencia con la app
  del celular (no disponible conectando directo, sin un partner de Meta).
- Q: ¿El CRM tiene que recibir las respuestas de los clientes? → A: **Sí, se guardan**, pero **sin
  bandeja ni pantalla** para leerlas en esta spec: quedan disponibles para el futuro módulo
  Seguimientos.
- Q: ¿Envío uno por vez o masivo? → A: **Uno por vez**, desde la Venta o el Presupuesto. Sin envío
  masivo.

### Session 2026-12-06 (clarify — resueltas con defaults razonables, sin interrumpir al usuario)

- Q: ¿Quién puede enviar por WhatsApp? → A: Quien puede **ver** el documento (`ventas.ver` /
  `presupuestos.ver`), mismo criterio que el envío a ARCA (spec 040/109). La **configuración** es sólo
  Admin, como el resto de Configuración & Ajustes (spec 043).
- Q: ¿Cómo sabe el CRM qué va en cada variable de la plantilla? → A: Al asignar una plantilla a un
  uso, el usuario elige para cada variable del cuerpo un **dato** de un catálogo cerrado (nombre del
  cliente, tipo de documento, número, fecha, total, nombre del negocio, etc.). Así sirve cualquier
  plantilla aprobada —incluidas las que se creen a mano en Meta— y Seguimientos agrega sus propios
  usos y datos sin rehacer la pantalla.
- Q: ¿Se guarda en la ficha del cliente un teléfono corregido en el modal? → A: Sólo si el usuario
  tilda "Guardar como celular del cliente" (por defecto, destildado).
- Q: ¿Qué se guarda de un mensaje entrante con foto/archivo? → A: El tipo, el texto o descripción y
  el identificador del archivo en Meta. **El archivo no se descarga** en esta spec (Meta lo conserva
  pocos días); la descarga queda para Seguimientos.
- Q: ¿Envío sincrónico o en segundo plano? → A: **Sincrónico** (el usuario espera la confirmación
  de que Meta aceptó el mensaje, unos segundos). La entrega/lectura se actualiza después, sola.
- Q: ¿Cuánto se conservan los mensajes (enviados y entrantes)? → A: **Indefinidamente**: son historia
  comercial con el cliente y la materia prima de Seguimientos. Sólo el historial de *operaciones de
  diagnóstico* tiene retención (30 días / 5.000 registros, FR-007).
- Q: ¿Qué pasa si Meta no responde al enviar? → A: Se corta a los 30 segundos, el envío queda
  registrado como "Falló" con "Meta no respondió" y **no** se reintenta solo; el usuario puede volver a
  enviarlo. (Un reintento automático podría duplicar el mensaje si Meta sí lo había aceptado.)

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Conectar el número de WhatsApp del negocio (Priority: P1)

El administrador activa la función "WhatsApp" en Funciones Avanzadas y entra a la pestaña
**WhatsApp** de Configuración & Ajustes. Carga los identificadores y credenciales que obtuvo en Meta
siguiendo la guía de la propia pantalla, copia la URL y el token de verificación que le da el CRM para
configurar el webhook en Meta, y prueba la conexión: el CRM le muestra el número, el nombre visible y
su estado de aprobación, el estado del número, su calidad y su límite diario de clientes. Si el número
todavía no está registrado para la API, lo registra desde la misma pantalla con su PIN de 6 dígitos.

**Why this priority**: sin conexión no hay nada que enviar, y es la base que va a reutilizar
Seguimientos.

**Independent Test**: con las credenciales del número de prueba que da Meta, guardar la configuración
y probar la conexión ve los datos del número; con un token inválido, se ve el motivo del rechazo.

**Acceptance Scenarios**:

1. **Given** la función WhatsApp activa y sin configurar, **When** el administrador abre la pestaña,
   **Then** ve el estado "No configurada", la guía de pasos en Meta y el formulario de credenciales.
2. **Given** credenciales válidas guardadas, **When** presiona "Probar conexión", **Then** ve el
   número, el nombre visible y su estado de revisión, el estado del número, la calidad y el límite de
   mensajería, y el estado de la integración pasa a "Conectada".
3. **Given** un token revocado o inválido, **When** prueba la conexión, **Then** el estado pasa a
   "Caída" con el motivo devuelto por Meta, en castellano y sin exponer el token.
4. **Given** credenciales guardadas, **When** vuelve a abrir la pantalla, **Then** el token y el App
   Secret aparecen enmascarados (nunca se devuelven completos), y puede reemplazarlos sin reescribir los
   demás campos.
5. **Given** un número agregado en Meta pero no registrado para la API, **When** ingresa el PIN y
   presiona "Registrar número", **Then** se ve el resultado de Meta (éxito o motivo).
6. **Given** un usuario que no es Admin, **When** intenta abrir la configuración, **Then** no tiene
   acceso.

---

### User Story 2 - Enviar el PDF de una Venta o Presupuesto por WhatsApp (Priority: P1)

Desde el menú de fila de una Venta (o de un Presupuesto) o desde su pantalla de detalle, el usuario
elige **"Enviar por WhatsApp"**. Un modal precarga el teléfono del cliente ya normalizado, le permite
elegir otro teléfono conocido del cliente o escribir uno, y le muestra la **vista previa** del mensaje
tal como lo va a recibir el cliente (nombre del archivo PDF + texto con los datos ya reemplazados).
Al confirmar, el CRM envía el PDF y el usuario ve en el momento si Meta lo aceptó o el motivo del
rechazo. Después, sin hacer nada, el envío pasa a "Entregado" o "Leído", o a "Falló" con el motivo.

**Why this priority**: es el pedido concreto del negocio.

**Independent Test**: con la integración conectada al número de prueba de Meta y una plantilla
aprobada asignada, enviar una Venta a un número autorizado: llega el PDF y el envío queda registrado.

**Acceptance Scenarios**:

1. **Given** una Venta de un cliente con celular cargado, **When** el usuario elige "Enviar por
   WhatsApp", **Then** el modal muestra el teléfono normalizado con código de país, la lista de
   teléfonos del cliente y de sus contactos para elegir, y la vista previa del mensaje.
2. **Given** el modal abierto, **When** el usuario confirma, **Then** recibe un toast de éxito con
   "Enviado — esperando confirmación de entrega", el modal se cierra y la página no se recarga.
3. **Given** un envío aceptado, **When** Meta informa la entrega y después la lectura, **Then** el
   estado del envío pasa a "Entregado" y después a "Leído", sin que nadie lo actualice.
4. **Given** un envío que Meta no puede entregar (número sin WhatsApp, por ejemplo), **When** llega el
   evento de falla, **Then** el envío queda "Falló" con el motivo en castellano y el código de Meta.
5. **Given** un cliente sin ningún teléfono cargado, **When** abre el modal, **Then** el campo queda
   vacío con el formato esperado como ayuda y no se puede confirmar hasta escribir un número válido.
6. **Given** un teléfono escrito a mano y "Guardar como celular del cliente" tildado, **When**
   confirma, **Then** el celular del cliente queda actualizado con ese número.
7. **Given** la integración no conectada o sin plantilla aprobada asignada al uso, **When** abre el
   modal, **Then** ve qué falta (y, si es Admin, el link a la configuración) y no se ofrece enviar.
8. **Given** una Venta ya enviada antes, **When** abre el modal, **Then** ve los envíos anteriores de
   ese documento con fecha, teléfono, usuario y estado, para no mandarlo dos veces sin querer.

---

### User Story 3 - Plantillas: sincronizar, crear y asignar a cada uso (Priority: P2)

El administrador ve en la pestaña WhatsApp todas las plantillas de la cuenta de Meta con su estado
(aprobada, en revisión, rechazada, pausada, deshabilitada), categoría e idioma, y las actualiza con
"Sincronizar". Puede crear desde el CRM las **plantillas sugeridas** para Venta y Presupuesto (texto
neutro, categoría utilidad, encabezado PDF) y mandarlas a revisión. Asigna a cada **uso** ("Envío de
Venta", "Envío de Presupuesto") una plantilla aprobada y elige qué dato va en cada variable.

**Why this priority**: sin plantilla asignada no se puede enviar; pero puede resolverse a mano desde
Meta si esta historia todavía no estuviera.

**Independent Test**: crear la plantilla sugerida, sincronizar hasta verla "Aprobada", asignarla al
uso "Envío de Presupuesto" con sus variables y ver la vista previa con datos de un presupuesto real.

**Acceptance Scenarios**:

1. **Given** la integración conectada, **When** el administrador presiona "Sincronizar", **Then** ve
   todas las plantillas de la cuenta con su estado, categoría, idioma, tipo de encabezado y cantidad de
   variables.
2. **Given** que no existe la plantilla sugerida para Venta, **When** presiona "Crear plantilla
   sugerida", **Then** se envía a revisión de Meta y aparece "En revisión".
3. **Given** una plantilla que Meta aprobó como *marketing* en lugar de *utilidad*, **When** se
   sincroniza, **Then** se ve la categoría real con una advertencia de que cada envío cuesta más.
4. **Given** un uso, **When** el administrador lo asigna, **Then** sólo puede elegir plantillas
   **aprobadas** con encabezado de **documento**, y debe elegir un dato para **cada** variable del cuerpo.
5. **Given** una plantilla asignada que Meta pausa o deshabilita, **When** se sincroniza o llega el
   evento de Meta, **Then** el uso muestra la advertencia y el envío de ese uso queda bloqueado con
   el motivo.

---

### User Story 4 - Registro de envíos y mensajes entrantes (Priority: P2)

El administrador consulta en la pestaña WhatsApp el **historial de envíos**: fecha, documento (con
link), cliente, teléfono, plantilla, usuario y estado, filtrable por estado y fecha. Por debajo, cada
mensaje que un cliente le manda al número del negocio queda **guardado** (texto, tipo, teléfono,
fecha, cliente si se lo reconoce por el teléfono), aunque en esta spec no haya bandeja para leerlo.

**Why this priority**: da trazabilidad de qué se mandó, y los mensajes entrantes guardados son la
materia prima de Seguimientos.

**Independent Test**: simular con el "enviar prueba" de Meta o con un evento firmado un estado y un
mensaje entrante: el estado se refleja en el historial y el mensaje queda guardado; un evento con
firma inválida se rechaza.

**Acceptance Scenarios**:

1. **Given** envíos realizados, **When** el administrador abre el historial, **Then** los ve en una
   tabla paginada, con filtros por estado y fecha.
2. **Given** un evento de Meta con firma inválida, **When** llega al CRM, **Then** se rechaza y no
   modifica nada.
3. **Given** el mismo evento recibido dos veces (Meta reintenta), **When** se procesa, **Then** no
   se duplica el mensaje ni retrocede el estado.
4. **Given** que llega "Entregado" después de "Leído" (desorden), **When** se procesa, **Then** el
   envío sigue "Leído".
5. **Given** un cliente que responde al mensaje, **When** llega el mensaje entrante, **Then** queda
   guardado asociado a su teléfono y, si coincide con el celular de un cliente, a ese cliente.

---

### User Story 5 - Mensaje de prueba y avisos de caída (Priority: P3)

El administrador puede mandar un **mensaje de prueba** (una plantilla aprobada, sin documento real) a
un número para verificar todo el circuito. Si Meta rechaza el token o el número deja de estar
operativo, la integración pasa a "Caída" y aparece una notificación en la campanita de la barra
superior para los usuarios con acceso a Monitoreo.

**Why this priority**: diagnóstico y prevención; no bloquea el envío diario.

**Independent Test**: mandar la prueba a un número autorizado y verla llegar; forzar un token
inválido y ver la notificación.

**Acceptance Scenarios**:

1. **Given** la integración conectada, **When** envía un mensaje de prueba a un número, **Then** ve
   el resultado y el envío figura en el historial como "Prueba".
2. **Given** que un envío real recibe de Meta un rechazo de autenticación, **When** ocurre, **Then**
   la integración pasa a "Caída" con el motivo y se notifica en la campanita hasta que se resuelva.

---

### Edge Cases

- **Teléfono argentino mal cargado** (con 0, con 15, con espacios, guiones o paréntesis): el CRM
  propone la versión normalizada (`+54 9` + área + número); si no puede inferirla con certeza la deja
  como está y pide revisarla. El usuario siempre ve el número final antes de enviar.
- **Teléfono extranjero**: se acepta cualquier número en formato internacional con `+`.
- **Cliente "Consumidor Final" genérico**: no tiene teléfono; el usuario lo escribe.
- **Variable de la plantilla sin dato** (ej. el cliente no tiene nombre): se usa un reemplazo neutro
  definido por el dato ("cliente"); nunca se envía una variable vacía (Meta la rechaza).
- **PDF que no se puede generar**: no se envía nada y se informa el error.
- **Doble clic en "Enviar"**: un solo envío (el botón se bloquea mientras se procesa).
- **Venta o Presupuesto eliminado** después de enviado: el historial conserva el registro con los
  datos del momento del envío.
- **Cambio de credenciales o de número** con envíos previos: el historial se conserva; los eventos que
  lleguen para mensajes viejos se siguen aplicando por su identificador.
- **Evento de Meta de un mensaje que el CRM no conoce** (enviado desde otra herramienta): se ignora
  sin error.
- **Meta no responde al enviar**: a los 30 segundos se corta, el envío queda "Falló — Meta no
  respondió" y no se reintenta solo (podría duplicar el mensaje).
- **Límite diario de Meta alcanzado** o **calidad baja**: el rechazo de Meta se muestra tal cual en
  castellano; el CRM no reintenta solo.
- **Función WhatsApp desactivada**: la opción "Enviar por WhatsApp" no aparece y los eventos de Meta
  se siguen aceptando (para no perder estados ni mensajes entrantes).

## Requirements *(mandatory)*

### Functional Requirements

**Configuración (base reutilizable)**

- **FR-001**: Funciones Avanzadas MUST incluir la función **WhatsApp**, activable; con ella activa,
  Configuración & Ajustes MUST mostrar la pestaña **WhatsApp**. Sólo el rol Admin accede.
- **FR-002**: La configuración MUST guardar: identificador del número, identificador de la cuenta de
  WhatsApp Business, identificador de la app, App Secret, token permanente y versión de la API de Meta
  (con un valor por defecto). App Secret y token MUST guardarse cifrados y **nunca** devolverse a la
  interfaz (sólo enmascarados); dejarlos en blanco al guardar conserva los actuales.
- **FR-003**: El CRM MUST generar y mostrar la **URL del webhook** y un **token de verificación**
  aleatorio (regenerable), con botón copiar, y mostrar la fecha del último evento recibido de Meta.
- **FR-004**: La pantalla MUST incluir una **guía de configuración en Meta** paso a paso (portfolio,
  app, cuenta, número, pago, verificación del negocio, usuario del sistema y token, webhook y campos a
  suscribir), basada en `docs/investigacion_whatsapp_cloud_api.md`.
- **FR-005**: "Probar conexión" MUST consultar a Meta y mostrar número, nombre visible y su estado de
  revisión, estado del número, calidad y límite de mensajería; y fijar el estado de la integración:
  **No configurada / Conectada / Caída** (con el motivo).
- **FR-006**: "Registrar número" MUST registrar el número para la API con un PIN de 6 dígitos y
  mostrar el resultado. El PIN no se guarda.
- **FR-007**: Toda llamada a Meta MUST quedar en un historial de operaciones de diagnóstico (operación,
  resultado, código, duración, error saneado, usuario), **sin credenciales**, con la misma retención que
  las otras integraciones (30 días o 5.000 registros).

**Plantillas y usos**

- **FR-008**: "Sincronizar plantillas" MUST traer de Meta todas las plantillas de la cuenta con nombre,
  idioma, categoría, estado, tipo de encabezado y variables del cuerpo, y conservar la última
  sincronización.
- **FR-009**: El CRM MUST poder crear en Meta las **plantillas sugeridas** de Venta y de Presupuesto
  (categoría utilidad, encabezado documento PDF, cuerpo neutro con variables, idioma español de
  Argentina) y mostrar su estado de revisión.
- **FR-010**: El sistema MUST manejar **usos** de plantilla como un catálogo extensible (hoy: "Envío de
  Venta" y "Envío de Presupuesto"; mañana los de Seguimientos). Cada uso tiene una plantilla asignada y,
  para cada variable del cuerpo, un dato elegido de un catálogo cerrado de datos de ese uso.
- **FR-011**: Sólo se MUST poder asignar a un uso de envío de documento una plantilla **aprobada** con
  encabezado de **documento**, y con todas sus variables mapeadas.
- **FR-012**: Si Meta cambia el estado o la categoría de una plantilla (por sincronización o por evento),
  el CRM MUST reflejarlo; un uso cuya plantilla deja de estar aprobada MUST bloquear el envío con el
  motivo. Una plantilla clasificada como *marketing* MUST mostrarse con advertencia de costo.

**Envío de documentos**

- **FR-013**: Ventas y Presupuestos MUST ofrecer "Enviar por WhatsApp" en el menú de fila y en la
  pantalla de detalle, para quien puede ver el documento, con la función WhatsApp activa.
- **FR-014**: El modal MUST precargar el teléfono del cliente (celular primero, después teléfono, después
  los de sus contactos), normalizado a formato internacional, permitir elegir entre los conocidos o
  escribir otro, validar el formato y ofrecer "Guardar como celular del cliente".
- **FR-015**: El modal MUST mostrar la **vista previa** del mensaje: nombre del archivo PDF y texto del
  cuerpo con las variables reemplazadas por los datos del documento.
- **FR-016**: El modal MUST listar los envíos anteriores del mismo documento con fecha, teléfono,
  usuario y estado.
- **FR-017**: Al confirmar, el sistema MUST generar el **mismo PDF** que "Ver Detalle"/"Ver
  Presupuesto", con nombre de archivo `Venta-{número}.pdf` / `Presupuesto-{número}.pdf` (el número que
  imprime el documento), subirlo a Meta y enviar la plantilla del uso con ese documento; el resultado inmediato
  (aceptado o el motivo del rechazo) MUST mostrarse por toast sin recargar la página.
- **FR-018**: Cada envío MUST registrarse con: documento de origen (genérico, para que otros módulos lo
  usen), cliente, teléfono, uso y plantilla, nombre del archivo, texto final enviado, usuario, fecha,
  identificador del mensaje en Meta y estado.
- **FR-019**: Si la integración no está conectada o el uso no tiene plantilla aprobada, el modal MUST
  explicar qué falta y no ofrecer enviar.

**Eventos de Meta (webhook)**

- **FR-020**: El webhook MUST responder la verificación de Meta sólo si el token de verificación
  coincide, y MUST rechazar todo evento cuya firma no corresponda al App Secret configurado.
- **FR-021**: Los eventos de estado MUST actualizar el envío correspondiente a **Enviado / Entregado /
  Leído / Falló** (con código y motivo), sin retroceder nunca de estado y sin duplicar ante reintentos.
  Se MUST guardar también la categoría de facturación informada por Meta.
- **FR-022**: Los **mensajes entrantes** MUST guardarse (identificador de Meta, teléfono, nombre de
  perfil, tipo, texto o descripción, identificador del archivo si lo hay, fecha, mensaje al que
  responde si aplica) asociados al cliente cuyo celular o teléfono coincide, sin duplicar. No se
  construye bandeja ni pantalla para leerlos en esta spec.
- **FR-023**: Los eventos de cambio de estado de plantillas MUST actualizar la plantilla correspondiente.
- **FR-024**: El webhook MUST responder rápido a Meta y no fallar por eventos desconocidos o de mensajes
  ajenos (se ignoran).

**Prueba, historial y avisos**

- **FR-025**: El administrador MUST poder enviar un **mensaje de prueba** con una plantilla aprobada a un
  número, que queda en el historial marcado como prueba.
- **FR-026**: La pestaña MUST mostrar el **historial de envíos** (tabla server-side con filtros por
  estado y fecha) con link al documento de origen.
- **FR-027**: Un rechazo de autenticación de Meta durante cualquier operación MUST pasar la integración a
  "Caída" con el motivo y generar una notificación en la campanita (usuarios con `monitoreo.ver`), que
  desaparece al volver a "Conectada".

### Key Entities

- **Configuración de WhatsApp**: fila única con identificadores, credenciales cifradas, versión de API,
  token de verificación del webhook, estado de la integración, datos del número traídos de Meta
  (número, nombre visible, calidad, límite) y fechas de última verificación y último evento.
- **Plantilla de WhatsApp**: copia local de una plantilla de Meta (nombre, idioma, categoría, estado,
  encabezado, variables, motivo de rechazo si lo hay).
- **Uso de plantilla**: propósito del CRM ("envío de venta", "envío de presupuesto", …) con su
  plantilla asignada y el dato elegido para cada variable.
- **Mensaje de WhatsApp**: todo mensaje enviado o recibido por el número del negocio: dirección
  (saliente/entrante), teléfono, cliente si se reconoce, documento de origen (genérico), uso, plantilla,
  contenido, usuario, identificador en Meta, estado con sus fechas, error y categoría de facturación.
- **Operación de WhatsApp**: registro de diagnóstico de cada llamada a Meta, sin credenciales.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Con la integración configurada, un usuario envía el PDF de una Venta o Presupuesto por
  WhatsApp en menos de 30 segundos y 3 clics desde el listado.
- **SC-002**: El 100 % de los envíos queda registrado con su estado final (entregado, leído o falló)
  sin intervención manual, cuando Meta informa el evento.
- **SC-003**: Ningún envío sale con variables vacías, sin PDF o hacia un número con formato inválido.
- **SC-004**: El 100 % de los mensajes entrantes que Meta informa queda guardado, sin duplicados.
- **SC-005**: Ninguna credencial (token, App Secret, PIN) aparece en la interfaz, en las respuestas
  del servidor ni en los registros de diagnóstico.
- **SC-006**: Un administrador que sigue la guía de la pantalla deja la integración "Conectada" sin
  asistencia técnica, una vez que tiene los datos de Meta.
- **SC-007**: Agregar un nuevo uso de plantilla (Seguimientos) no requiere cambiar la estructura de
  datos de esta spec.

## Assumptions

- El negocio crea y administra en Meta su portfolio, app, cuenta, número nuevo, método de pago,
  verificación y token (pasos fuera del CRM, guiados por FR-004). El CRM no automatiza el alta en Meta.
- Integración directa con la API de Meta (sin intermediarios). Sin *Embedded Signup* ni coexistencia.
- Siempre se envía por **plantilla** aunque el cliente haya escrito en las últimas 24 h: un único
  camino que siempre funciona.
- El webhook requiere el dominio público con HTTPS de producción; en local se prueba con eventos
  simulados firmados y, para el envío, con el número de prueba de Meta.
- Los costos los factura Meta al negocio; el CRM no calcula costos (sólo guarda la categoría de
  facturación que Meta informa).
- Notas de Crédito/Débito, Remitos y Recibos quedan fuera de esta spec; el registro genérico permite
  sumarlos después sin cambiar la estructura.
- La bandeja de mensajes, las respuestas libres y la descarga de archivos entrantes son del módulo
  Seguimientos.
