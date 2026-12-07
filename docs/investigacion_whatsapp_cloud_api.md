# Investigación: WhatsApp Cloud API (Meta) para enviar PDFs desde el CRM

> Relevado el 06/12/2026 contra la documentación oficial de Meta (developers.facebook.com).
> Objetivo inmediato: enviar por WhatsApp el PDF de una **Venta** o de un **Presupuesto**.
> Objetivo de fondo: que la **configuración de WhatsApp quede como base de la plataforma**, porque
> después viene el módulo de **Seguimientos**, que también va a mandar mensajes por WhatsApp.
> Contagram tiene "Enviar Whatsapp" en el menú de fila de Ventas (informe de Ingresos §3.6), pero
> deshabilitado en la cuenta relevada: no hay estructura de pantalla que calcar → diseño propio.

---

## 1. Cómo funciona, en una página

- Se usa la **WhatsApp Cloud API** de Meta directamente (sin intermediarios tipo Twilio/BSP). El CRM
  hace llamadas HTTP a `https://graph.facebook.com/{versión}/...` con un **token**.
- El mensaje sale desde un **número de WhatsApp del negocio** registrado en la API.
- **Regla central — ventana de 24 h**: si el cliente le escribió al número del negocio en las
  últimas 24 h, se le puede mandar cualquier cosa (texto libre, un PDF suelto). **Si no**, sólo se le
  puede mandar una **plantilla aprobada por Meta**. Para el caso real ("le mando el presupuesto a un
  cliente") lo normal es estar **fuera** de la ventana → **el PDF viaja dentro de una plantilla**.
- La plantilla adecuada es de categoría **UTILITY** con **encabezado tipo DOCUMENTO (PDF)** y un
  texto con variables. Ejemplo:
  > *[PDF: Presupuesto-0001-00001234.pdf]*
  > Hola {{1}}, te enviamos el {{2}} N° {{3}} por un total de {{4}}. Cualquier consulta respondé este mensaje.
- El envío devuelve un id de mensaje (`wamid`). Si se entregó, se leyó o falló se entera el CRM
  después, por **webhook** (Meta llama a una URL nuestra).

## 2. Qué hay que hacer del lado de Meta (lo hace el dueño del negocio, una sola vez)

> Todo esto se hace con la cuenta de Facebook/Meta **del negocio** (Pompei), no con la nuestra: el
> número, la facturación de Meta y la verificación quedan a nombre del negocio.

### 2.1 Elegir el número — DECISIÓN IMPORTANTE

| Opción | Qué implica |
|---|---|
| **A. Número nuevo dedicado** (chip nuevo o línea fija) | Lo más limpio. El número no tiene que tener WhatsApp instalado. Necesita poder recibir un **SMS o una llamada** para el código de verificación. |
| **B. El número que hoy usan en WhatsApp Business (app del celular)** | Para pasarlo a la API **hay que borrar la cuenta de WhatsApp de ese número en la app** (se pierde el uso desde el celular). |
| **C. Coexistencia** (mismo número en la app del celular **y** en la API) | Meta lo permite, pero **sólo si la conexión la hace un Solution Partner / Tech Provider** de Meta vía *Embedded Signup*. Conectando directo (nuestro caso) **no está disponible**. Requiere app WhatsApp Business ≥ 2.24.17. |

Recomendación: **opción A** (número dedicado para el CRM). Si el negocio quiere sí o sí el número que
ya conocen sus clientes, hay que evaluar C con un partner (con costo y dependencia de un tercero) o
aceptar B.

### 2.2 Pasos

1. **Portfolio comercial de Meta** (business.facebook.com → Configuración del negocio). Usar la
   existente del negocio o crear una.
2. **App de desarrollador**: developers.facebook.com/apps → *Crear app* → caso de uso
   **"Conectar con clientes a través de WhatsApp"** → asociarla a la portfolio del negocio.
3. **Cuenta de WhatsApp Business (WABA)**: en el panel de la app, *Empezar a usar la API* → crear o
   conectar la cuenta. Ahí aparece un **número de prueba** de Meta (sirve para probar en local, sólo
   manda a hasta 5 números que uno autoriza).
4. **Agregar el número real** (WhatsApp Manager → Números de teléfono → Agregar):
   - **Nombre visible** (display name): el nombre que ve el cliente, ej. "Pompei Sanitarios". Meta lo
     revisa; tiene que coincidir con la marca del negocio.
   - Verificar el número por **SMS o llamada**.
5. **Registrar el número para la API** con un **PIN de 6 dígitos** (verificación en dos pasos).
   Esto es una llamada a la API (`POST /{phone_number_id}/register`), **no** se hace desde la
   pantalla de Meta → **lo va a hacer el CRM** con un botón "Registrar número" (ver §4). Máximo 10
   intentos cada 72 h.
6. **Método de pago** en la WABA (WhatsApp Manager → Facturación). Sin tarjeta, las plantillas no
   salen. Moneda: se elige al crear la WABA y **no se puede cambiar**.
7. **Verificación del negocio** (Centro de seguridad de la portfolio: CUIT, constancia, dominio o
   factura de servicio a nombre del negocio). No es obligatoria para empezar, pero sin ella el
   número sólo puede iniciar conversación con **250 clientes distintos por día** (ver §6).
8. **Usuario del sistema + token permanente** (Configuración del negocio → Usuarios → Usuarios del
   sistema):
   - Crear un usuario del sistema rol **Admin**.
   - *Asignar activos*: la **app** (control total) y la **cuenta de WhatsApp** (control total).
   - *Generar token*: elegir la app, vencimiento **Nunca**, permisos
     `whatsapp_business_messaging`, `whatsapp_business_management` y `business_management`.
   - **Copiar el token en ese momento** (Meta no lo vuelve a mostrar).
   - ⚠ El token "temporal" que muestra la página de la app vence en 24 h: no sirve para producción.
9. **App Secret**: en la app → Configuración → Básica → *Clave secreta de la app*. Se usa para
   verificar que los webhooks vienen de Meta.
10. **Webhook** (panel de la app → WhatsApp → Configuración):
    - **URL de devolución**: la que muestra el CRM, ej. `https://pompeisanitarioscontable.cloud/webhooks/whatsapp`.
    - **Token de verificación**: el que genera el CRM (se copia de la pantalla de configuración).
    - Suscribir los campos **`messages`** (estados de envío y mensajes entrantes) y
      **`message_template_status_update`** (aprobación/rechazo de plantillas).
11. **Publicar la app (modo Live)**. En modo desarrollo algunos webhooks no llegan.
12. **Crear la plantilla** del PDF: el CRM puede crearla por API (botón "Crear plantillas") o se crea
    a mano en WhatsApp Manager → Plantillas. Meta la revisa: de minutos a **24 h**.

### 2.3 Datos que hay que copiar al CRM

| Dato | Dónde se saca | Secreto |
|---|---|---|
| **Phone Number ID** | Panel de la app → WhatsApp → Configuración de la API (no es el número, es un id largo) | No |
| **WhatsApp Business Account ID (WABA ID)** | Mismo lugar / WhatsApp Manager | No |
| **App ID** | Configuración → Básica | No |
| **App Secret** | Configuración → Básica | **Sí** |
| **Token permanente** del usuario del sistema | Paso 8 | **Sí** |
| **Token de verificación del webhook** | Lo genera el CRM | Sí (bajo) |
| **PIN de dos pasos** | Lo elige el negocio en el paso 5 | **Sí** |

## 3. Envío del PDF (cómo lo hace el CRM)

1. Genera el PDF (ya existe: `ventas.pdf`, `presupuestos.pdf`).
2. Lo **sube a Meta**: `POST /{phone_number_id}/media` (multipart, `messaging_product=whatsapp`,
   `file=@x.pdf;type=application/pdf`) → devuelve un `media_id`. Máx. 100 MB; Meta lo guarda 30 días.
   Se prefiere subirlo antes que pasar un link público: no hay que exponer el PDF en una URL abierta.
3. Manda la **plantilla**: `POST /{phone_number_id}/messages`

   ```json
   {
     "messaging_product": "whatsapp",
     "to": "+5491155556666",
     "type": "template",
     "template": {
       "name": "envio_comprobante",
       "language": { "code": "es_AR" },
       "components": [
         { "type": "header", "parameters": [
           { "type": "document", "document": { "id": "<MEDIA_ID>", "filename": "Presupuesto-1234.pdf" } } ] },
         { "type": "body", "parameters": [
           { "type": "text", "text": "Juan" },
           { "type": "text", "text": "Presupuesto" },
           { "type": "text", "text": "0001-00001234" },
           { "type": "text", "text": "$ 125.400,00" } ] }
       ]
     }
   }
   ```
   (En plantillas con documento **no** se permite `caption`; el texto va en el cuerpo.)
4. Guarda el `wamid` que devuelve Meta y, cuando llegan los webhooks, el estado:
   `sent` → `delivered` → `read`, o `failed` con el código y motivo del error.
5. Si el cliente escribió en las últimas 24 h, se podría mandar el PDF suelto (`type: document`) sin
   plantilla; en la práctica conviene **usar siempre la plantilla** (un solo camino, siempre funciona).

**Teléfono del cliente**: siempre con `+` y código de país (Argentina móvil: `+549` + área sin 0 +
número sin 15). El CRM tiene que normalizar lo que está cargado en la ficha del cliente y dejar
editarlo en el momento del envío.

## 4. Pantalla de Configuración propuesta (base para Seguimientos)

Configuración & Ajustes → **Integraciones → WhatsApp**, mismo patrón que Mercado Libre y Tiendanube:

- **Credenciales**: Phone Number ID, WABA ID, App ID, App Secret, Token (guardados **encriptados**, se
  muestran enmascarados), versión de Graph API.
- **Webhook**: URL de devolución y token de verificación generados por el CRM, con botón copiar;
  indicador "último webhook recibido".
- **Probar conexión**: consulta a Meta el número y muestra nombre visible y su estado de aprobación,
  estado del número (`CONNECTED`), calidad (verde/amarillo/rojo) y límite de mensajería (`TIER_250`, …).
- **Registrar número** (PIN de 6 dígitos) para el paso 5.
- **Plantillas**: listado sincronizado desde Meta con su estado (aprobada / en revisión / rechazada /
  pausada) y botón para crear las plantillas que usa el CRM; elegir cuál se usa para cada documento
  (Venta, Presupuesto; mañana Seguimientos).
- **Mensaje de prueba** a un número.
- **Historial de envíos**: qué se mandó, a quién, desde qué documento, quién lo mandó y su estado.

El servicio de envío (`WhatsappCloudApi` + registro de mensajes + webhook) queda **genérico**:
Venta/Presupuesto son sólo los primeros que lo usan; Seguimientos lo reutiliza sin tocar la base.

## 5. Costos (Meta, vigentes desde 01/10/2026)

- Se paga **por mensaje entregado**, según categoría y país del destinatario. Los mensajes que manda
  el cliente no se cobran.
- **Utility a Argentina: ~USD 0,026 por mensaje** (tarifa publicada por terceros; la oficial está en
  la planilla de tarifas de Meta, a confirmar en el Billing Hub). Baja con volumen.
- Desde el **01/10/2026** también se cobran los utility y los mensajes libres **dentro** de la ventana
  de 24 h (antes eran gratis). Hay **1.000 mensajes de servicio gratis por mes por número**.
- Ejemplo: 500 PDFs por mes ≈ USD 13 por mes.

## 6. Límites y riesgos

- **Límite de mensajería**: cantidad de **clientes distintos** a los que se puede iniciar
  conversación por día. Arranca en **250**; con verificación del negocio pasa a **2.000**, y después
  sube solo (10.000 → 100.000 → ilimitado) si la calidad es buena.
- **Calidad**: si muchos clientes bloquean o reportan el número, baja la calidad y Meta puede pausar
  plantillas o limitar el número. Mandar sólo a clientes que esperan el documento.
- **Recategorización**: si Meta considera que la plantilla tiene contenido promocional la aprueba como
  **MARKETING** (más cara, ~USD 0,062 a Argentina). La plantilla del PDF tiene que ser neutra
  (nada de ofertas ni "aprovechá").
- **Token**: si alguien lo revoca o se borra el usuario del sistema, dejan de salir los mensajes → el
  CRM tiene que mostrar el error claro y avisar.

## 7. Pendiente de confirmar al implementar

- Versión estable actual de Graph API (los ejemplos recientes de Meta usan v23–v27): dejarla
  configurable.
- Crear la plantilla por API necesita un `header_handle` de ejemplo subido con la *Resumable Upload
  API* (`POST /{app_id}/uploads`); alternativa: crearla a mano en WhatsApp Manager.
- Tarifa oficial exacta para Argentina (Billing Hub del negocio).
- Webhooks: verificación por `hub.challenge` y firma `X-Hub-Signature-256` (HMAC-SHA256 del cuerpo
  crudo con el App Secret) — estándar de Meta, validar con el "enviar prueba" del panel.

## Fuentes

- https://developers.facebook.com/docs/whatsapp/cloud-api/get-started
- https://developers.facebook.com/docs/whatsapp/cloud-api/reference/messages/
- https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/document-messages
- https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/media
- https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/registration
- https://developers.facebook.com/documentation/business-messaging/whatsapp/display-names
- https://developers.facebook.com/documentation/business-messaging/whatsapp/access-tokens
- https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/onboarding-business-app-users
- https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/overview
- https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-categorization
- https://developers.facebook.com/documentation/business-messaging/whatsapp/messaging-limits
- https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing
- https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing/non-template-messages
- https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/create-webhook-endpoint/
