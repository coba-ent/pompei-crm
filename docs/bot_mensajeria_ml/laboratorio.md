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

# Preguntas de publicaciones (spec 128) — 15/12/2026

`php artisan mensajeria:bot-preguntas --examen --cantidad=N --desde=N`. Busca la respuesta de preguntas reales ya
contestadas por Pompei, sin ver esa respuesta ni las posteriores, y la compara a mano. No envía ni guarda nada.

**Criterio (SC-002)**: 0 datos inventados y 90 % o más de los textos propuestos correctos, en al menos 60 preguntas
que no se hayan usado para ajustar. Los de stock y precio no puntúan: los datos de hoy no son los de aquel día.

| Lote | Preguntas | Con texto | Dato útil | Nada | Correctos | Qué se cambió después |
|---|---|---|---|---|---|---|
| 1 (ajuste) | 70 | 8 | 51 | 11 | 7 de 8 | pide contestar cuando el dato está; no negar lo que la fuente no niega |
| 1, repetido | 70 | 9 | 36 | 25 | 8 de 9 | — |
| 2 | 90 | 13 | 52 | 25 | 11 de 13: **no aprobó** | medidas de respuestas viejas sin texto; antes de decir "no", mirar los otros productos |
| 3 | 110 | 13 | 46 | 51 | 12 de 13 (7 de 8 sin stock ni precio) | nunca afirmar el costo del envío |
| **4** | **94** | **19** | **44** | **31** | **11 de 12 sin stock ni precio (92 %); 17 de 19 en total** | nombrar los productos por el título publicado |
| 4, repetido | 94 | 14 | 48 | 32 | 14 de 14 | versión final |

- **Resultado**: aprobado con el lote 4, con poco margen. Ningún dato inventado en 364 preguntas, pero sí errores de
  lectura: "cantidad de luces: 1" se tomó como que no alumbra de los dos lados.
- **Alcance**: propone un texto en 12 a 20 % de las preguntas, muestra un dato en la mitad y no encuentra nada en el
  resto. El límite es lo que dicen las publicaciones: no figuran la profundidad de algunos botiquines, hacia qué
  lado abre la puerta, el material de las correderas ni con qué inodoros es compatible cada repuesto.
- **Modelo**: `claude-sonnet-5.5` propuso casi lo mismo que `claude-haiku-5.5` (10 contra 9 de 70) a USD 0,016 por
  pregunta en lugar de 0,001. Queda Haiku.
- **Costo y tiempo**: USD 0,001 por pregunta, 5 a 6 s de media, 12 s la más lenta. Todo el examen costó unos USD 1,65,
  de los cuales 1,12 fueron la prueba con Sonnet.
- **Contradicciones de Pompei que aparecieron**: la distancia entre agujeros de un espejo (12 y 19 cm), la distancia
  entre conexiones de un mixer (13 a 18 y 20 a 22 cm), y los tarugos del botiquín (la publicación dice Fischer SX de 10;
  Pompei contesta "número 8").
- **Límites**: las corrigió la misma persona que ajustó el bot; la misma pregunta puede dar "respuesta" una vez y
  "dato útil" otra; el stock usado es el de la copia local. La medida real sale de `mensajeria:bot-informe --caso=pregunta`.

## Descripción de los productos parecidos — 20/12/2026

El mismo lote 4 (94 preguntas, ya usado antes: sirve para ver que nada empeore, no como nota nueva), con las
descripciones bajadas a `descripciones.jsonl` para no salir a la red.

| Corrida | Con texto | Dato útil | Nada |
|---|---|---|---|
| Antes (15/12, dos corridas) | 19 y 14 | 44 y 48 | 31 y 32 |
| Con el cambio, 1 | 16 | 47 | 31 |
| Con el cambio, 2 | 16 | 48 | 30 |

- Ningún texto propuesto cita la descripción de otro producto. Una vez la IA lo intentó (#7) y el sistema lo descartó.
- La pregunta que motivó el cambio (soporte del kit Arizona) pasó de "nada" a "dato útil" en 3 de 3 intentos.
- **Aporta poco en cantidad**: aparece como pista en 2 de 94 preguntas por corrida.
- **Límite**: el control mira las citas y los números. Si la IA usara esa descripción sin citarla y sin números, no se
  detectaría; en los 32 textos propuestos, revisados uno por uno, no se vio un dato equivocado por esa vía.
- Sigue la contradicción de los tarugos (la publicación dice SX de 10; Pompei contesta "número 8").
