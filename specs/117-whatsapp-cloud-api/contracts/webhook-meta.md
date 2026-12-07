# Contrato: webhook de Meta → CRM (spec 117)

Ruta pública `webhooks/whatsapp` (nombre `webhooks.whatsapp`), sin `auth`, excluida de CSRF, con
`throttle:240,1`. Se acepta aunque la función `whatsapp` esté inactiva (no perder estados/entrantes).

## GET — verificación de suscripción

Query: `hub.mode=subscribe`, `hub.verify_token`, `hub.challenge` (PHP los recibe como `hub_mode`, `hub_verify_token`, `hub_challenge`).

- `hub_mode === 'subscribe'` y `hash_equals(verify_token_configurado, hub_verify_token)` → `200`,
  `Content-Type: text/plain`, cuerpo = `hub_challenge` tal cual.
- Cualquier otro caso → `403`.

## POST — eventos

Header `X-Hub-Signature-256: sha256=<hex>`. Validación: `hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), app_secret), header)`.
Sin `app_secret` o firma inválida → `403`, nada se procesa. Firma válida → se actualiza
`wa_configuracion.ultimo_webhook_en`, se procesa y se responde **siempre `200`** (errores por ítem se
loguean, no cortan).

Estructura: `{object:"whatsapp_business_account", entry:[{id:<waba_id>, changes:[{field, value}]}]}`.

### `field = "messages"` — `value.statuses[]`

```json
{ "id": "wamid.HBg…", "status": "sent|delivered|read|failed", "timestamp": "1765000000",
  "recipient_id": "5491155556666",
  "pricing": { "billable": true, "pricing_model": "PMP", "category": "utility", "type": "regular" },
  "errors": [ { "code": 131026, "title": "Message undeliverable", "message": "…", "error_data": { "details": "…" } } ] }
```

- Se busca `wa_mensajes.wamid = id`; si no existe → se ignora.
- Aplicación según la máquina de estados (data-model). `failed` guarda `error_codigo` y
  `error_mensaje` traducido (`TraductorErroresWhatsapp`, fallback `error_data.details` / `message`).
- `pricing` → `categoria_facturacion`, `facturable`.

### `field = "messages"` — `value.messages[]` (entrantes)

```json
{ "from": "5491155556666", "id": "wamid.…", "timestamp": "1765000000", "type": "text|image|document|audio|video|sticker|location|button|interactive|reaction|unsupported",
  "text": { "body": "Gracias!" }, "image": { "id": "…", "mime_type": "image/jpeg", "caption": "…" },
  "document": { "id": "…", "filename": "x.pdf", "mime_type": "application/pdf", "caption": "…" },
  "context": { "id": "wamid.<mensaje al que responde>" } }
```
con `value.contacts[] = [{ "profile": {"name": "Juan"}, "wa_id": "5491155556666", "user_id": "…" }]`.

- `firstOrCreate` por `wamid` (idempotente). `direccion=entrante`, `estado=recibido`, `telefono='+'.from`,
  `cuerpo` = `text.body` / `caption` / `button.text` / `interactive.*.title` / descripción del tipo,
  `media_id` + `media_mime` + `archivo_nombre` si hay archivo (no se descarga), `responde_a_wamid`,
  `meta_timestamp`, `cliente_id` por `ResolutorClientePorTelefono`; si `context.id` corresponde a un
  saliente con cliente y no se resolvió otro, se hereda ese `cliente_id`.

### `field = "message_template_status_update"`

`value = { event: "APPROVED|REJECTED|PAUSED|DISABLED|…", message_template_id, message_template_name, message_template_language, reason }`
→ actualiza `wa_plantillas` por `meta_id` (estado, `motivo_rechazo`). Si no existe localmente, se ignora
(la próxima sincronización la trae).

### `field = "template_category_update"`

`value = { message_template_id, new_category, previous_category, … }` → actualiza `categoria`.

### Otros `field`

Se ignoran con 200.
