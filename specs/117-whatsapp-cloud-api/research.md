# Research: Integración con WhatsApp (Meta) — spec 117

Base: `docs/investigacion_whatsapp_cloud_api.md` (relevamiento de la documentación oficial de Meta,
06/12/2026). Acá quedan sólo las **decisiones de diseño** y lo que se resolvió para el plan.

## R1 — Integración directa con la Cloud API, sin SDK

- **Decision**: llamadas HTTP con el cliente `Http` de Laravel a `https://graph.facebook.com/{version}/…`,
  encapsuladas en un único cliente `App\Services\Whatsapp\ClienteWhatsapp`. Sin paquete de terceros.
- **Rationale**: son 7 endpoints (`GET /{phone_id}`, `POST /{phone_id}/register`, `POST /{phone_id}/media`,
  `POST /{phone_id}/messages`, `GET|POST /{waba_id}/message_templates`, `POST /{app_id}/uploads` +
  `POST /{upload_id}`); `Http::fake()` permite testearlos todos sin red. Mismo criterio que
  `ClienteTiendanubeRest` / `ClienteMercadoLibre`.
- **Alternatives**: paquetes de la comunidad (`netflie/whatsapp-cloud-api`) — dependencia extra para
  poco código, y no cubren resumable upload ni el log saneado del proyecto.

## R2 — Siempre por plantilla con encabezado DOCUMENT

- **Decision**: todo envío de documento usa una plantilla aprobada con `HEADER format=DOCUMENT`; el PDF se
  sube antes a `POST /{phone_id}/media` y se referencia por `id` (no por `link`).
- **Rationale**: fuera de la ventana de 24 h sólo salen plantillas (caso normal al mandar un
  presupuesto). Subir el archivo evita exponer el PDF en una URL pública sin autenticación; el `id`
  dura 30 días, de sobra para un envío inmediato.
- **Alternatives**: `type=document` libre dentro de la ventana — segundo camino que no siempre funciona;
  `link` público firmado — expone documentos con datos fiscales del cliente.

## R3 — Versión de la Graph API configurable

- **Decision**: campo `version_api` en la configuración, default definido en una constante
  (`ClienteWhatsapp::VERSION_POR_DEFECTO`). Al implementar se fija al valor vigente que muestran los
  ejemplos de la doc oficial (el relevamiento vio `v23.0` en "get started" y `v27.0` en guías recientes);
  "Probar conexión" valida la versión elegida.
- **Rationale**: Meta depreca versiones ~2 años después de publicarlas; cambiarla no debe requerir deploy.

## R4 — Credenciales y token de verificación

- **Decision**: `app_secret` y `access_token` con cast `encrypted`, `$hidden`, nunca serializados; la UI
  recibe sólo `****` + últimos 4. Guardar con el campo vacío conserva el valor actual. El
  `verify_token` (40 chars aleatorios) se genera al crear la fila, cifrado, y sí se muestra (el admin lo
  copia a Meta); "Regenerar" lo cambia. El PIN de registro **no** se persiste.
- **Rationale**: mismo patrón que `ml_configuracion.client_secret` / `tn_configuracion.access_token`.

## R5 — Webhook: verificación, firma y procesamiento

- **Decision**:
  - `GET /webhooks/whatsapp`: si `hub.mode=subscribe` y `hub.verify_token` coincide (comparación en
    tiempo constante) → responde `hub.challenge` en texto plano; si no, 403.
  - `POST /webhooks/whatsapp`: calcula `sha256=` + HMAC-SHA256 del **cuerpo crudo**
    (`$request->getContent()`) con el `app_secret`; `hash_equals` con `X-Hub-Signature-256`. Sin
    `app_secret` configurado o firma inválida → 403 sin procesar.
  - Procesamiento **sincrónico** dentro del request (son actualizaciones de 1–2 filas) y respuesta 200;
    cualquier excepción de un ítem se loguea y no impide responder 200 (si no, Meta reintenta 7 días).
  - Ruta excluida de CSRF (`bootstrap/app.php`, junto a los webhooks de ML/Tiendanube), fuera del
    middleware `auth`, con `throttle` propio.
- **Rationale**: Meta reintenta ante no-200 y genera duplicados; firmar sobre el cuerpo crudo es lo
  que falla típicamente en Laravel si se re-serializa el JSON (hilo del foro de Meta citado en la
  investigación).
- **Alternatives**: encolar cada evento — el VPS no tiene garantizado un worker de colas para esto y
  el volumen es bajo.

## R6 — Máquina de estados de un mensaje saliente

- **Decision**: rango `aceptado(1) < enviado(2) < entregado(3) < leido(4)`. Un evento sólo se aplica si
  su rango es mayor que el actual (nunca retrocede, idempotente ante reintentos y desorden). `fallido`
  se aplica sólo si el estado actual es `aceptado` o `enviado`; se ignora si ya fue entregado/leído.
  Un envío que Meta rechaza en el momento (respuesta HTTP de error) nace `fallido`. Se guarda la
  fecha de cada transición, el `pricing.category` y `pricing.billable` del evento.
- **Rationale**: Meta no garantiza orden de entrega de webhooks.

## R7 — Usos de plantilla y catálogo de datos (base para Seguimientos)

- **Decision**: los **usos** son un enum PHP (`UsoPlantilla`: `envio_venta`, `envio_presupuesto`) con, por
  cada uso, su catálogo cerrado de **datos** (`DatoPlantilla`: `cliente_nombre`, `documento_tipo`,
  `documento_numero`, `documento_fecha`, `documento_total`, `empresa_nombre`, `vendedor_nombre`), cada
  uno con su reemplazo neutro cuando está vacío. La tabla `wa_usos_plantilla` guarda la asignación
  (plantilla + mapa variable → dato). Seguimientos agrega casos al enum y sus datos: **sin migración**.
- **Rationale**: sirve cualquier plantilla aprobada (también las creadas a mano en WhatsApp Manager) y
  la pantalla no se rehace por cada uso nuevo (SC-007).
- **Variables**: se leen del texto del BODY: `{{1}}`, `{{2}}`… (formato *positional*) o `{{nombre}}`
  (formato *named*); el envío arma `parameters` con `parameter_name` cuando la plantilla es *named*.

## R8 — Plantillas sugeridas y Resumable Upload

- **Decision**: "Crear plantilla sugerida" hace `POST /{waba_id}/message_templates` con categoría
  `UTILITY`, idioma `es_AR`, `parameter_format: positional`, HEADER `DOCUMENT` y BODY:
  - `crm_envio_venta`: "Hola {{1}}, te enviamos el comprobante de tu compra N° {{2}} del {{3}} por un
    total de {{4}}. Ante cualquier consulta, respondé este mensaje."
  - `crm_envio_presupuesto`: "Hola {{1}}, te enviamos el presupuesto N° {{2}} del {{3}} por un total de
    {{4}}. Ante cualquier consulta, respondé este mensaje."

  El ejemplo de encabezado (`example.header_handle`) se obtiene con la **Resumable Upload API**:
  `POST /{app_id}/uploads?file_name&file_length&file_type=application/pdf` → `id` de sesión, luego
  `POST /{session_id}` con `Authorization: OAuth {token}`, `file_offset: 0` y el PDF de ejemplo
  (generado con el mismo motor de PDFs, datos ficticios marcados "EJEMPLO") → `h`. Si falla, la UI
  indica crear la plantilla a mano en WhatsApp Manager (guía en pantalla) y sincronizar.
  Al crearse, se asigna automáticamente al uso con el mapa `1→cliente_nombre, 2→documento_numero,
  3→documento_fecha, 4→documento_total` (queda inactiva hasta que esté aprobada).
- **Rationale**: texto transaccional y neutro para que Meta no la recategorice como MARKETING.

## R9 — Normalización de teléfonos argentinos

- **Decision**: `NormalizadorTelefono::normalizar(string): {e164: ?string, seguro: bool}`:
  1. Si empieza con `+`: se conservan los dígitos; válido si tiene 8–15 dígitos. Si es `+54` sin el `9`
     de móvil y tiene 10 dígitos nacionales, se inserta el `9` (`seguro=true`).
  2. Se quitan todos los no-dígitos. Prefijo `00` → internacional. Prefijo `54` → se trata como nacional.
  3. Se quita el `0` inicial de larga distancia.
  4. Si quedan 10 dígitos → `+549` + dígitos (`seguro=true`).
  5. Si quedan 12 dígitos con `15` después de un código de área de 2, 3 o 4 dígitos y al sacar ese `15`
     quedan 10: si **una sola** longitud de área es posible → `+549…` seguro; si hay más de una →
     propuesta con `seguro=false` (el modal pide revisar).
  6. Otro caso → `e164=null` (el usuario lo escribe).
- **Rationale**: los teléfonos del CRM vienen de la importación de Contagram, sin formato. El usuario
  siempre ve y confirma el número final; la validación del envío exige `+` y 8–15 dígitos.
- Tests unitarios con casos reales: `011 15 5555-6666`, `(0351) 15-555-6666`, `11 5555 6666`,
  `+54 9 11 5555 6666`, `+54 11 5555 6666`, `5555-6666` (sin área → null).

## R10 — Reconocer al cliente de un mensaje entrante

- **Decision**: el `from`/`wa_id` llega como dígitos (`5491155556666`). Se comparan los **últimos 10
  dígitos** contra los teléfonos normalizados de clientes (`telefono_celular`, `telefono`,
  `telefono_celular_fiscal`, `telefono_fiscal`) y contactos: se buscan candidatos con `LIKE` de los
  últimos 4 dígitos y se compara en PHP con el normalizador. Si coincide **exactamente un** cliente se
  asocia; si ninguno o varios, queda sin cliente (se guarda el teléfono). Se guarda también el
  `user_id` (BSUID) si viene, porque Meta puede omitir `wa_id`.
- **Rationale**: sin funciones de BD específicas (la suite corre en SQLite), y los teléfonos no tienen
  formato uniforme.

## R11 — PDF: un solo generador para "Ver Detalle" y WhatsApp

- **Decision**: extraer de `VentaController::pdf` y `PresupuestoController::pdf` la generación a
  `App\Services\Documentos\GeneradorPdf` (`venta(Venta): PdfGenerado{contenido, nombreArchivo}`,
  `presupuesto(Presupuesto)`); los controladores lo usan para `stream`, WhatsApp para obtener los bytes.
- **Rationale**: FR-017 exige el **mismo** PDF; dos copias del armado divergirían (QR, encabezado emisor,
  bonificación — specs 034, 098, 105).

## R12 — Errores de Meta en castellano y caída de la integración

- **Decision**: `TraductorErroresWhatsapp` con los códigos frecuentes: `131026` (el número no puede
  recibir: no tiene WhatsApp o no aceptó las condiciones), `131047` (fuera de las 24 h), `131049`,
  `131042` (problema con el método de pago de la cuenta), `131031` (cuenta bloqueada), `131052/131053`
  (archivo), `131056`/`130429` (demasiados mensajes), `132000` (cantidad de variables), `132001`
  (plantilla inexistente en ese idioma), `132007` (viola políticas), `132015/132016` (pausada /
  deshabilitada), `133010` (número no registrado), `368` (bloqueo por política), `190` (token vencido o
  revocado), `10/200` (falta permiso). Sin traducción → el `message`/`details` de Meta tal cual + código.
  Los códigos `190`, `10`, `200` y HTTP 401 pasan la integración a **Caída**.
- **Notificación**: `MonitoreoResumenController`/`Alertas` suma una alerta "WhatsApp: conexión caída"
  derivada del estado vigente (mismo mecanismo sin histórico de spec 073: desaparece al reconectar).

## R13 — Envío sincrónico con timeout

- **Decision**: `Http::timeout(30)->connectTimeout(10)`, sin reintentos automáticos. Timeout → registro
  `fallido` con "Meta no respondió" (no se sabe si Meta lo aceptó: reintentar a ciegas podría duplicar).
  El botón del modal se bloquea mientras dura el envío.

## R14 — Función avanzada y acceso

- **Decision**: nueva fila `funciones_avanzadas` clave `whatsapp` (`disponible=true`, `activa=false`),
  insertada por **migración idempotente** (producción no corre seeders) y agregada al seeder. Pestaña
  "WhatsApp" en `configuracion/index.blade.php` con el mismo mecanismo de visibilidad por `activa`. Las
  rutas de configuración heredan el acceso Admin del grupo de Configuración. Envío: `permiso:ventas.ver`
  / `permiso:presupuestos.ver` según el tipo de documento + función activa.
