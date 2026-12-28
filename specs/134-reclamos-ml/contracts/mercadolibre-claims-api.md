# Contrato — API de reclamos de Mercado Libre (lo que usa la spec 134)

Base `https://api.mercadolibre.com`. Todas las llamadas pasan por `ClienteMercadoLibre` (token, reintentos, log en
`ml_operaciones_log`, kill-switch `modo_solo_lectura` para las escrituras).

## Lectura

| Llamada | Operación (log) | Uso |
|---|---|---|
| `GET /post-purchase/v1/claims/search?players.user_id={seller}&players.role=respondent&status=opened&limit=100&offset=N` | `reclamos_buscar` | abiertos |
| `GET …/claims/search?players.user_id={seller}&players.role=respondent&range=last_updated:after:{Y-m-d\TH:i:s.000-03:00}&sort=last_updated:desc&limit=100` | `reclamos_buscar` | cambios recientes |
| `GET …/claims/search?…&range=date_created:after:{hoy-90d}` | `reclamos_buscar` | carga inicial |
| `GET /post-purchase/v1/claims/{id}` | `reclamo_leer` | uno puntual (cierre) |
| `GET /post-purchase/v1/claims/{id}/detail` | `reclamo_detalle` | `action_responsible`, `due_date`, `title`, `description`, `problem` |
| `GET /post-purchase/v1/claims/{id}/affects-reputation` | `reclamo_reputacion` | `affects_reputation`, `has_incentive`, `due_date` |
| `GET /post-purchase/v1/claims/{id}/messages` | `reclamo_mensajes` | lista de mensajes (con `hash`) |
| `GET /post-purchase/v2/claims/{id}/returns` | `reclamo_devolucion` | `status`, `subtype` (sólo `returns`) |
| `GET /post-purchase/v1/claims/reasons/{reason_id}` | `reclamo_motivo` | `detail` legible (se guarda) |
| `GET /post-purchase/v1/claims/{id}/attachments/{filename}/download` | `reclamo_bajar_adjunto` | descarga (respuesta binaria) |

Campos usados del reclamo: `id, resource_id, resource, status, type, stage, reason_id, fulfilled, players[].role,
players[].user_id, players[].available_actions[].{action,mandatory,due_date}, resolution.{reason,date_created,
benefited,closed_by,applied_coverage}, date_created, last_updated`.

Errores conocidos: `pack_id` como filtro → 400; sólo paginación sin filtro → 400; `offset+limit ≥ 10000` → 400; fechas
de `range` sin milisegundos → 400.

## Escritura (sólo con una persona apretando Enviar)

| Llamada | Operación (log) | Cuerpo | Respuesta |
|---|---|---|---|
| `POST /post-purchase/v1/claims/{id}/attachments` | `reclamo_subir_adjunto` | multipart `file` | `{user_id, filename}` |
| `POST /post-purchase/v1/claims/{id}/actions/send-message` | `reclamo_enviar_mensaje` | `{"receiver_role": "complainant"\|"mediator", "message": "…", "attachments": ["filename", …]}` (sin `attachments` si no hay) | 201 |

Comprobado: con `message: ""` → 400 "Invalid message input" (28/12/2026). 403 se trata como "sin permiso de la
aplicación". Prohibido en este paso: `refund`, `allow_partial_refund`, `allow_return*`, `open_dispute`,
`send_potential_shipping`, `add_shipping_evidence`, `send_tracking_number`, `return_review`.

Fechas: ML devuelve `-04:00`; se guardan en UTC.
