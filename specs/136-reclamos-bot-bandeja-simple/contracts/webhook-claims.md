# Contrato: webhook de reclamos

`POST /webhooks/mercadolibre` (existente). Además de `questions` y `messages`, acepta `topic` ∈ {`claims`,
`claims_actions`}:

```json
{"resource": "/post-purchase/v1/claims/5643016430", "user_id": 209860206, "topic": "claims",
 "application_id": 123, "attempts": 1, "sent": "…", "received": "…"}
```

- `application_id` distinto → 401 (como hoy).
- `user_id` distinto de la cuenta conectada → 200 sin procesar.
- Se audita en `ml_operaciones_log` (`webhook_recibido`) y se encola `ReleerReclamoMercadoLibre(claimId)`; respuesta 200.
- `claimId` = último número del `resource`; si no hay → 200 sin procesar.
- El job: `SincronizadorReclamos::releerPorId(claimId)` → GET /post-purchase/v1/claims/{id} → `procesar` (crea si es
  nuevo, lee detalle y mensajes, recalcula "espera a Pompei", dispara primer contacto). Varias notificaciones del mismo
  reclamo en 30 s se agrupan (`ShouldBeUnique` por claimId, 30 s).
