# Quickstart — validar la spec 134

## Automático

```bash
php artisan test tests/Feature/Reclamos
php artisan test tests/Feature/Mensajeria
```

Todo con `Http::fake` (un solo fake por test con propiedades mutables: los fakes se apilan). Nunca se llama a la API
real en tests.

## Local (navegador, base `contagram_vps_clon`)

1. `php artisan migrate`.
2. Cargar reclamos de prueba con un seeder local o `tinker` (no hay reclamos reales en local):
   uno `mediations`/`claim` con acción obligatoria que vence en 5 h, vinculado a una orden y su conversación; uno
   `returns` sin conversación; uno `cancel_purchase` cerrado.
3. Barra: el ícono de reclamos muestra 1 (sólo el obligatorio). El panel lo lista con la cuenta regresiva.
4. Bandeja: la conversación del reclamo muestra la ficha en lugar del aviso; `?reclamo={id del returns}` abre la ficha
   sin chat.
5. Pantalla Reclamos: lista 2 (sin la cancelación); "Me toca" deja 1; el filtro de tipo muestra la cancelación.
6. Venta del reclamo: insignia "Reclamo abierto" con enlace.
7. Responder: **sólo con `Http::fake` o con el modo sólo lectura activado** en local — nunca contra Mercado Libre real.

## Producción (después del deploy; sólo lectura)

1. `php artisan migrate --force`.
2. `php artisan mercadolibre:sincronizar-reclamos --inicial` → informa cuántos trajo (esperado: 2 abiertos al
   28/12/2026 + ~75 cerrados).
3. Verificar en base: reclamo 5643016430 con `espera_a_pompei = 1`, vinculado a la orden 1756 / conversación 181;
   5639812861 con `espera_a_pompei = 0`, sin conversación.
4. Comprobar que el schedule incluye `mercadolibre:sincronizar-reclamos` cada 10 minutos.
5. La primera respuesta real la manda el usuario desde la ficha (confirma el permiso de escritura).
