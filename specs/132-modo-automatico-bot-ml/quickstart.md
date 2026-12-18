# Quickstart — Spec 132

## Tests

```bash
php artisan test tests/Feature/Bot tests/Feature/Mensajeria tests/Feature/MercadoLibreBotConfiguracionTest.php
```

Escenarios clave (todos con ML y la IA simulados):

1. Modo Automático + pedido de factura → un `POST` de mensaje a ML, sugerencia `automatica = enviada`, mensaje
   `automatica = true`, respuesta sin usuario, gestión "Factura pedida" abierta.
2. Modo Automático + pregunta con respuesta encontrada → `GET /questions/{id}` UNANSWERED y un `POST /answers`.
3. Modo Sugerencias, mismo caso → ningún envío; sugerencia sin `automatica`.
4. Cada exclusión de US3 → ningún envío y el motivo anotado.
5. Cambiar a Sugerencias con un trabajo en cola → al correrlo, `no_hizo_falta` y nada enviado.
6. Informe → línea de automáticas y `ultimo_informe` guardado.

## Navegador (local, salida a internet cortada)

1. Servidor con opcache en `127.0.0.1:8029` desde `public/` con `HTTP_PROXY` a un puerto muerto; login admin.
2. Configuración → Bot de Mercado Libre: selector con el modo actual, lista de lo que sale solo, "cambiado por".
3. Elegir Automático → modal con la lista y el estado del informe (probar sin informe y con uno que no cumple);
   confirmar → Toastr; volver a Sugerencias sin modal.
4. Tarjeta de fuera de horario sin interruptor.
5. Bandeja: etiqueta "Respuesta automática del bot". Escritorio, celular y modo oscuro; sin errores de consola.
6. Dejar el modo como estaba, cerrar páginas y el servidor.

## Producción (sólo con OK del usuario)

Desplegar deja el modo como estaba (encendido = Sugerencias). Activar Automático lo hace el usuario o con su OK
explícito.
