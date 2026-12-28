# Data Model — Spec 134 Reclamos de Mercado Libre

Migración: `database/migrations/2026_12_28_000002_reclamos_ml.php`. Fechas en UTC con `dateTime()` (no `timestamp`:
MariaDB les pone ON UPDATE implícito).

## `ml_reclamos` — modelo `App\Models\Integraciones\MercadoLibreReclamo`

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| ml_claim_id | unsignedBigInteger, único | `id` del reclamo en Mercado Libre |
| tipo | string(30) | `mediations`, `returns`, `fulfillment`, `ml_case`, `cancel_purchase`, `cancel_sale`, `change`, `service` |
| etapa | string(20) nullable | `claim`, `dispute`, `recontact`, `stale`, `none` |
| estado | string(10) | `opened` / `closed` (index) |
| motivo_id | string(20) nullable | `reason_id` (PDD9939…) |
| motivo_texto | string(255) nullable | `detail` de `/claims/reasons/{id}`, guardado una vez |
| recurso | string(20) nullable | `order`, `shipment`, `payment`, `purchase` |
| recurso_id_ml | unsignedBigInteger nullable | `resource_id` |
| ml_orden_id | FK nullable → `ml_ordenes.id`, nullOnDelete | por `recurso_id_ml = ml_ordenes.ml_order_id` (o `ml_pack_id`) |
| ml_conversacion_id | FK nullable → `ml_conversaciones.id`, nullOnDelete | por la orden (`ml_orden_id` o `pack_id_ml`) |
| comprador_ml_id | string(30) nullable | player `complainant` |
| responsable_accion | string(20) nullable | `detail.action_responsible` |
| vence_en | dateTime nullable | `detail.due_date` |
| titulo | string(255) nullable | `detail.title` |
| descripcion | text nullable | `detail.description` |
| problema | string(255) nullable | `detail.problem` |
| acciones | json nullable | `available_actions` del respondent: `[{action, mandatory, due_date}]` |
| accion_obligatoria | string(50) nullable | la que tiene `mandatory=true` |
| accion_obligatoria_vence_en | dateTime nullable | |
| afecta_reputacion | string(20) nullable | `affected`, `not_affected`, `not_applies` |
| con_incentivo | boolean default false | `has_incentive` |
| devolucion_estado | string(40) nullable | `returns.status` (sólo tipo `returns`) |
| resolucion | json nullable | `{reason, closed_by, benefited, applied_coverage, date_created}` |
| espera_a_pompei | boolean default false (index) | regla de research R4, calculada al guardar |
| novedad_en | dateTime nullable | último cambio que merece resaltarse (R7) |
| abierto_en | dateTime | `date_created` |
| actualizado_ml_en | dateTime nullable | `last_updated` (decide si se piden detalles) |
| cerrado_en | dateTime nullable | `resolution.date_created` |
| sincronizado_en | dateTime nullable | última lectura completa (ficha relee si > 2 min) |
| timestamps | | |

Relaciones: `orden()` belongsTo `MercadoLibreOrden`; `conversacion()` belongsTo `MercadoLibreConversacion`;
`mensajes()` hasMany `MercadoLibreReclamoMensaje` ordenado por `enviado_en`. Venta por `orden->venta`.

Scopes: `abiertos()`, `esperanAPompei()`, `visiblesPorDefecto()` (sin `cancel_purchase`), `urgencia()` (orden de R4).

Métodos: `puedeResponder(): ?string` (el `receiver_role` habilitado o null), `motivoNoResponde(): string`,
`textoTipo()`, `textoEtapa()`, `textoResponsable()`, `urlMercadoLibre()`.

Inversas nuevas: `MercadoLibreOrden::reclamos()` hasMany; `MercadoLibreConversacion::reclamoAbierto()` hasOne
(último abierto); `Venta` accede por `mlOrden->reclamos`.

## `ml_reclamo_mensajes` — modelo `App\Models\Integraciones\MercadoLibreReclamoMensaje`

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| ml_reclamo_id | FK → `ml_reclamos.id`, cascadeOnDelete | |
| hash | string(190), único | `hash` de ML o el armado (R5) |
| remitente_rol | string(20) | `complainant`, `respondent`, `mediator` |
| destinatario_rol | string(20) nullable | |
| texto | text nullable | |
| adjuntos | json nullable | `[{filename, original_filename, size, type}]` |
| etapa | string(20) nullable | |
| estado | string(30) nullable | `available`, `moderated`, `rejected`… |
| moderacion | string(20) nullable | `message_moderation.status` |
| enviado_en | dateTime | `message_date` |
| leido_en | dateTime nullable | `date_read` |
| enviado_por_user_id | FK nullable → users, nullOnDelete | cuando salió del CRM |
| timestamps | | |

## Respuestas desde el CRM

Cada respuesta deja:
- la llamada en `ml_operaciones_log` (operaciones `reclamo_subir_adjunto`, `reclamo_enviar_mensaje`), como todo lo que
  pasa por `ClienteMercadoLibre`;
- ~~un evento en `logs_auditoria`~~ (descartado al implementar: su `tipo_operacion` es un enum de operaciones de negocio);
  queda una línea en el log de la aplicación (`[reclamos-ml] respuesta enviada`);
- el mensaje en `ml_reclamo_mensajes` tras la relectura, con `enviado_por_user_id` (se empareja por texto y rol con el
  mensaje recién leído de rol `respondent` sin usuario).

## Cambios a lo existente

- `notificaciones_leidas`: sin cambios de esquema; claves `reclamo:{id}:{epoch de novedad_en}`.
- `Alertas::limpiarMarcasHuerfanas()`: excluir el prefijo `reclamo:`.
- `FacturasDeLaCompra`: método `paraVenta(Venta)` con la misma regla de `paraAdjuntar` (facturas aprobadas + aviso).
