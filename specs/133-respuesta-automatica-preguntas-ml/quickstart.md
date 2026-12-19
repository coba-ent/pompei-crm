# Quickstart — Spec 133

1. `php artisan migrate` (local `contagram_vps_clon`). Comprobar `preguntas_automaticas = 0`.
2. Tests: `php artisan test tests/Feature/Bot/Automatico tests/Feature/MercadoLibreBotConfiguracionTest.php
   tests/Feature/Bot/FueraHorario tests/Feature/Bot/BotInformeTest.php` — todo verde, Mercado Libre e IA
   simulados (`Http::preventStrayRequests`).
3. Escenarios que deben cubrir los tests:
   - prendido + respuesta encontrada + UNANSWERED → un POST de respuesta, `automatica = enviada`, mensaje con
     `automatica = true`;
   - apagado / bot apagado / no encontrada / pedida a mano / anterior al prendido / ya respondida en ML / resuelta /
     tope / ML falla → ningún POST de respuesta y motivo anotado;
   - fuera de horario + encontrada → sale la respuesta, la 131 no programa;
   - post-venta con caso automático → no sale.
4. Navegador local (servidor con opcache desde `public/`): tarjeta de preguntas con interruptor, modal al prender
   (sin informe → advertencia), Toastr, apagar sin modal, "Cambiado por…", aviso con bot apagado; escritorio,
   390×844 y modo oscuro; consola sin errores. Dejar el interruptor apagado.
5. `npm run build`.
