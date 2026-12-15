# Research — Spec 124: Bandeja de Mercado Libre con venta asociada

## R1 — Tiempo real: consulta periódica cada 5 s

- **Decision**: la bandeja consulta `GET /mensajeria/actualizaciones?desde=` cada **5 s** (hoy cada 20 s).
- **Rationale**: el volumen es ~3 preguntas/día más mensajes de compras; una consulta liviana (dos
  `SELECT` sobre tablas chicas con índice) cada 5 s por pestaña abierta es despreciable. Para quien mira,
  5 s es "aparece solo". No suma infraestructura al VPS.
- **Alternatives considered**:
  - *Laravel Reverb / websockets*: tiempo real verdadero, pero suma un daemon nuevo en el VPS, proxy de
    websockets en nginx, supervisor y un punto de falla más. Desproporcionado para este volumen. Queda
    como evolución si algún día se necesita latencia < 1 s.
  - *Server-Sent Events*: con php-fpm cada pestaña ocupa un worker mientras está abierta; con pocos
    workers bloquearía el resto del CRM.
  - *Pusher u otro servicio externo*: costo y dependencia externa; datos de clientes saliendo a un tercero.

## R2 — Cursor de novedades por momento de guardado en el CRM (bug del polling actual)

- **Decision**: `actualizaciones` filtra mensajes por `created_at` y conversaciones por `updated_at`
  (momento en que el CRM los guardó/cambió), con 2 s de solapamiento hacia atrás; el cliente deduplica por
  `id`. Se agrega índice en `ml_mensajes.created_at` y `ml_conversaciones.updated_at`.
- **Rationale**: hoy filtra por `enviado_en` (fecha del mensaje en ML) y `ultimo_mensaje_en`. Un mensaje
  creado en ML a las T que llega al CRM a las T+5 s queda fuera si una consulta corrió en el medio: el
  cursor ya está en T+2 y `enviado_en = T` no es mayor. En la importación inicial el problema es total
  (todos los mensajes tienen fechas viejas). Además los cambios de estado (contestado desde ML) no
  cambian `ultimo_mensaje_en` en todos los casos; `updated_at` sí.
- **Alternatives considered**: cursor por `id` autoincremental (no detecta cambios de estado).

## R3 — Respuestas a preguntas y estado cuando se contesta fuera del CRM

- **Decision**: cada notificación de `questions` (nueva o repetida) relee la pregunta
  (`GET /questions/{id}?api_version=4`) y: crea el mensaje del comprador si no existe; si trae `answer`
  con texto, crea el mensaje del negocio con `ml_id = "{question_id}-r"` (una sola vez, índice único);
  recalcula el estado de la conversación.
- **Estado (FR-004)**: `cerrada` si alguna pregunta de la conversación está `DELETED/BANNED/DISABLED` y
  no quedan pendientes; si no, `pendiente` cuando el último mensaje es del comprador y `respondida`
  cuando es del negocio. Para post-venta, un mensaje cuyo remitente es la cuenta vendedora → `respondida`.
- **Rationale**: ML vuelve a notificar la pregunta cuando se responde; hoy se descarta porque el `ml_id`
  existe, y la conversación queda pendiente para siempre. Casi todas las respuestas de Pompei se dan
  desde la app de ML o las da el asistente automático.

## R4 — No marcar como leído en ML

- **Decision**: toda lectura de `GET /messages/packs/{pack}/sellers/{seller}` lleva
  `mark_as_read=false`. `GET /messages/{id}?tag=post_sale` (recepción) no marca (documentación oficial:
  "el resto de los recursos no marcará los mensajes como leídos"). Preguntas no tienen estado de leído.
- **Rationale**: FR-005/SC-006: el CRM no puede cambiar lo que Pompei ve como "sin leer" en ML.

## R5 — Pack ↔ orden(es)

- **Decision**: nueva columna `ml_ordenes.ml_pack_id` (nullable, indexada), completada por
  `TraductorOrdenes` desde `payload.pack_id` y rellenada para las órdenes existentes en la migración
  (recorrido por bloques del `payload`). Una conversación de post-venta se vincula buscando
  `ml_order_id = pack OR ml_pack_id = pack`; el panel muestra todas las órdenes del pack.
- **Rationale**: en un carrito el `pack_id` del mensaje no es ningún `ml_order_id`, y hoy la conversación
  queda sin orden. Buscar por JSON (`payload->pack_id`) funciona en MySQL pero compara distinto en SQLite
  (número vs. texto) y no usa índice.

## R6 — Estado del envío en vivo, aparte del panel

- **Decision**: endpoint propio `GET /mensajeria/{conversacion}/envio` que, por cada orden con
  `payload.shipping.id`, consulta `GET /shipments/{id}` (operación `logistica_envio`, ya usada) y
  devuelve estado, subestado, número de seguimiento, tipo de logística y fecha estimada/entregada. El
  panel se pinta con los datos locales y la sección de envío se completa cuando responde.
- **Rationale**: el cliente HTTP de ML tiene timeout de 30 s y reintentos; meterlo en la carga del panel
  rompería SC-004. Separado, una falla sólo afecta esa sección (FR-012).

## R7 — Nombre del comprador

- **Decision**: post-venta → `comprador_nombre`/`comprador_apodo` de la orden; preguntas →
  `GET /users/{id}` (público) una vez por comprador, guardado en `comprador_nickname`. La importación y la
  recepción lo completan; si falla queda el ID.
- **Rationale**: hoy nadie completa `comprador_nickname` y la lista muestra IDs numéricos. Con la
  arquitectura de agentes de ML el `from` del mensaje puede ser el ID del agente, así que en post-venta el
  dato confiable es la orden.

## R8 — Respuesta en conversaciones mediadas por el agente de ML

- **Decision**: antes de enviar una respuesta de post-venta se lee el pack
  (`mark_as_read=false`, `limit=1`); si `conversation_status.path` contiene `/conversations/{type}`, se
  envía a `POST /messages/packs/{pack}/sellers/{seller}/conversations/{type}?tag=post_sale` con
  `to.user_id` = agente de MLA (`3037674934`); si no, la ruta estándar actual.
- **Rationale**: documentación oficial actualizada al 30/11/2026; la ruta estándar devuelve 409 en
  conversaciones mediadas. Barato (una lectura extra por respuesta manual).

## R9 — Importación de los últimos N días

- **Decision**: comando `mensajeria:importar-historial {--dias=30}`.
  - Preguntas: `GET /questions/search?seller_id={id}&api_version=4&sort_fields=date_created&sort_types=DESC&limit=50&offset=`
    paginando hasta pasar la fecha de corte; cada pregunta se registra con el mismo código que la
    recepción (R3).
  - Post-venta: órdenes con `fecha_creada >= corte`, agrupadas por pack (o por orden si no hay pack), y
    por cada una `GET /messages/packs/{pack}/sellers/{seller}?tag=post_sale&mark_as_read=false&limit=50`.
  - Idempotente por `ml_id` único. Informa conversaciones/mensajes nuevos y consultas fallidas.
- **Rationale**: no existe un listado general de mensajes post-venta; las órdenes ya están sincronizadas.
  Rate limit de ML: 500 rpm de lectura; con ~1 orden/hora de volumen sobra.

## R10 — Panel lateral

- **Decision**: `offcanvas-end` de Bootstrap (el template ya lo trae) con ancho ~480 px, contenido desde
  `GET /mensajeria/{conversacion}/contexto` (JSON) pintado por `resources/js/mensajeria.js`.
  En pantallas chicas ocupa todo el ancho. El botón está en la cabecera de la conversación.
- **Rationale**: "desplegar" sin perder el chat de vista; una tercera columna fija achicaría el chat.
  Es un panel de lectura: no hay alta/edición, así que no aplica la regla de modales de ABM.

## R11 — IA oculta

- **Decision**: la vista recibe `$botActivo` (`MercadoLibreBotConfiguracion::actual()->activo`); con el bot
  apagado no se renderiza el bloque de sugerencias y el JS no lo usa. El webhook ya condiciona el dispatch.
