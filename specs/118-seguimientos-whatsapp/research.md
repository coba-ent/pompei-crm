# Research: Seguimientos por WhatsApp (spec 118)

## R1 — Un comando programado que reconcilia y envía, en vez de observers por documento

- **Decision**: un único comando `seguimientos:procesar`, en el scheduler cada minuto con
  `withoutOverlapping()` (mismo patrón que `mercadolibre:sincronizar-ordenes`). En cada corrida, en
  este orden: (1) **reconciliar la regla** de presupuestos, (2) **reconciliar el recambio**, (3)
  **cancelar** los programados cuyo motivo ya no vale, (4) **enviar** los vencidos dentro de la ventana
  horaria y del tope diario.
- **Rationale**: las ventas nacen por al menos cuatro caminos (alta manual, desde presupuesto, Mercado
  Libre, Tiendanube) y los ítems se guardan después del `created` de la Venta, así que un observer
  sobre `Venta` no ve los productos. Reconciliar es **idempotente**: cubre altas, ediciones, bajas
  (soft delete) y conversiones sin enganchar cada camino, y tolera que el comando no haya corrido
  un rato. El volumen es chico (130 presupuestos, ~110 clientes por producto con recambio).
- **Alternatives considered**: observers sobre `Venta`/`VentaItem`/`Presupuesto` (frágil: cuatro
  caminos de alta y orden de guardado de ítems); jobs diferidos con `delay` en la cola por cada
  seguimiento (reprogramar o cancelar obliga a rastrear jobs ya encolados; la cola no es fuente de
  verdad consultable para la pantalla).
- **Complemento**: un observer liviano en `Presupuesto` (`updated`/`deleted`) cancela de inmediato los
  seguimientos programados al convertir, rechazar, aceptar o eliminar, para que la pantalla lo refleje
  al instante. La red de seguridad es la verificación al enviar (FR-003): aunque el observer no corra,
  nunca sale un seguimiento de un presupuesto que ya no califica.

## R2 — Envío a lo sumo una vez: "reclamo" atómico del registro

- **Decision**: antes de enviar, `UPDATE seguimientos SET estado='enviando', reclamado_en=now() WHERE
  id=? AND estado='programado'`; sólo quien afecta 1 fila envía. Si el proceso muere con el registro en
  `enviando`, a los 10 minutos pasa a `fallido` con motivo `interrumpido` (**no** se reenvía: no se
  sabe si Meta lo recibió). Reintento sólo manual (FR-007, FR-034).
- **Rationale**: es la misma regla de la spec 117 (sin reintento automático porque Meta no es
  idempotente) llevada a un proceso automático. El `withoutOverlapping` ya evita corridas superpuestas;
  el reclamo cubre además "Enviar ahora" desde la pantalla al mismo tiempo que el comando.
- **Alternatives considered**: `Cache::lock` por seguimiento (no sobrevive a un reinicio y no deja
  rastro); `lockForUpdate` dentro de una transacción larga que incluye la llamada a Meta (bloquea filas
  durante 30 s de timeout).

## R3 — Reutilizar `EnviadorDocumentos` con dos adaptadores nuevos

- **Decision**: el envío pasa por el `EnviadorDocumentos` de la spec 117 con dos adaptadores
  `DocumentoEnviable` nuevos: `SeguimientoPresupuestoEnviable` (envuelve al de presupuesto, uso
  `seguimiento_presupuesto`, suma el dato `dias_desde_emision`) y `RecordatorioRecambioEnviable` (uso
  `recordatorio_recambio`, **sin PDF**). `EnviadorDocumentos` deja de pedir el PDF cuando el uso no
  `requiereDocumento()` y arma la plantilla sin encabezado documento. Acepta `usuario` nulo (envío
  automático = "Sistema").
- **Rationale**: el registro en `wa_mensajes`, la traducción de errores, el candado por documento, la
  normalización y la vista previa ya están probados. `wa_mensajes.origen_tipo/origen_id` del
  seguimiento de presupuesto apunta al **presupuesto**, así el envío aparece solo en "Envíos
  anteriores" (FR-005). El recambio usa `origen_tipo = 'recambio'` + id del seguimiento.
- **Alternatives considered**: un enviador paralelo para Seguimientos (duplica la lógica sensible:
  subir media, payload, errores).

## R4 — Categoría de las plantillas: Marketing

- **Decision**: las dos plantillas sugeridas se crean como **MARKETING**. El seguimiento de
  presupuesto lleva encabezado DOCUMENT (el PDF); el recordatorio de recambio, sin encabezado.
- **Rationale**: Meta define Utilidad como el seguimiento de una acción o pedido del usuario sin
  contenido promocional, y todo lo demás iniciado por la empresa es Marketing; además recategoriza por
  contenido, no por la etiqueta elegida. Un "¿pudiste resolverlo?" sobre un presupuesto es zona gris y
  un recordatorio de recompra es claramente Marketing. Proponerlas como Marketing evita el rechazo o la
  recategorización silenciosa y deja el costo claro desde el principio. Si Meta las aprueba con otra
  categoría, la pantalla lo muestra (FR-042, ya soportado por el webhook `template_category_update`).
- **Consecuencias**: (a) error **131050** — el cliente pidió dejar de recibir marketing: no reintentar
  nunca y marcar al cliente "No enviar seguimientos" (FR-008); (b) error **131049** — tope de mensajes
  de marketing por persona que aplica Meta: fallido con motivo traducido, reintento manual a las 24 h
  como mínimo (reintentar antes extiende el bloqueo). Ambos llegan **por webhook** (estado `failed`),
  no en la respuesta del envío.
- **Fuentes**: [Template categorization (Meta)](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-categorization),
  [Per-user marketing template message limits (Meta)](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/marketing-templates/per-user-limits/),
  [Klaviyo — error 131049](https://help.klaviyo.com/hc/en-us/articles/46890922548507).
- **Alternatives considered**: Utilidad (más barata, pero riesgo de rechazo/recategorización y
  contradice la guía de Meta para el recambio).

## R5 — "Uno programado por presupuesto / por cliente-producto" con índice único sobre clave nullable

- **Decision**: columna `clave_programado` (string nullable, **única**) que vale
  `presupuesto:{id}` o `recambio:{producto_recambio_id}:{cliente_id}` mientras el seguimiento está
  `programado` o `enviando`, y `null` en cualquier otro estado.
- **Rationale**: MySQL no tiene índices únicos parciales; varios `NULL` sí conviven en un índice único.
  Garantiza FR-011/FR-022 a nivel base aun con dos procesos simultáneos (botón + regla).
- **Alternatives considered**: chequeo en código sin índice (carrera entre el botón y la regla).

## R6 — Horarios: guardar en UTC, decidir en hora de Argentina

- **Decision**: `programado_para` se guarda en UTC (`app.timezone`, igual que el resto). La ventana
  horaria (desde/hasta/días) y el tope diario se evalúan en `America/Argentina/Buenos_Aires`. Los
  seguimientos que nacen de una fecha (regla, recambio) se programan a las 10:00 AR de ese día; si un
  vencimiento cae fuera de la ventana no se reescribe `programado_para`: el comando simplemente no lo
  envía hasta que la ventana abre (la pantalla muestra "sale el {próxima apertura}").
- **Rationale**: evita el problema ya documentado de filtros por fecha sobre DATETIME en UTC (§7.x de
  la doc principal) y no pierde la hora original pedida.

## R7 — Regla de presupuestos: sólo hacia adelante

- **Decision**: `seguimientos_configuracion.regla_activada_en` se fija al activar la regla (y se
  renueva si se desactiva y reactiva). La reconciliación sólo considera presupuestos con
  `created_at >= regla_activada_en`, estado `pendiente`, `venta_id` nulo, no eliminados y total ≥
  importe mínimo, que **nunca** tuvieron un seguimiento de origen `regla` (ni cancelado). Programa a
  `fecha_emision + N días` a las 10:00 AR; si esa fecha ya pasó (presupuesto cargado con fecha vieja),
  lo programa para la próxima apertura de la ventana.
- **Rationale**: SC-005 (no barrer el histórico) y "como máximo uno por presupuesto por regla" (FR-016).
  Se usa `created_at` y no `fecha_emision` para el corte porque la emisión se puede cargar en el pasado.

## R8 — Recambio: integrantes como estado, compras como fuente

- **Decision**: `recambio_clientes` guarda la relación cliente ↔ producto con recambio (`origen`
  compra/manual, `ultima_compra_en`, `ultima_venta_id`, `excluido`). La reconciliación, por cada
  producto con recambio activo, busca la **última venta válida** (no eliminada) de cada cliente con ese
  producto desde `productos_recambio.desde` y: crea/actualiza el integrante, y asegura un único
  seguimiento programado a `ultima_compra + intervalo` (10:00 AR). Si la venta de origen se eliminó,
  recalcula desde la anterior (FR-026). Tras un envío, el siguiente se programa a `fecha enviada +
  intervalo` (FR-025). "Incluir compras anteriores" corre una vez la misma búsqueda **sin** el corte
  `desde` y separa los vencidos en una lista para que el admin decida (FR-023).
- **Rationale**: un integrante excluido no vuelve a entrar por compras (FR-024) sin perder el
  historial; el manual sin compras guarda su propia `proxima_fecha`.

## R9 — "Respondido" se fija en el webhook

- **Decision**: al guardar un mensaje entrante (ya lo hace `ProcesadorWebhook`), se busca el último
  seguimiento enviado a ese mismo teléfono en los 7 días previos y sin respuesta, y se le asigna
  `respuesta_mensaje_id` + `respondido_en`. Si después de ese seguimiento salió otro al mismo teléfono,
  la respuesta queda en el más reciente.
- **Rationale**: deja el dato persistido para filtrar y ordenar en la tabla server-side, sin subconsultas
  por fila.

## R10 — Permisos y dónde vive

- **Decision**: permisos `seguimientos.ver` y `seguimientos.gestionar` (módulo `seguimientos`) en
  `PermisoSeeder`, sin asignar a otros roles. Sidebar: Mensajería → Seguimientos, con
  `WhatsappConfiguracion::configuradaEnRequest()` (spec 119; antes `FuncionAvanzada::activaEnRequest('whatsapp')`) + `@can('seguimientos.ver')`. La pestaña
  Configuración de la pantalla y la lista de recambio exigen `esAdmin()`. Los dos usos nuevos aparecen
  solos en Configuración → WhatsApp → Usos (la pantalla itera `UsoPlantilla::cases()`).
