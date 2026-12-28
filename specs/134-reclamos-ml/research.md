# Research — Spec 134 Reclamos de Mercado Libre

Fuente de la API: documentación oficial de Mercado Libre (vía MCP, 28/12/2026): "Gestionar reclamos" y "Gestionar mensajes
de un reclamo". Comprobaciones reales en producción (sólo lectura, más una prueba de permiso con mensaje vacío) en
`docs/documentacion_principal_crm.md` §7.aa.

## R1 — Cómo encontrar los reclamos

- **Decisión**: `GET /post-purchase/v1/claims/search?players.user_id={seller}&players.role=respondent` con `status`,
  `sort=last_updated:desc`, `limit` (máx. 100), `offset` y `range=last_updated:after:{fecha con milisegundos}`.
- **Por qué**: es el filtro que la propia documentación recomienda y el que respondió 200 en producción. `pack_id` dio
  400 ("at least one filter parameter must be provided").
- **Alternativas**: por `order_id` reclamo a reclamo (N llamadas, y obliga a saber de antemano qué orden tiene reclamo).

## R2 — Consulta periódica en lugar de avisos (por ahora)

- **Decisión**: comando `mercadolibre:sincronizar-reclamos` cada 10 minutos (`withoutOverlapping`). Cada corrida:
  1. abiertos (`status=opened`, paginado);
  2. actualizados desde la última corrida menos un margen de 15 minutos (`range=last_updated:after`), para captar
     cierres y cambios;
  3. los que el CRM tiene abiertos y no aparecieron en 1: `GET /claims/{id}` uno por uno (registra cierre y resolución).
  Por cada reclamo nuevo o con `last_updated` distinto del guardado: `/detail`, `/affects-reputation`, `/messages` y,
  si es `returns`, `/post-purchase/v2/claims/{id}/returns`. Sin cambios en `last_updated`, no se piden los detalles.
- **Por qué**: decisión del usuario; con ~25 reclamos por mes son pocas llamadas. Los avisos `claims`/`claims_actions`
  quedan como mejora futura: el webhook actual los ignora y no hay que tocarlo ahora.
- **Riesgo conocido**: `affects-reputation` y `due_date` pueden cambiar sin mover `last_updated`. Para los abiertos que
  esperan a Pompei se piden siempre `/detail` y `/affects-reputation` (son 1–3 reclamos).

## R3 — Carga inicial

- **Decisión**: el mismo comando con `--inicial`: abiertos + `range=date_created:after:{hoy-90d}` cerrados, paginado.
  Se corre una vez en el deploy (y es idempotente: se puede repetir).
- **Por qué**: decisión del usuario (90 días ≈ 75 reclamos).

## R4 — "A quién le toca" y qué alerta

- **Decisión**: un reclamo **espera a Pompei** si `estado = opened` y el tipo no es `cancel_purchase`, `cancel_sale`,
  `ml_case` ni `service`, y además se cumple alguna de: `detail.action_responsible = seller` (o `respondent`), o hay una
  acción con `mandatory=true` en `players[respondent].available_actions`, o `etapa = dispute`. Se calcula al guardar y
  se persiste en `espera_a_pompei` (booleano indexado) para que la barra y el filtro "Me toca" no recalculen.
- **Urgencia** (orden del panel): 1) acción obligatoria con vencimiento, por vencimiento ascendente; 2)
  `afecta_reputacion = affected` o `con_incentivo`; 3) el resto por fecha de apertura.
- **Por qué**: el caso real 5643016430 tenía `action_responsible=respondent` y `send_message_to_complainant` obligatoria;
  la documentación usa tanto `seller` como `respondent` para el responsable: se aceptan ambos.

## R5 — Mensajes y adjuntos

- **Leer**: `GET /claims/{id}/messages`. Se guarda por `hash` (único). Si un mensaje viejo no trae `hash`, se arma uno con
  `claim_id + message_date + sender_role + sha1(message)`.
- **Contestar**: `POST /claims/{id}/actions/send-message` con `{receiver_role, message, attachments?}`. `receiver_role`
  sale de la acción habilitada: `send_message_to_complainant` → `complainant`; `send_message_to_mediator` → `mediator`.
  Respuesta esperada: 201 sin cuerpo útil → se relee el reclamo para traer el mensaje con su `hash`.
- **Adjuntos**: `POST /claims/{id}/attachments` (multipart `file`) → `{filename}`; JPG/PNG/PDF ≤ 5 MB; nombre ≤ 125
  caracteres `a-zA-Z0-9._-` (se normaliza: sin acentos, espacios → `_`, se recorta). Si falla un adjunto, no se envía
  nada. Descarga: `GET /claims/{id}/attachments/{filename}/download` (se sirve inline por un endpoint propio, nunca la
  URL de ML con token).
- **Factura**: se reutiliza el PDF de factura de la spec 127 (`GeneradorPdf::factura`) a partir de la venta del
  reclamo. `FacturasDeLaCompra` decide por conversación; se agrega un método por venta para reclamos sin conversación.
- **Doble respuesta**: candado por reclamo (`Cache::lock`) y relectura de `available_actions` justo antes de enviar.
  Si la acción ya no está, se rechaza con "Mercado Libre ya no habilita responder este reclamo (le toca a …)".

## R6 — Permiso para contestar

- **Decisión**: se asume que existe. Prueba del 28/12/2026: `POST send-message` con mensaje vacío → 400 "Invalid message
  input" (no 403). Si al usar el módulo Mercado Libre devolviera 403, la ficha muestra "La aplicación de Mercado Libre no
  tiene permiso para responder reclamos" y el envío se registra como fallido. Nunca se prueba contra un reclamo real.

## R7 — Alerta en la barra superior

- **Decisión**: ícono nuevo `fa-triangle-exclamation` (rojo cuando hay alguno) entre la campanita de mensajes y
  Monitoreo, con `@can('mensajeria.ver')`. JS propio `reclamos-topbar.js` que consulta `GET /mensajeria/reclamos/alerta`
  cada 30 s (igual que la campanita). El número es `espera_a_pompei`; el "nuevo" usa `notificaciones_leidas` con prefijo
  `reclamo:` y clave `reclamo:{id}:{novedad_en epoch}`.
- **Ajuste necesario**: `Alertas::limpiarMarcasHuerfanas()` borra toda clave que no sea `mensaje:`; hay que excluir
  también el prefijo `reclamo:` (si no, el "visto" se borraría cada 30 s). La limpieza de las `reclamo:` la hace el
  propio servicio de la alerta.
- **Novedad** (`novedad_en`): se actualiza cuando entra un reclamo, un mensaje del comprador o del mediador, o cambia
  `etapa` o `responsable_accion`. Los mensajes que manda Pompei no generan novedad.

## R8 — Dónde vive la ficha

- **Decisión**: componente JS `reclamo-ficha.js` (`window.ReclamoFicha.montar($contenedor, id, opciones)`) que pinta la
  ficha + mensajes + cuadro de respuesta. Se usa:
  - en la bandeja, en lugar del aviso de bloqueo, cuando la conversación tiene un reclamo vinculado abierto;
  - en la bandeja con `?reclamo={id}` (reclamos sin conversación; desde la barra);
  - en un modal de la pantalla Reclamos.
- **Por qué**: una sola implementación para los tres lugares; respeta "todo en modales/AJAX, sin recargar".

## R9 — Pantalla, menú y venta

- Pantalla `GET /mensajeria/reclamos` en el desplegable **Mensajería** del menú ("Reclamos de Mercado Libre"), DataTable
  server-side con `stateSave`, colvis, colReorder (`fixedColumnsLeft` para la columna de acciones), filtros por
  botones (Me toca / Abiertos / Cerrados / Todos) y Select2 de tipo. Por defecto: abiertos + cerrados sin
  `cancel_purchase`.
- "Abrir en Mercado Libre": no hay URL documentada del reclamo para el vendedor; se usa la de la venta
  `https://www.mercadolibre.com.ar/ventas/{order_id}/detalle` (desde ahí se llega al reclamo).
- Venta: `ventas/detalle.blade.php`, junto a "Origen: Mercado Libre — orden …", insignia "Reclamo abierto" (roja) o
  "Tuvo reclamo" (gris) con enlace a `/mensajeria?reclamo={id}`.

## R10 — Fechas

- Mercado Libre devuelve `-04:00`; se convierten a UTC al guardar (como todo el sistema) y se muestran con
  `->local()`. La cuenta regresiva se calcula en el navegador desde el ISO en UTC.

## R11 — El bot queda afuera (FR-025)

- Los mensajes de reclamo viven en `ml_reclamo_mensajes`, que el bot (sugeridor, informe, respuestas automáticas) no
  lee: trabaja sólo sobre `ml_mensajes`. La conversación bloqueada no recibe sugerencias nuevas porque el comprador no
  puede escribir en ella mientras dura el reclamo. No hace falta tocar el bot.
