# Contratos — Spec 124

Todas las rutas bajo `auth` + `permiso:mensajeria.ver` (salvo `responder`, que sigue con
`mensajeria.responder`, y el webhook, que es público como hasta ahora).

## `POST /webhooks/mercadolibre` (reactivado)

Cuerpo original de spec 032 descomentado: valida `application_id` contra `client_id` (401 si no
coincide), audita el payload, procesa con `RecepcionMensajeMercadoLibre::procesar()` y sólo despacha
sugerencias si el bot está activo. Siempre responde rápido `{"ok": true}`.

## `GET /mensajeria/actualizaciones?desde={ISO}` (cambia)

- `desde` se interpreta como momento de guardado en el CRM. El servidor resta 2 s de solapamiento.
- Respuesta:

```json
{
  "ok": true,
  "ahora": "2026-12-14T15:00:05.000000Z",
  "pendientes": 3,
  "conversaciones": [{"id": 12, "estado": "pendiente", "comprador": "JUANPEREZ", "ultimo_mensaje_en": "..."}],
  "mensajes": [{"id": 88, "ml_conversacion_id": 12, "origen": "comprador", "texto": "...", "enviado_en": "..."}],
  "sugerencias": []
}
```

- `conversaciones`: cambiadas (`updated_at > desde`). `mensajes`: guardados (`created_at > desde`).
- Adjuntos: no hay columna; la recepción agrega al texto " [Adjunto: ver en Mercado Libre]" cuando el
  mensaje trae `message_attachments`/`attachments` no vacíos.
- `pendientes`: total de conversaciones en estado `pendiente` (para el título de la pestaña).
- Sin `desde`: no devuelve listas, sólo `ahora` y `pendientes` (primera carga).

## `GET /mensajeria/{conversacion}/contexto` (nuevo)

Pregunta:

```json
{
  "ok": true,
  "tipo": "pregunta",
  "publicacion": {"ml_item_id": "MLA123", "url": "https://articulo.mercadolibre.com.ar/MLA-123", "titulo": "...",
                  "precio_publicado": 10000.0, "tipo": "Clásica", "logistica": "Full", "vinculada": true},
  "producto": {"id": 5, "nombre": "...", "codigo": "...", "precio_venta": 9500.0, "stock_total": 4.0},
  "compras_anteriores": [{"fecha": "2026-10-01", "ml_order_id": "2000...", "total": 15000.0, "venta_id": 321, "venta_url": "/ventas/321"}]
}
```

Post-venta:

```json
{
  "ok": true,
  "tipo": "post_venta",
  "pack_id": "2000...",
  "sincronizada": true,
  "ordenes": [{
    "ml_order_id": "2000...", "estado_ml": "paid", "fecha": "2026-12-10T12:00:00Z", "total": 15000.0,
    "en_mediacion": false, "alerta_fraude": false, "comprador": "Juan Pérez (JUANPEREZ)",
    "items": [{"descripcion": "...", "cantidad": 1, "precio_unitario": 15000.0, "subtotal": 15000.0}],
    "venta": null | {
      "id": 321, "url": "/ventas/321", "comprobante": "B 0003-00001234", "fecha": "2026-12-10", "vendedor": "Tania",
      "cliente": {"nombre": "...", "documento": "DNI 30111222", "telefono": "...", "email": "..."},
      "items": [{"descripcion": "...", "cantidad": 1, "precio_unitario": 15000.0, "subtotal": 15000.0}],
      "total": 15000.0, "cobrado": 15000.0, "saldo": 0.0, "estado_cobro": "Cobrada",
      "comprobante_fiscal": {"tipo": "Factura B", "numero": "0003-00001234", "estado_arca": "Autorizado"} | null,
      "remitos": [{"numero": "...", "fecha": "...", "transportista": "..."}]
    },
    "envio_id": 4400000000 | null
  }]
}
```

- `sincronizada=false` y `ordenes=[]` cuando ninguna orden del pack está en el CRM (FR-010).
- Efecto lateral: si la conversación no tenía `ml_orden_id` y ahora se encuentra, se vincula.

## `GET /mensajeria/{conversacion}/envio` (nuevo)

```json
{"ok": true, "envios": [{"ml_order_id": "2000...", "envio_id": 4400000000, "estado": "Enviado",
  "subestado": "En camino", "seguimiento": "ABC123", "logistica": "Colecta", "fecha_entregado": null}]}
```

Si la consulta a ML falla para un envío: `{"envio_id": ..., "error": "No se pudo consultar el estado del envío en Mercado Libre"}`
dentro de la lista (200 igual). Sin envíos: `{"ok": true, "envios": []}`.

## Comando `php artisan mensajeria:importar-historial {--dias=30}`

Salida: `Preguntas: X conversaciones / Y mensajes nuevos. Post-venta: X / Y. Consultas fallidas: Z.`
Código de salida 0 aunque haya fallas parciales; 1 si no hay cuenta de ML conectada.
