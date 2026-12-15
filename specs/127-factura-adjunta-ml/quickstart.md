# Quickstart: validación en local

**Requisitos**: worktree `contagram-fase2`, MySQL local, `php artisan migrate`, bot encendido en local.

> El local usa la cuenta real de Mercado Libre del clon: **no apretar enviar en el navegador**. El envío se
> prueba en los tests, con la API simulada.

1. **Tests**: `php artisan test tests/Feature/Bot tests/Feature/Mensajeria` y los de la bandeja de ML.
2. **Laboratorio**: `php artisan mensajeria:bot-examen` sigue en ≥ 95 % y 0 graves.
3. **Migración en MySQL**: subir, bajar y volver a subir; dos respuestas exitosas al mismo mensaje siguen rechazadas
   salvo que una sea posterior.
4. **Factura lista**: conversación de prueba sobre una orden con venta facturada; el mensaje "me pasás la factura"
   muestra la sugerencia con la factura. Abrirla en el visor y compararla con la de la venta.
5. **Usar y quitar**: la factura pasa al cuadro de respuesta y se puede quitar. Cambiar de conversación y volver:
   el borrador conserva texto y factura.
6. **No corresponde**: pedir "factura A" sobre una venta con B → aviso y sin adjunto.
7. **Posterior**: conversación respondida con gestión abierta, correr `mensajeria:bot-facturas` → aparece sola. Correrlo
   otra vez → no duplica.
8. **Fotos y archivos**: mensaje con foto, con PDF y con HEIC simulados; miniatura, ampliar, visor y descarga.
9. **Contraste**: factura y aviso con 4,5:1 o más, en 1920 y 420 px.
10. Borrar los datos de prueba y apagar el bot local.

**Salida a producción** (con OK explícito): deploy con migración; correr `mensajeria:bot-facturas` para las gestiones ya
abiertas y `mensajeria:importar-historial --dias=60` para completar los adjuntos viejos; que **el usuario** haga el primer envío real con una factura y confirme en Mercado Libre que llegó una sola
vez y con el PDF.
