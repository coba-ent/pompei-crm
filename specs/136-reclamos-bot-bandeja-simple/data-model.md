# Data Model: spec 136

Migración única `2026_12_29_000002_reclamos_bot_bandeja_simple.php`. Fechas con `dateTime()` (no `timestamp`:
MariaDB les pone ON UPDATE implícito).

## ml_ordenes (agrega)

| Campo | Tipo | Nota |
|---|---|---|
| envio_logistica | string(30) null | `logistic_type` del envío; `self_service` = Flex |
| envio_provincia | string(80) null | `receiver_address.state.name` |
| envio_localidad | string(120) null | `receiver_address.city.name` |
| envio_leido_en | dateTime null | cuándo se leyó |

`MercadoLibreOrden::zona(): string` → `flex|mercado_envios|desconocida` (sin logística = desconocida).

## ml_conversaciones (agrega)

| Campo | Tipo | Nota |
|---|---|---|
| resuelta_por_bot | boolean default false | la resolvió el bot (mensaje de cierre); se limpia al volver a pendiente o al resolver una persona |

## ml_reclamos (agrega)

| Campo | Tipo | Nota |
|---|---|---|
| grupo | string(20) null | `arrepentimiento|danado|diferente|no_recibido` (null = sin grupo) |
| primer_contacto_estado | string(12) null | `enviado|fallido|no_sale` (null = sin evaluar) |
| primer_contacto_en | dateTime null | |
| primer_contacto_motivo | string(255) null | por qué no salió / error de ML |

## ml_reclamo_mensajes (agrega)

| Campo | Tipo | Nota |
|---|---|---|
| del_bot | boolean default false | lo mandó el bot (primer contacto); `enviado_por_user_id` null |

## ml_reclamo_acciones (nueva)

| Campo | Tipo | Nota |
|---|---|---|
| id | bigint pk | |
| ml_reclamo_id | fk ml_reclamos cascade | |
| accion | string(30) | `aceptar_devolucion|reembolso_parcial|devolver_dinero|revision_ok|revision_falla` |
| detalle | json null | `{porcentaje, importe}` o `{motivo, mensaje, fotos:[nombres]}` |
| resultado | string(10) | `ok|error` |
| error | string(255) null | texto en español |
| user_id | fk users nullOnDelete | quién la ejecutó (nunca null en la práctica; FR-035) |
| created_at / updated_at | dateTime | |

Índice: (`ml_reclamo_id`, `created_at`).

## ml_bot_configuracion (agrega)

| Campo | Tipo | Nota |
|---|---|---|
| reclamos_primer_contacto | boolean default false | interruptor |
| reclamos_primer_contacto_por | fk users nullOnDelete | |
| reclamos_primer_contacto_en | dateTime null | sólo reclamos abiertos después |
| reclamos_textos | json null | `{grupo: {flex?, mercado_envios?, cualquiera?}}`; lo vacío usa el de config |

## permisos (dato)

`mensajeria.reclamos.resolver` — "Resolver reclamos de Mercado Libre: aceptar devoluciones, reembolsos y revisar
devoluciones" (módulo `mensajeria`). No se asigna a roles (los administradores pasan por `esAdmin()`).

## Estados derivados (no se guardan)

Conversación en la bandeja (`EstadoBandeja`):

| estado | condición (en orden) |
|---|---|
| bloqueada (`reclamo`, `mediacion`, …) | `bloqueo_ml` no vacío |
| `resuelta` / `resuelta_bot` | `estado = resuelta` (con/sin `resuelta_por_bot`) |
| `respondio_bot` | `estado = respondida` y último mensaje del negocio `automatica` o enviado como automático |
| `respondida` | `estado = respondida` / `cerrada` |
| `bot_respondiendo` | pendiente con respuesta en camino |
| `para_responder` | pendiente sin respuesta en camino (motivo de la última sugerencia vigente) |

Reclamo en la bandeja: `para_responder` = `espera_a_pompei`; luego `espera_comprador`, `mediacion` (si no espera a
Pompei), `cerrado`.
