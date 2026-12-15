# Quickstart: validación en local

**Requisitos**: worktree `contagram-fase2`, MySQL local, `OPENROUTER_API_KEY` en `.env`, `php artisan migrate`
y `php artisan queue:work` si `QUEUE_CONNECTION=database`.

> El local comparte la cuenta real de Mercado Libre del clon: **no enviar respuestas reales**. La prueba de
> envío se hace en los tests, con la API simulada.

1. **Tests**: `php artisan test tests/Feature/Bot tests/Feature/Mensajeria` más los de ML de la bandeja.
2. **Laboratorio sin cambios**: `php artisan mensajeria:bot-examen` sigue en ≥ 95 % y 0 graves.
3. **Encender**: Configuración → Bot de Mercado Libre. Con la clave vacía, no deja. Con clave, guarda.
4. **Sugerencia**: crear por tinker un mensaje de comprador inventado en una conversación post-venta de
   prueba y encolar la evaluación. La bandeja abierta muestra "Pide factura" sola; recargar la página y
   comprobar que sigue ahí.
5. **Ráfaga**: cuatro mensajes en un minuto → una sola sugerencia.
6. **Gestión**: filtro "Con gestión pendiente", ícono en el listado de ventas, aviso en el detalle; marcar
   resuelta y reabrir.
7. **No corresponde**: desaparecen la sugerencia y su gestión.
8. **Informe**: `php artisan mensajeria:bot-informe`, con y sin `--detalle`.
9. **Apagar**: la bandeja no muestra nada del bot; las gestiones abiertas siguen.
10. Borrar los datos de prueba creados en los pasos 4 a 7 (la base local es compartida con otra sesión).

**Salida a producción** (aparte, con OK explícito): cargar `OPENROUTER_API_KEY` en el servidor, desplegar con
el bot **apagado**, comprobar que la bandeja sigue igual, y encenderlo cuando el usuario lo indique. A las 2
y 4 semanas, correr el informe.
