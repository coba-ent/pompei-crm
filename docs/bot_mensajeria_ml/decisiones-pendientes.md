# Decisiones (cerradas 2026-08-02, antes de especificar)

## Alcance de mensajería — CERRADO

**Ambas**: Preguntas pre-venta (`/questions`, públicas, sobre una publicación) y Mensajería post-venta
(privada, ligada a una orden). Son dos APIs/modelos de datos distintos en ML, pero para el usuario del
CRM se muestran como una sola bandeja de "Mensajería".

**Historial**: se muestra el **historial completo de conversación por comprador** (hilo tipo chat), no
sólo el mensaje aislado — mejor contexto tanto para la sugerencia de IA como para la revisión humana.

## Scope de OAuth — CERRADO

Confirmado por el usuario en el DevCenter de ML: el permiso/scope de mensajería ya está habilitado y
la callback URL de notificaciones (`https://contagramdemo.devstudioweb.com/webhooks/mercadolibre`) ya
quedó configurada ahí (2026-08-02). Falta implementar el controller/ruta que la reciba — hoy no existe
en el proyecto (sólo existe el callback de OAuth, `mercadolibre.callback`, distinto de este webhook de
notificaciones).

## Dónde vive en el CRM — CERRADO

- **Sidebar**: nuevo desplegable propio **"Mensajería"** (no cuelga de Ingresos ni de Funciones
  Avanzadas).
- **Vista principal**: bandeja de conversaciones estilo chat, usando como base visual
  `template/Laravel-NexaDash-v1.0-28_May_2025/package/resources/views/chat.blade.php` del template
  NexaDash (adaptado a Blade del proyecto + DataTables/AJAX/Select2 donde corresponda, según reglas de
  diseño obligatorias del CLAUDE.md — el chat en sí es una excepción razonable a "todo con DataTables"
  porque es una vista de mensajería, no un listado tabular).
- **Activación**: tarjeta/switch **"Bot de Mercado Libre"** dentro de **Funciones Avanzadas**
  (mismo lugar que la tarjeta de conexión OAuth de ML, spec 011). Al activar el switch, aparece un
  link/acceso a una **pantalla de configuración propia** del bot (separada de "Mensajería" y de la
  tarjeta de Funciones Avanzadas) — ahí van los ajustes específicos del bot: tono/instrucciones del
  LLM, proveedor, etc.

## LLM a usar — CERRADO (default de la spec)

> **14/12/2026**: reconfirmado OpenAI para el bot (paso 3 en adelante). Se mantiene la regla de la
> interfaz/adapter: el proveedor se elige al final y puede cambiar si Pompei elige otro.

- **Proveedor default: OpenAI (GPT)** — GPT-4o-mini como modelo por defecto (barato, apto para
  redacción conversacional en español; el humano revisa cada sugerencia antes de enviar, así que no
  hace falta el modelo más caro). GPT-4o queda como alternativa si la calidad de 4o-mini no alcanza.
  Requiere `OPENAI_API_KEY` en `.env` de producción, llamada server-side desde el VPS vía SDK oficial
  de OpenAI para PHP/Laravel.
- Esto es un default de arranque, no una prueba empírica ya hecha — si al calibrar con ejemplos reales
  la calidad no convence, se reevalúa contra Anthropic (Claude Haiku 4.5/Sonnet 5, ver historial de
  esta conversación) sin rehacer la arquitectura: el llamado al LLM debe quedar detrás de una
  interfaz/adapter simple para poder cambiar de proveedor sin tocar el resto del sistema.
- Tono/instrucciones (system prompt): pendiente que el negocio provea ejemplos reales de respuestas
  buenas para calibrar — no bloquea especificar, se resuelve en la implementación/calibración del
  prompt.

## Volumen y urgencia real

- No se relevó un número exacto de mensajes/día. Se asume volumen bajo-moderado (negocio unipersonal);
  la arquitectura ya se diseña asumiendo VPS + colas reales (ver `infraestructura.md`), así que esto no
  bloquea especificar — sólo afecta el dimensionamiento de workers más adelante.

## Volumen relevado (14/12/2026, sólo lectura contra la cuenta real)

- ~3 preguntas por día; 448 preguntas respondidas en total; las últimas 150 sobre 43 publicaciones,
  todas vinculadas a productos del CRM. Mediana de respuesta 14 min (9 min en horario hábil, 48 min
  fuera); 17 de las 107 respuestas humanas tardaron más de 8 h.
- **La cuenta ya tiene algo que contesta solo**: 27 de esas 150 respuestas salieron en ~4 s, a
  cualquier hora, firmadas "Pompei sanitarios griferias y muebleria de baño." (puede ser el asistente
  de ML u otra herramienta, sin identificar). Hay que identificarlo y apagarlo antes de que el bot
  propio conteste solo, o compiten por el mismo mensaje.

## Notificación al frontend

> **Resuelto en la spec 124 (14/12/2026)**: polling cada 5 s, detectando novedades por el momento en
> que el CRM guardó el registro. El usuario pidió explícitamente que sea "en tiempo real" (que aparezca
> solo, sin recargar). Websockets/SSE descartados por infraestructura — ver
> `specs/124-bandeja-ml-venta-asociada/research.md` R1.

- Se define en la spec: dado que el resto del CRM usa AJAX/polling consistente y no hay pedido
  explícito de tiempo real instantáneo, arrancar con **polling simple** (consistente con el resto del
  CRM) para detectar mensajes nuevos y sugerencias listas, dejando abierta la puerta a algo más
  reactivo si la latencia percibida molesta en el uso real.

## Aprobación humana obligatoria — REABIERTA (2026-08-02, post-implementación de la spec 033)

**La decisión "borrador + aprobación humana, sin envío automático" (más abajo, en
`flujo-y-alcance.md`) queda reconsiderada.** Definición del usuario tras ver el bot funcionando en el
demo: el bot va a correr en el VPS **24/7** y **va a contestar solo, ya desde el arranque** (no como
"Fase 2" acotada a categorías de bajo riesgo), usando el contexto de la empresa (tono, historial,
producto/venta) como ya arma `GeneradorDeSugerencias`.

**Qué NO cambió todavía**: el código desplegado (specs 032/033) sigue exactamente como está —
`ml_sugerencias` genera un borrador, y sólo se envía a través de `EnvioRespuestaMercadoLibre::enviar()`
cuando un usuario humano confirma desde `/mensajeria`. La spec 033 y su FR-009/SC-003 ("0% de
sugerencias enviadas sin aprobación humana") siguen describiendo fielmente el comportamiento **actual**
del sistema en producción/demo — no se tocó el código todavía, sólo se documenta acá el cambio de
rumbo para la próxima fase.

**Qué implica para la próxima spec** (a especificar formalmente con `/speckit-specify` cuando se
retome, no implementado por esta nota):

- Un nuevo flujo de envío que llame a `ClienteMercadoLibre`/`EnvioRespuestaMercadoLibre` directamente
  desde `GenerarSugerenciaMercadoLibre` (o un Job nuevo que lo suceda) cuando la sugerencia está lista,
  sin esperar clic humano — sigue reutilizando el mismo guard de doble respuesta e índice único de
  `ml_respuestas_enviadas` (no se reabre esa parte, sigue siendo la garantía real contra duplicados).
  `ml_sugerencia_id`/`sugerencia_editada` en la auditoría pasarían a reflejar "enviada por el bot, sin
  edición humana" como caso normal, no como excepción.
- Requiere el VPS con `queue:work` real corriendo **24/7** de forma estable — a diferencia de la Fase 1
  (donde `QUEUE_CONNECTION=sync` alcanzaba para demo), acá si el worker se cae, el negocio deja de
  responder mensajes reales sin que nadie se entere salvo que exista el módulo de Notificaciones ya
  anotado como pendiente (`documentacion_principal_crm.md` §7).
- El switch "Bot de Mercado Libre" en Funciones Avanzadas pasaría a significar "el bot contesta
  solo", no "el bot sugiere" — ese cambio de semántica tiene que quedar explícito en la nueva spec
  (título, descripción de la tarjeta, textos de la pantalla de configuración), no asumirse implícito.
- Revisitar `riesgos-politicas-ml.md`: el riesgo de política de ML (moderación, contenido inapropiado,
  `blocked_by_conversation_started_by_seller`, etc.) que hoy mitiga la revisión humana pasa a depender
  enteramente de las instrucciones de tono + lo que ML modere automáticamente — sin ese filtro humano,
  conviene revisar si hace falta algún control adicional (ej. lista de categorías de pregunta excluidas,
  límite de confianza antes de enviar) antes de prender esto con clientes reales.
- Sigue pendiente confirmar con el negocio: ¿todas las conversaciones entrantes, o sólo un subconjunto
  para arrancar (ej. sólo Preguntas, no post-venta; o sólo si hay producto vinculado con datos
  confiables)? El pedido del usuario fue "contestará solo... con el contexto de la empresa" sin acotar
  categorías, pero vale confirmarlo explícitamente en la spec nueva antes de implementar, no asumirlo.

## Plan del bot — 14/12/2026 (decidido con el usuario, después de hablar con Pompei)

**Qué tiene que hacer el bot**: no conversar libremente, sino **derivar y dar tranquilidad**. Reconocer
el caso del mensaje y mandar **un solo mensaje** con un texto que define Pompei; después sigue una
persona. Ejemplos que dio el usuario (mensajería post-venta):

- **Producto roto** (el típico mensaje enojado a las 9 de la noche): "Lamentamos que haya llegado el
  producto así. Para continuar con el proceso de cambio, necesitamos que nos indiques en qué dirección
  recibís otro producto, y dentro de las 24 horas nos comunicamos nuevamente."
- **Pide factura** (pasa mucho): "Hola, ¿cómo estás? Ya solicitamos tu factura. En menos de 48 horas
  te la dejamos por este medio. Gracias."
- **Indicaciones de entrega** ("estoy en casa de 17 a 24"): "Genial, tomamos tus indicaciones. Ya fue
  comunicado a cadetería."
- **Cualquier otra cosa**: no contesta, queda para una persona.

Además de contestar, cada caso debería **dejar algo hecho en el CRM** (aviso de factura pedida en la
venta, pendiente de cambio, indicaciones de entrega visibles para cadetería); si no, la respuesta
promete algo que nadie ve. A definir en la spec.

**Orden acordado** (una cosa a la vez):

1. Cerrar la bandeja (spec 124). ✅ deployada 14/12/2026 (f9300f35 + b7ddaff1), con 30 días importados.
2. **Estudio del historial**: traer (sólo lectura, sin marcar leído) las preguntas respondidas y los
   mensajes post-venta reales con sus respuestas, guardarlos sólo en local fuera de git (datos de
   clientes), y clasificarlos en casos con su frecuencia y cómo los contestó Pompei. Sale un catálogo de
   casos para que Pompei apruebe textos y acciones.
   ✅ hecho 14/12/2026 — ver [estudio-historial.md](estudio-historial.md): 132 conversaciones post-venta
   etiquetadas a mano (factura 39 %, entrega 15 %, ¿cuándo llega? 12 %, dañado 11 %), 448 preguntas
   (quedan fuera del primer alcance), catálogo v1 y 6 preguntas para Pompei.
3. **Laboratorio local, todo simulado**: pantalla para escribir mensajes como comprador y ver caso
   detectado + respuesta + acción, y correr el examen completo sobre los mensajes reales con % de
   aciertos. Criterio de "óptimo" propuesto: ≥ 95 % de casos bien detectados y **cero** mensajes que
   debían ir a una persona contestados automáticamente.
   ✅ implementado 15/12/2026 (spec 125) — ver [laboratorio.md](laboratorio.md): 95,5–96,2 % y 0 graves
   con claude-haiku-5.5 **sobre etiquetas corregidas**; con las originales 91,7–92,4 % y 1 grave.
   El usuario aprobó las 6 etiquetas cambiadas (15/12/2026), así que el paso 3 queda cerrado.
4. **Producción en modo sugerencia** (una persona aprieta enviar), midiendo aciertos con casos reales.
   ✅ en producción y encendido desde el 15/12/2026 (spec 126, `specs/126-bot-ml-sugerencias/`).
   Se mide con `php artisan mensajeria:bot-informe`.
   **Mejora implementada en local el 15/12/2026, sin publicar** (spec 127, `specs/127-factura-adjunta-ml/`): la sugerencia de factura
   trae el PDF adjunto, y si la factura se aprueba después aparece una segunda sugerencia. Texto aprobado por el
   usuario. Es la base para que el caso factura pase a automático.
5. **Automático caso por caso**, empezando por los que siempre acierta — antes, identificar y apagar
   el contestador automático que ya tiene la cuenta.

**Dónde vive — dentro del CRM, no como servicio aparte** (el usuario preguntó por un bot en Go
corriendo siempre). Se descartó porque: (a) el refresh token de ML es de un solo uso — dos procesos
renovándolo por separado se invalidan mutuamente y se cae la sincronización de órdenes/stock; (b) todo
lo que el bot necesita saber (venta, factura, cliente, envío) está en el CRM; (c) "corriendo siempre" ya
lo resuelve el worker de colas del VPS; (d) con ~3 mensajes/día el cuello de botella es la IA, no el
lenguaje. Se arma como **módulo aislado** (servicios propios, cola propia, configuración propia) para
poder extraerlo si algún día hace falta (varios negocios, volumen alto).

**Respuestas de Pompei (14/12/2026)**: factura en menos de 48 h ✅, pedir foto si el dañado no la trae ✅,
bot activo las 24 h ✅. Las preguntas 2, 4 y 5 del estudio siguen abiertas, con valor provisorio sólo para
modo sugerencia (ver `estudio-historial.md` §6). **Proveedor de IA — reconfirmado 14/12/2026**: OpenAI, con la clave que ya tiene el proyecto (está
cargada en el `.env` de producción y copiada al `.env` local el 14/12/2026). **Pero OpenAI la
rechaza** ("Incorrect API key provided", probado en local y en producción el 14/12/2026): está vencida o
revocada. Hace falta una clave nueva antes de usar la IA; mientras el bot esté apagado no afecta nada).
**Se usa OpenRouter** (14/12/2026): API compatible con la de OpenAI (misma librería, cambia la
dirección `https://openrouter.ai/api/v1`, la clave y el nombre del modelo, `openai/gpt-4o-mini`), y con la
misma clave se pueden probar otros modelos. Probada OK en local; todavía no está en producción. Costo
medido: ~USD 0,00001 por llamada mínima; el examen completo del laboratorio estima centavos. El usuario prevé que Pompei pague esa misma
clave, pero el diseño queda flexible: todo llamado a la IA pasa por una interfaz (como
`GeneradorDeSugerencias` de la spec 033) para poder cambiar de proveedor sin tocar el resto. Ver
§"LLM a usar".

## Preguntas de publicaciones — 15/12/2026

Se evaluó que el bot también sugiriera respuestas para las preguntas de antes de comprar y, si no sabía,
un "recibimos tu consulta, te contestamos en horario de atención". **Decisión del usuario: se contestan a
mano**; el aviso en la campanita alcanza.

- **Motivo**: cada pregunta de Mercado Libre tiene un único lugar para la respuesta (`POST /answers`, un
  solo objeto `answer` por pregunta). Ese aviso lo ocuparía y después no se podría contestar lo que
  preguntaron. En la mensajería post-venta no pasa: se puede escribir varias veces.
- **Ajuste del mismo día**: el usuario pidió que, si la respuesta ya está en la publicación o en el CRM, el bot se la
  deje lista al vendedor; si no la encuentra, no propone nada. El aviso de "recibimos tu consulta" sigue descartado.
  Es la spec 128.
- **De dónde sale**: la publicación (`/items/{id}` y `/items/{id}/description`) trae medidas, material,
  garantía, horario de atención y preguntas frecuentes; las 105 preguntas cargadas en producción están
  vinculadas a un producto con stock. Los productos del CRM casi no tienen descripción.
- **A revisar (pregunta 4 a Pompei)**: la descripción de MLA1353195019 (botiquín tríptico) recomienda
  tirafondo con tarugos Fischer SX de 10, y el texto provisorio del bot dice "tornillos N° 8 y tarugos".
