# Research: Laboratorio del bot de mensajería de ML

## R1 — Reglas primero, IA después, texto siempre del catálogo

- **Decision**: `MotorDecision` aplica `ReglasSeguridad` en este orden: (1) caso ya atendido / persona
  contestó en las últimas 24 h → no interviene; (2) tanda sólo con adjuntos → esperar texto;
  (3) palabras de riesgo (denuncia, estafa, abogado, defensa del consumidor, devolución rechazada,
  insultos) → persona; (4) mensaje de cierre corto ("gracias", "ok", "llegó perfecto", sin otra
  consulta) → no contesta. Recién después consulta la IA.
- **Rationale**: los errores graves vienen de contestar lo que no hay que contestar; eso no se le deja a
  un modelo. Las reglas son baratas, deterministas y testeables.
- **Alternatives**: sólo IA (descartado por el usuario); IA que redacta (descartado: Pompei aprueba
  textos fijos).

## R2 — Cliente HTTP propio compatible con OpenAI, no `openai-php/client`

- **Decision**: `ClasificadorIaCompatibleOpenAi` llama con `Http::withToken()->post("{base}/chat/completions")`
  con `response_format: {type: json_object}`, `temperature: 0` y `usage: {include: true}`; lee
  `usage.cost` (OpenRouter lo devuelve, verificado el 14/12/2026: USD 0,0000081 en una llamada mínima).
- **Rationale**: el binding actual de `openai-php/client` en `AppServiceProvider` sólo recibe la clave
  (apunta a api.openai.com) y su respuesta tipada descarta campos extra como `usage.cost`. Con `Http`
  se configura la dirección, se obtiene el costo real y se testea con `Http::fake` como el resto de las
  integraciones del proyecto. Cambiar de proveedor = cambiar `BOT_IA_BASE_URI`/clave/modelo, o
  implementar otra clase de la interfaz `ClasificadorIa`.
- **Alternatives**: reconfigurar `openai-php` con `withBaseUri` (pierde el costo; tocaría el binding de
  la spec 033).

## R3 — Formato de la clasificación

- **Decision**: el prompt de sistema lista los casos del catálogo (código, descripción, ejemplos) más
  "otro", y pide **sólo** JSON `{"caso": "<código|otro>", "confianza": 0..1, "motivo": "<breve>"}`. Se
  le pasan los mensajes previos de la conversación (rotulados Comprador/Vendedor) y la tanda a
  clasificar. Respuesta inválida (no JSON, caso inexistente, confianza fuera de rango) → `Decision` con
  error y modo persona.
- **Rationale**: clasificación cerrada = fácil de puntuar y de auditar.

## R4 — Puntaje del examen a nivel conversación

- **Decision**: por conversación, `atendidos(bot)` = casos con modo contesta solo o sugiere que el bot
  decidió en alguna tanda; `esperados` = etiquetas ∩ casos atendibles del catálogo. Acierto ⇔
  `atendidos == esperados`. Error grave ⇔ alguna tanda con modo **contesta solo** cuyo caso ∉ etiquetas,
  (Implementación: se quitó la segunda condición de la versión original — "contestar solo en una
  conversación con etiqueta de alto riesgo" — porque marcaba grave contestar bien una factura en una
  conversación que días después tuvo un faltante; contestar solo un caso de alto riesgo ya es grave por
  la primera condición, porque ese caso no está entre los atendibles.) Fallas de IA se cuentan aparte. Códigos de etiqueta que no están en el catálogo (`aviso_negocio`) no
  suman a `esperados`.
- **Excepción documentada**: en entrega con contexto de envío desconocido el bot pasa a persona; si la
  etiqueta es entrega, se cuenta como acierto de **detección** (el caso se reconoció) y se reporta en
  "sin contexto", porque el examen mide la detección y la falta de contexto es del archivo, no del bot.
  Para eso la `Decision` guarda `caso_detectado` además del `modo` final.
- **Rationale**: las etiquetas son por conversación (spec, Assumptions); medir por mensaje no es posible
  sin re-etiquetar.

## R5 — Simulación "como en vivo"

- **Decision**: `ArmadorDeTandas` ordena los mensajes por fecha y agrupa los del comprador separados por
  < 10 min sin mensaje de Pompei en el medio. Para cada tanda, el contexto contiene sólo los mensajes
  anteriores (incluidas las respuestas reales de Pompei, que sí existían en ese momento) y los casos que
  **el bot** ya atendió antes en esa conversación. "Persona contestó en las últimas 24 h" usa las
  respuestas reales de Pompei anteriores a la tanda.
- **Consecuencia aceptada**: si Pompei contestó rápido entre dos tandas, el bot no interviene en la
  segunda (igual que pasaría en vivo).

## R6 — Contexto real del examen

- **Decision**: script local de sólo lectura (`datos_privados_bot_ml/extraer_contexto.php`, fuera del
  repo, mismo patrón que `extraer.php`) que por pack lee las órdenes (títulos de ítems) y el envío
  (`/shipments/{id}` → `logistic_type`: `self_service` = cadetería propia; `drop_off`, `xd_drop_off`,
  `cross_docking`, `fulfillment` = Mercado Envíos; otro o sin envío = desconocido). Guarda
  `contexto.json` `{pack: {envio, titulos[], botiquin}}`. `botiquin` = algún título contiene "botiqu".
- **Rationale**: la base local sólo tiene 245 órdenes y el payload de la orden no trae el tipo de
  logística. Sólo lectura, no marca nada.

## R7 — Etiquetas en JSON

- **Decision**: `etiquetas.json` `{pack: ["factura", ...]}` generado desde `clasificacion_manual.py`
  (índice de conversación → pack del `historial.jsonl`). Correcciones posteriores se hacen en el JSON y
  se anotan en `etiquetas_cambios.md` (local) con el motivo (US3-AS2).

## R8 — Costo, tope y privacidad

- **Decision**: el examen suma `usage.cost`; si supera `BOT_IA_TOPE_USD` (default 2) corta y lo informa.
  Los reportes JSON (con textos) van a `datos_privados_bot_ml/reportes/`; el resumen para docs sólo
  tiene números, códigos de caso e índices de conversación. Nada se escribe en `laravel.log` salvo
  errores sin texto de mensajes.

## R9 — Modelo

- **Decision**: arranque `openai/gpt-4o-mini`. Si la calibración no llega al criterio, probar modelos
  más capaces vía la misma clave (p. ej. `openai/gpt-4.1-mini`, `anthropic/claude-haiku-4.5`,
  `google/gemini-2.5-flash`) — el usuario dio margen de gasto amplio. Se registra cada corrida con su
  modelo.
