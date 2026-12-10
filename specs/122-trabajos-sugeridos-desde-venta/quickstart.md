# Quickstart — Validación de la spec 122

## Local
```bash
php artisan migrate
npm run build
php artisan test tests/Feature/Planificaciones tests/Feature/Calendario
```
Tests nuevos: `TrabajosSugeridosTest`, `TrabajoVinculoProductoTest`, `VinculoTrabajosMauricioMigracionTest`.

## Navegador (Chrome DevTools, base local)
1. Configuración de datos: vincular en "Editar lista" dos trabajos a productos y a un técnico.
2. Venta con esos dos productos → detalle → **Nueva Planificación**: los dos trabajos tildados, "Tildados
   según la venta", Técnico precargado.
3. Sumar otra venta en "Ventas asociadas" → se agregan sus trabajos, no se quitan los anteriores.
4. Quitar un trabajo sugerido y guardar → no vuelve.
5. Editar la planificación guardada y sumar una venta → no se tilda nada.
6. Tipo Envío → nada sugerido.
7. **Nueva Venta**: cargar esos productos en el detalle → "Agendar instalación / envío" → tildados.
8. "Editar lista": vincular un producto ya usado por otro trabajo → toast con el nombre del otro.
9. Con la red cortada (DevTools → Offline) al abrir el alta: el formulario abre igual, sin error.
10. Consola sin errores; el modal "Editar lista" apilado no rompe el scroll del de planificación.

## Producción (cuando el usuario pida el deploy)
Backup → pull → `migrate --force` → `npm run build` → caches. Sólo lectura después:
`select count(*) from trabajos where producto_id is not null` (esperado 44) y cuántos con técnico.
