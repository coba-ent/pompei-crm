# Quickstart: validar Seguimientos por WhatsApp (spec 118)

## Prerrequisitos

- Local con la función `whatsapp` activa, integración `conectada` y la línea de prueba configurada
  (spec 117). **Envíos reales sólo al número del usuario** (+54 9 249 401-5745); nunca a clientes reales.
- Plantillas `crm_seguimiento_presupuesto` y `crm_recordatorio_recambio` creadas desde Configuración →
  WhatsApp, aprobadas por Meta y asignadas a sus usos.
- Para las pruebas automáticas no hace falta Meta: `Http::fake()` y `Carbon::setTestNow()`.

## Tests automáticos

```bash
php artisan test tests/Unit/Seguimientos tests/Feature/Seguimientos tests/Feature/Whatsapp
```

Deben cubrir (ver contratos en [contracts/endpoints-crm.md](contracts/endpoints-crm.md)):

1. Programar desde presupuesto: 48 h / 72 h / 7 d / fecha; segundo programado → 409; presupuesto con
   venta → 422.
2. `seguimientos:procesar` envía el vencido con el PDF (payload exacto a Meta, uso
   `seguimiento_presupuesto`) y deja `wa_mensajes.origen_tipo = presupuesto`.
3. Convertir / rechazar / aceptar / eliminar el presupuesto antes de la hora → cancelado y sin llamada a
   Meta, aunque el observer no haya corrido (verificación al enviar).
4. Dos corridas simultáneas / "Enviar ahora" + comando → un solo POST a `/messages`.
5. Ventana horaria y tope diario (con `setTestNow` en hora de Argentina).
6. Regla: sólo presupuestos creados después de activarla, importe mínimo, sin duplicar el del botón,
   desactivar cancela sólo los de origen `regla`.
7. Recambio: venta nueva → programado a +intervalo 10:00 AR; segunda compra reprograma; venta eliminada
   recalcula; quitar cliente excluye; "incluir anteriores" separa vencidos; tras enviar se programa el
   siguiente.
8. Webhook: 131050 marca al cliente y cancela sus programados; 131049 deja motivo `limite_marketing`;
   entrante dentro de 7 días marca `Respondido`.
9. Cliente sin teléfono → `omitido` (sin llamada a Meta); reintentar con teléfono crea uno nuevo
   vinculado.

## Validación manual (local, navegador)

1. Presupuesto de un cliente de prueba con el número del usuario → "Programar seguimiento" → "Fecha"
   dentro de 2 minutos → esperar `php artisan schedule:work` (o correr `seguimientos:procesar`) → llega
   el WhatsApp con el PDF; la pantalla Seguimientos lo muestra *Enviado*.
2. Programar otro y convertir el presupuesto en venta → la tarjeta del presupuesto y la pantalla lo
   muestran *Cancelado — el presupuesto pasó a venta*.
3. Responder el WhatsApp desde el celular → *(con la línea de prueba los webhooks van a otra app: este
   paso sólo se valida con la línea propia de Pompei o con un evento de webhook simulado firmado.)*
4. Marcar un producto con recambio, cargar una venta a ese cliente de prueba, verificar el recordatorio
   programado en la pestaña Recambio.
5. Comprobar en la pantalla: filtros, KPIs, colvis/colReorder/stateSave, acciones sin recargar, Toastr.
