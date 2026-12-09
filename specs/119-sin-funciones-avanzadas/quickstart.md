# Quickstart: validar la remoción de Funciones Avanzadas

## Prerrequisitos

- Base local con `php artisan migrate` al día y usuario Admin (`CREDENCIALES_ACCESO.txt`).
- Línea base de tests de `main` guardada antes de empezar (ver research R9).

## 1. Migración

```bash
php artisan migrate
```

Esperado: la consola lista las funciones construidas que estaban apagadas (si hay); la tabla
`funciones_avanzadas` no existe; `ml_bot_configuracion.activo` existe con el valor que tenía el bot;
no hay permiso `configuracion.funciones`.

Reversión: `php artisan migrate:rollback --step=1` recrea la tabla; volver a `migrate`.

## 2. Configuración & Ajustes (US1)

- Abrir Configuración & Ajustes: no hay pestaña "Funciones Avanzadas"; se abre Depósitos; todas las
  pestañas visibles.
- `/configuracion/funciones` → 404.
- `/configuracion?tab=whatsapp` abre WhatsApp.
- Roles → el texto del módulo Configuración no menciona Funciones Avanzadas.

## 3. Facturación (US2)

- Con certificado activo: una venta B sin CAE muestra "Enviar a ARCA".
- Desactivar el certificado en local (o en un test): la acción desaparece.
- Compra con CAE de proveedor → queda el comprobante fiscal del proveedor.

## 4. Integraciones (US3)

- `php artisan mercadolibre:sincronizar-ordenes` con cuenta conectada (en local, sin llamar a la API
  real si no hay cuenta: debe responder "No hay ninguna cuenta de Mercado Libre conectada").
- Menú Ingresos muestra "Mercado Libre" y "Tiendanube"; sin conexión, la pantalla muestra el aviso.
- WhatsApp configurado: botón "Enviar por WhatsApp" y Mensajería → Seguimientos visibles. Vaciar
  `access_token` en local: desaparecen y `/seguimientos` → 404; `php artisan seguimientos:procesar`
  responde "WhatsApp no está configurado."

## 5. Bot (US4)

- Configuración → Mercado Libre → Bot: interruptor "Bot activo" apagado; prender, guardar (toast),
  recargar: sigue prendido. Volver a apagarlo.

## 6. Tests

```bash
php artisan test tests/Feature/Configuracion tests/Feature/Whatsapp tests/Feature/Seguimientos
php artisan test --filter="Arca|NotaCredito|Compra|MercadoLibre|Tiendanube|Bot"
php artisan test   # completa: comparar contra la línea base de main
grep -rn "FuncionAvanzada\|funciones_avanzadas\|funcion:whatsapp" app resources routes config tests database/seeders
```

Esperado: sin fallas nuevas; el `grep` final sólo encuentra la migración nueva y las migraciones
históricas.

## 7. Producción (post-deploy, sólo lectura)

- Login 200; Configuración sin la pestaña; menú Ingresos con ML y Tiendanube; botón WhatsApp visible
  en una venta; `schedule:list` con `seguimientos:procesar`; últimos logs de sincronización de ML/TN
  sin el mensaje "función desactivada".
