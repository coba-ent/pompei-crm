# Research: respuesta automática de post-venta (spec 135)

## D1 — Dónde se guarda el interruptor por caso
- **Decision**: en `ml_bot_configuracion`: `postventa_automatica` (bool), `postventa_automatica_por`,
  `postventa_automatica_en`, y `postventa_casos` (json `{codigo: {en, por}}`; presencia = prendido).
- **Rationale**: fila única ya existente (patrón 131/133); los casos son un catálogo fijo en config, no hace falta
  tabla. La fecha por caso es el corte de FR-004.
- **Alternatives**: columna bool por caso (rígido: el catálogo puede crecer); tabla `ml_bot_casos` (sobra).

## D2 — Qué sale solo
- **Decision**: `saleSola()` = conversación post-venta (no pregunta, no compra), caso prendido y atendible (modo del
  catálogo ≠ persona), estado `lista`, texto, sin pedir a mano, vigente; confianza ≥ `ia.umbral_confianza` (0,8)
  salvo origen `factura_posterior` (no pasa por la IA).
- **Rationale**: la sugerencia "lista" ya trae todos los filtros de contexto del motor (envío conocido, botiquín,
  estado del envío, factura correcta). La confianza de 0,7 de los casos "sugerencia" estaba pensada para que la
  revise una persona.

## D3 — Comprobar que nadie contestó desde la app de ML
- **Decision**: antes de enviar, releer la conversación en ML con un método nuevo `RelectorConversaciones::releerUna()`
  (mismo pedido que `mensajeria:releer`, `mark_as_read=false`). Si la lectura falla, no se envía (fallida).
- **Rationale**: en post-venta ML no avisa lo que el negocio escribe desde su app (arreglo del 15/12/2026); sin
  releer, el bot podría contestar algo que Tania ya contestó.

## D4 — Motor compartido con la 133
- **Decision**: servicio nuevo `Bot/Automatico/RespuestaAutomaticaPostventa` (programar/resolver) y job
  `EnviarRespuestaAutomaticaPostventa`; reutiliza las columnas `automatica*` de `ml_sugerencias` y los estados
  `AUTO_*`. `RespuestaAutomaticaPreguntas::enviadasHoy()` pasa a contar sólo `caso = pregunta`.
- **Rationale**: los controles de post-venta son distintos (releer el pack, factura, gestión) y mezclarlos en una
  clase complica la de preguntas que ya anda en producción.

## D5 — Factura aprobada después
- **Decision**: `SugerenciasDeFactura::ofrecer()` devuelve la sugerencia creada y se programa igual. Al resolver, si
  es `factura_posterior` (o la conversación ya estaba respondida), en lugar de "último mensaje = el del comprador"
  se exige que la gestión "Factura pedida" siga abierta.
- **Rationale**: cierra solo el circuito de "en menos de 48 horas te la dejamos".

## D6 — Envío sin usuario
- **Decision**: `GestionesMercadoLibre::facturaEnviada()` acepta `?int` (null = el bot).
- **Rationale**: hoy exige int y rompería con el envío automático con factura.

## D7 — Informe
- **Decision**: `InformeSugerencias::automaticas()` se separa por área (`automaticas` = preguntas,
  `automaticas_postventa` = el resto, con enviadas por caso); lo enviado solo (`automatica = enviada`) se saca de la
  tabla de casos juzgados; `BotInforme` guarda además `ultimo_informe.postventa = {codigo: resumen}`.
- **Rationale**: una respuesta que nadie revisó contada como "tal cual" inflaba el criterio.
