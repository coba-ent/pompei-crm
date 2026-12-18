# Quickstart: validar la respuesta fuera de horario

Todo en local, con Mercado Libre simulado. Nunca probar en producción.

1. `php artisan migrate` y `php artisan test tests/Feature/Bot/FueraHorario` (casos de US1, US2 y US4 con
   `Carbon::setTestNow`, `Http::fake` y la cola en `sync`).
2. `php artisan test tests/Feature/Bot tests/Feature/Mensajeria` — nada de lo anterior se rompe (FR-014).
3. Navegador (servidor local con `HTTP_PROXY` a un puerto muerto para que nada salga):
   - Configuración → Mercado Libre → Bot: ver la tarjeta "Respuesta fuera de horario", cambiar una franja y el
     texto, ver la vista previa y guardar sin recargar (Toastr). Probar un texto con un teléfono (422).
   - Con una pregunta simulada respondida por el bot, ver en la bandeja la etiqueta "Respuesta automática fuera de
     horario", en escritorio y en celular.
4. `php artisan mensajeria:bot-informe` muestra la línea "Fuera de horario".
5. Producción, después del deploy y sólo lectura: la función queda apagada (modo prueba); a la semana, el informe
   dice cuántas habrían salido. Encenderla es decisión del usuario.
