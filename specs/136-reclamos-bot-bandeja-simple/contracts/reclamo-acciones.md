# Contrato: acciones sobre un reclamo

Todas: `permiso:mensajeria.reclamos.resolver` (además de `mensajeria.ver`), AJAX, JSON. 403 sin permiso; 404 reclamo
inexistente; 409 `{"message": "…"}` si la acción ya no está disponible, hay otra en curso o el reclamo se cerró; 422
validación; 502 `{"message": "Mercado Libre respondió: …"}` si ML falla. Éxito 200 `{"ok": true, "ficha": {…}}`.

| Método y ruta | Cuerpo | Requiere en `acciones` | Llamada a ML |
|---|---|---|---|
| POST /mensajeria/reclamos/{id}/acciones/aceptar_devolucion | — | `allow_return` o `allow_return_label` | POST /post-purchase/v1/claims/{claim}/expected-resolutions/allow-return |
| GET /mensajeria/reclamos/{id}/ofertas-reembolso | — | `allow_partial_refund` | GET …/partial-refund/available-offers → `{ofertas:[{porcentaje, importe}], recomendado, minimo, moneda}` (sin el 100) |
| POST /mensajeria/reclamos/{id}/acciones/reembolso_parcial | `porcentaje` (numérico, en la lista de ofertas vigente) | `allow_partial_refund` | POST …/expected-resolutions/partial-refund `{"percentage": N}` |
| POST /mensajeria/reclamos/{id}/acciones/devolver_dinero | `confirmo` = 1 | `refund` | POST …/expected-resolutions/refund |
| GET /mensajeria/reclamos/{id}/motivos-revision | — | `return_review_fail` | GET /post-purchase/v1/returns/reasons?flow=seller_return_failed&claim_id= |
| POST /mensajeria/reclamos/{id}/acciones/revision_ok | — | `return_review_ok` | GET /post-purchase/v2/claims/{claim}/returns → POST /post-purchase/v1/returns/{return}/return-review `{}` |
| POST /mensajeria/reclamos/{id}/acciones/revision_falla | `motivo` (id de la lista), `mensaje` (1–2000), `fotos[]` (≤5, jpg/png ≤5 MB; ≥1 si motivo SRF2 o SRF4) | `return_review_fail` | sube fotos a POST /post-purchase/v1/claims/{claim}/returns/attachments, luego return-review `[{reason, message, attachments}]` |

Secuencia del servidor: candado `ml:reclamo:accion:{id}` (60 s) → `releer` → verificar acción → llamar → guardar
`ml_reclamo_acciones` (ok o error) → `releer` → devolver ficha. Si falla una foto, no se manda la revisión.

## Ficha (GET /mensajeria/reclamos/{id}) — agrega

```json
{
  "grupo": "danado", "zona": {"clave": "flex", "texto": "Don Bosco · Flex"},
  "primer_contacto": {"estado": "enviado", "en": "…", "motivo": null},
  "propuesta": {"texto": "El bot propone ofrecer un reembolso parcial o aceptar la devolución.",
                "acciones": [{"accion": "reembolso_parcial", "etiqueta": "Ofrecer reembolso parcial"},
                             {"accion": "aceptar_devolucion", "etiqueta": "Aceptar la devolución"}]},
  "puede_resolver": true,
  "acciones_hechas": [{"accion": "aceptar_devolucion", "por": "Tania", "en": "…", "resultado": "ok"}]
}
```
