# Quickstart

Requisitos: base local, `OPENROUTER_API_KEY` en `.env`, `BOT_LABORATORIO_DATOS` con `historial.jsonl` y
`publicaciones.jsonl`.

1. `php vendor/bin/phpunit tests/Feature/Bot tests/Feature/Mensajeria` → verde.
2. `php artisan mensajeria:bot-preguntas --item=MLA1377665386 --pregunta="¿qué medidas tiene?"` → respuesta con
   20 x 30 x 80 y fuente Publicación.
3. Ídem con `"¿tienen una más baja, con 3 cajones?"` → dato útil: la de 30 x 30 x 60 y su stock, sin texto.
4. Ídem con `"¿cuándo entra?"` → sin texto propuesto y ninguna fecha.
5. `php artisan mensajeria:bot-preguntas --examen` → reporte; criterio en SC-002.
6. Navegador, con Mercado Libre simulado: los tres resultados en la bandeja, usar, descartar, pedir a mano; una
   conversación post-venta sigue igual. **No apretar enviar** sin simulación.
