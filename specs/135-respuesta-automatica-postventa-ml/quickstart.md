# Quickstart: spec 135

1. `php artisan migrate` (local, base contagram_vps_clon).
2. Tests: `php artisan test tests/Feature/Bot/Automatico tests/Feature/Bot/BotInformeTest.php tests/Feature/MercadoLibreBotConfiguracionTest.php tests/Feature/Bot/SugerenciasDeFacturaTest.php`.
3. Navegador (local, ML en modo sólo lectura): Configuración & Ajustes → Bot de Mercado Libre → tarjeta "Post-venta":
   prender el general (modal), prender y apagar un caso, ver el resultado del informe al lado, toasts, sin recargar.
4. Producción: subir apagado; verificar sólo lectura (columnas, interruptores apagados, schedule).
