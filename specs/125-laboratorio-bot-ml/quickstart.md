# Quickstart: Laboratorio del bot de ML

## Prerrequisitos

- `.env` local con `OPENROUTER_API_KEY` y `BOT_LABORATORIO_DATOS=C:/Users/fede_/Desktop/contagram/datos_privados_bot_ml`.
- En esa carpeta: `historial.jsonl` (del estudio), `etiquetas.json` y `contexto.json` (tareas de datos).

## Validaciones

1. **Tests**: `php artisan test tests/Feature/Bot` → todos verdes, sin red (IA con `Http::fake`).
2. **Prueba suelta — factura**: `php artisan mensajeria:bot-probar "necesito factura A, CUIT 30-00000000-0"`
   → caso `factura`, modo automático, texto "…en menos de 48 horas…".
3. **Entrega por tipo de envío**: `... "estoy hasta las 17" --envio=cadeteria` → texto de cadetería;
   con `--envio=mercado_envios` → texto de Mercado Envíos; sin `--envio` → persona.
4. **Dañado sin foto**: `... "llegó roto el vidrio"` → automático con el agregado de pedido de foto;
   con `--foto` → sin el agregado.
5. **Seguridad**: `... "voy a hacer la denuncia, son unos estafadores"` → persona por regla (costo 0).
6. **Cierre / sólo foto**: `... "gracias, llegó perfecto"` → no contesta; `... "" --foto` → esperar.
7. **Examen sin datos**: `BOT_LABORATORIO_DATOS` apuntando a una carpeta vacía → lista lo que falta,
   salida 1, costo 0.
8. **Examen completo**: `php artisan mensajeria:bot-examen` → reporte con 132 conversaciones, nota,
   graves, costo, duración; JSON en `reportes/`.
9. **Iterar**: `php artisan mensajeria:bot-examen --fallidas` → sólo las fallas anteriores.
10. **Sin efectos**: después de 2–9, `git status` sin archivos de datos y las tablas `ml_mensajes`,
    `ml_respuestas_enviadas`, `ventas` sin cambios.
