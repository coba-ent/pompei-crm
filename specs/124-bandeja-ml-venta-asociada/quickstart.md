# Quickstart — validar la spec 124

## Tests

```bash
php artisan test --filter=Mensajeria
php artisan test --filter=MercadoLibre
```

Cubren: recepción de pregunta nueva/repetida con respuesta (estado), post-venta con pack de carrito,
cursor de `actualizaciones` con mensaje de fecha vieja guardado tarde, `contexto` (pregunta vinculada /
sin vincular / post-venta con y sin venta / pack no sincronizado), `envio` con falla de ML, importación
idempotente y con `mark_as_read=false`, respuesta por ruta de agente, IA oculta con el bot apagado.

## Navegador (local)

1. `/mensajeria` con un usuario con `mensajeria.ver`: el ítem "Mensajes de Mercado Libre" está en el
   desplegable Mensajería.
2. Simular una notificación (`POST /webhooks/mercadolibre` con `Http::fake` o un registro creado por
   tinker): sin recargar, en ≤ 5 s aparece la conversación resaltada, un toast y el contador en el título.
3. Con una conversación abierta y texto escrito en la respuesta, insertar un mensaje nuevo: aparece al
   final del chat y el texto escrito sigue ahí.
4. "Ver venta" en una post-venta con venta: panel lateral con cliente, productos, cobros, factura, envío
   y "Abrir venta"; la sección de envío pasa de "Consultando…" al estado.
5. "Ver producto" en una pregunta: producto, precio, stock, link a la publicación, compras anteriores.
6. No aparece "Pedir sugerencia" con el bot apagado.

## Producción (sólo lectura, después del deploy y con OK del usuario)

1. `php artisan mensajeria:importar-historial --dias=30` y revisar el resumen.
2. Contar conversaciones pendientes contra preguntas sin responder en ML (hoy 0).
3. No contestar nada a compradores desde el CRM sin OK explícito.
