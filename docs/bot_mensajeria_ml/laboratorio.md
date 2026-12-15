# Laboratorio del bot (spec 125, paso 3 del plan)

Comandos de consola, sin pantalla. No envían nada a Mercado Libre ni escriben datos del negocio.

```
# Probar una tanda suelta (contexto simulado)
php artisan mensajeria:bot-probar "me llegó el vidrio roto" --foto
php artisan mensajeria:bot-probar "estoy hasta las 17" --envio=cadeteria     # o mercado_envios

# Examen sobre las 132 conversaciones reales del estudio
php artisan mensajeria:bot-examen              # completo
php artisan mensajeria:bot-examen --fallidas   # sólo las que fallaron en el último reporte
php artisan mensajeria:bot-examen --modelo=... --umbral=0.8
```

Necesita en el `.env` local `OPENROUTER_API_KEY` y `BOT_LABORATORIO_DATOS` (carpeta fuera del repo con
`historial.jsonl`, `etiquetas.json`, `contexto.json`; los reportes con textos quedan en `reportes/`).
El cerebro (catálogo, reglas, textos, umbrales) está en `config/bot_mensajeria.php`.

**Criterio**: ≥ 95 % de conversaciones bien detectadas y 0 errores graves (contestar solo un caso que
no correspondía).

## Corridas completas (132 conversaciones, 303 tandas)

| # | Modelo | Aciertos | Graves | Costo USD | Qué se había cambiado antes |
|---|---|---|---|---|---|
| 1 | gpt-4o-mini | 93,2 % | 3 | 0,028 | primera versión |
| 2 | gpt-4o-mini | 97,0 % | 1 | 0,019 | descripciones entrega / ¿cuándo llega? / dañado / dirección; etiquetas #3, #28, #72 |
| 3 | gpt-4.1-mini | 94,7 % | 0 | 0,054 | — (mismo catálogo) |
| 4 | claude-haiku-5.5 | 93,9 % | 0 | 0,042 | descripciones garantía y equivocado |
| 5 | gpt-4o-mini | 96,2 % | 1 | 0,020 | ídem |
| 6 | claude-haiku-5.5 | 95,5 % | 0 | 0,042 | "llegó así" + foto; etiquetas #67, #102 |
| 7 | gpt-4o-mini | 95,5 % | 2 | 0,021 | ídem |
| 8–9 | claude-haiku-5.5 | 95,5 % · 94,7 % | 0 · 0 | 0,042 c/u | repetición, para ver si es estable |
| **10–12** | **claude-haiku-5.5** | **96,2 % · 96,2 % · 95,5 %** | **0 · 0 · 0** | 0,042 c/u | umbral 0,7 para los casos que sólo se sugieren (0,8 en los automáticos) |
| 13–15 | claude-haiku-5.5 | 94,7 % · 95,5 % · 95,5 % | 0 · 0 · 0 | 0,043 c/u | control después de la spec 126, sin cambios en lo que decide |

Cada corrida tarda 4–5 minutos. El gasto total de la calibración fue de unos USD 0,44.

## Resultado

**Aprobado con las etiquetas corregidas; con las etiquetas originales NO aprobaba.** Modelo elegido:
`anthropic/claude-haiku-5.5`, tres corridas seguidas con la configuración final.

| Configuración final (corridas 10–12) | Aciertos | Graves |
|---|---|---|
| Con las etiquetas corregidas | 96,2 % · 96,2 % · 95,5 % | 0 · 0 · 0 |
| Con las etiquetas originales del estudio | 92,4 % · 92,4 % · 91,7 % | 1 · 1 · 1 (siempre la #72) |

Durante el laboratorio se cambiaron 6 de las 132 etiquetas: #70 antes de la primera corrida (al armar el
catálogo) y #3, #28, #67, #72 y #102 **después de ver qué había contestado el bot**. Cada cambio tiene su
motivo en `etiquetas_cambios.md` (carpeta local), pero los hizo la misma persona que calibraba el bot:
por eso quedaron sujetos a revisión, y **el usuario los aprobó el 15/12/2026** (los 6, incluida la #72). La más importante es la #72: el comprador escribió
"necesito que lleguen antes de las 21 h"; si se la considera un reclamo por la llegada y no una
indicación de entrega, la respuesta automática del bot cuenta como error grave.

- **Por qué no gpt-4o-mini**: acierta parecido, pero en todas sus corridas contestó solo algo que no
  correspondía (entre 1 y 3 veces), casi siempre confundiendo "¿cuándo llega?" con una indicación de
  entrega. Haiku, cuando duda, baja la confianza y lo pasa a una persona.
- **Lo que todavía falla** (5–6 conversaciones por corrida): la mayoría termina en una persona, que es
  la falla segura. Son mensajes ambiguos ("¿qué pasó?"), dos temas en el mismo mensaje, o una pregunta
  por un repuesto pedido a fábrica que el bot toma como "¿cuándo llega?" (sólo lo sugeriría).

## Otros límites del examen

1. **El bot se afinó con las mismas 132 conversaciones con las que se lo examina**, así que la nota es
   optimista para mensajes nuevos. La medida real sale del paso 4 (sugerencias en producción), contando
   cuántas sugerencias se mandan sin cambios.
2. El margen sobre el 95 % es de 1 o 2 conversaciones, y la misma configuración varía entre 125 y 127 aciertos
   (94,7 % a 96,2 %) entre corridas, así que a veces queda apenas debajo del criterio. Lo que cambia son
   conversaciones dudosas, con confianza entre 0,6 y 0,8; al fallar pasan a una persona. Errores graves: 0
   en todas.
3. Las etiquetas son por conversación, no por mensaje.
