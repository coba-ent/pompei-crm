# Quickstart / validación: spec 117 — WhatsApp

## Prerrequisitos

- Local: XAMPP + `php artisan serve`, `npm run build`, migraciones corridas.
- Para el circuito real: una app de Meta con el **número de prueba** que Meta asigna (WhatsApp → API
  Setup) y 1–5 teléfonos propios autorizados como destinatarios. **No** usar el número real del
  negocio para pruebas sin OK explícito.
- El webhook **no** llega a local (Meta exige HTTPS público): en local se simula con eventos firmados.

## Tests automáticos

```bash
php artisan test tests/Unit/Whatsapp tests/Feature/Whatsapp
php artisan test --filter=Pdf   # el generador común no cambió los PDFs existentes
```

Cubren: normalizador (casos de R9), GET de verificación (token ok / mal), firma (ok / inválida / sin
secret), estados (orden normal, desorden, duplicado, failed tras delivered), entrantes (idempotencia,
reconocimiento de cliente único / ambiguo), envío (payload exacto con `Http::fake`, rechazo de Meta
→ `fallido`, timeout, lock de doble envío, 422 sin uso listo, permisos por tipo), configuración
(credenciales enmascaradas, vacío conserva, nunca en JSON), asignación de usos (rechazos), caída por
código 190 y alerta de Monitoreo.

## Validación manual (local)

1. Configuración & Ajustes → Funciones Avanzadas → activar **WhatsApp** → aparece la pestaña.
2. Cargar Phone Number ID, WABA ID, App ID, App Secret y token (del número de prueba) → Guardar →
   **Probar conexión**: se ven número, nombre, estado, calidad y límite; estado "Conectada". Recargar:
   App Secret y token enmascarados.
3. Token inválido → Probar → "Caída" con motivo; aparece la alerta en la campanita. Restaurar → desaparece.
4. **Sincronizar plantillas** → aparece `hello_world` (aprobada, sin DOCUMENT). **Crear plantilla
   sugerida** para Presupuesto → "En revisión" → sincronizar más tarde hasta "Aprobada".
5. Asignar la plantilla al uso "Envío de Presupuesto" con sus 4 variables → "Listo".
6. Presupuestos → menú de fila → **Enviar por WhatsApp**: teléfono normalizado, vista previa con datos
   reales, sin envíos anteriores. Elegir/escribir un número autorizado → Enviar → toast de éxito → el PDF
   llega al teléfono. Reabrir el modal: aparece el envío.
7. Simular webhook firmado (script en `tests/Feature/Whatsapp` helpers o `curl` con HMAC del App Secret)
   con `delivered` y luego `read` → el historial muestra "Leído". Repetir `delivered` → sigue "Leído".
8. Simular un mensaje entrante de ese número → queda en `wa_mensajes` (`direccion = entrante`) con el
   cliente asociado (verificar en la base: no hay pantalla de entrantes en esta spec).
9. Ventas → mismo flujo desde el menú de fila y desde el detalle.
10. Usuario sin Admin: no accede a la configuración; con `ventas.ver` sí puede enviar.

## Producción (post-deploy, sólo lectura salvo OK)

- Migración crea las tablas y la función `whatsapp` **inactiva**: nada cambia hasta que el negocio la
  active y cargue sus credenciales.
- En Meta: URL de callback `https://pompeisanitarioscontable.cloud/webhooks/whatsapp`, verify token de la
  pantalla, campos `messages`, `message_template_status_update`, `template_category_update`.
