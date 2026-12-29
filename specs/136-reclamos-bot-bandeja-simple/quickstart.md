# Quickstart: validar la spec 136

## 1. Preparar (local)

```bash
cd contagram-fase2
php artisan migrate
php artisan db:seed --class=PermisoSeeder   # crea mensajeria.reclamos.resolver
npm run build
```

Levantar MySQL y el servidor con opcache (ver memoria "entorno local liviano"); `modo_solo_lectura` encendido
mientras se prueba con datos reales de ML.

## 2. Tests

```bash
php artisan test tests/Feature/Mensajeria tests/Feature/Reclamos tests/Feature/Bot tests/Feature/MercadoLibre/ZonaEnvioTest.php
```

Esperado: todo verde, incluidos los existentes de specs 124–135 (los de filtros de la spec 129 se reescriben para
pestañas).

## 3. Bandeja en el navegador

1. Entrar a Mensajería: hay tres botones (Preguntas, Post-venta, Reclamos) con números; no existe "Filtros" ni
   Todas/Pendientes/Respondidas.
2. Cada pestaña: arriba "Para responder" con motivo; abajo lo demás. El buscador filtra dentro de la pestaña.
3. Abrir una conversación respondida por el bot: sin bloques del bot. Abrir una derivada: un solo recuadro.
4. Pestaña Reclamos: elegir uno → la ficha en el panel derecho, con "Lo que propone el bot".
5. Celular (390 px): botones arriba, lista → chat a pantalla completa.

## 4. Reclamos (con ML simulado en tests; en local sin escribir en ML)

- Prender "El bot hace el primer contacto" en Configuración → Bot de Mercado Libre (modal de confirmación).
- `php artisan mercadolibre:sincronizar-reclamos` con un reclamo nuevo simulado → mensaje del bot en la ficha.
- Las acciones de plata se prueban sólo con `Http::fake` (nunca contra un reclamo real en local ni en producción).

## 5. Producción (lo hace el usuario después del deploy)

1. En la aplicación de Mercado Libre (DevCenter → Mis aplicaciones → editar → Temas → Post Purchase): tildar
   `claims` y `claims_actions`. La callback es la misma de siempre.
2. Revisar/aprobar los textos del primer contacto y prender el interruptor.
3. Asignar el permiso "Resolver reclamos de Mercado Libre" a quien corresponda (los administradores ya lo tienen).
4. Verificación de sólo lectura: `mensajeria:bot-informe` y la lista de reclamos; nada de pruebas funcionales en
   producción.
