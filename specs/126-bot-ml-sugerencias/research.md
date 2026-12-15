# Research: Bot ML — sugerencias en producción

## R1 — Qué dispara la evaluación y cómo se espera a que termine la ráfaga

**Decisión**: el webhook, si el bot está activo, encola `EvaluarTandaMercadoLibre` con 60 s de demora por cada
conversación post-venta que recibió mensajes del comprador. Al ejecutarse, el trabajo comprueba que su
mensaje siga siendo el último del comprador y que no haya un mensaje posterior del negocio; si no, termina
sin hacer nada.
**Por qué**: es un "esperá a que se calme" sin tablas ni procesos nuevos. Los trabajos de mensajes
intermedios se descartan solos. Un reintento de ML no crea mensajes (índice único de `ml_id`), así que
tampoco duplica evaluaciones.
**Descartado**: esperar los 10 minutos que definen la tanda (demora inútil: la persona ve tarde la
sugerencia); evaluar cada mensaje (4 llamadas por ráfaga y sugerencias parciales).
**Nota**: con `QUEUE_CONNECTION=sync` la demora se ignora; en local con `database` hace falta
`queue:work`. Producción tiene worker real. El importador de historial no pasa por el webhook, así que no
genera sugerencias.

## R2 — Armado de la tanda

**Decisión**: reutilizar `ArmadorDeTandas` (spec 125), que se muda de `Bot\Laboratorio` a `Bot`, y quedarse
con la última tanda. Así el laboratorio y producción cortan igual.
**Adjuntos**: `ml_mensajes` no tiene columna de adjunto; la recepción agrega `LEYENDA_ADJUNTO` al texto. El
armado del contexto la detecta, marca `adjunto=true` y la saca del texto. No se agrega columna: es la única
fuente de ese dato y ya es estable.
**Reemplazo**: al guardar una sugerencia se marcan `reemplazada_en` las anteriores cuyo mensaje cae dentro
de la misma tanda. Las de tandas anteriores sin contestar siguen vigentes ("factura" y después "gracias").

## R3 — Contexto real

| Dato | De dónde sale |
|---|---|
| previos, foto previa | mensajes de la conversación, con `ArmadorDeTandas` |
| envío | `GET /shipments/{id}` (servicio existente): `self_service` → cadetería; `drop_off`, `xd_drop_off`, `cross_docking`, `fulfillment` → Mercado Envíos; `custom`, `not_specified`, falla o mezcla → desconocido |
| botiquín | todos los títulos de los ítems de las órdenes del pack contienen "botiqu"; sin órdenes → desconocido |
| humano reciente | mensaje del negocio en las 24 h previas a la tanda que **no** corresponda a una respuesta salida de una sugerencia sin editar (mismo texto en `ml_respuestas_enviadas` con `sugerencia_editada=false`) |
| atendidos | casos de las sugerencias con respuesta exitosa en la conversación |
| derivada | hay una sugerencia de la conversación con `deriva=true` sin descartar |

`ContextoConversacion::envios()` hoy devuelve sólo etiquetas traducidas: se le agregan los valores crudos
`estado_ml` y `logistica_ml`, sin sacar nada.
**Pedido a mano**: mismo armado con `humanoReciente=false`, `derivada=false`, `atendidos=[]`. El motor no
cambia.

## R4 — "¿Cuándo llega?" con el estado real

**Decisión**: el motor sigue devolviendo la plantilla con `{estado_envio}` (el examen del laboratorio no
cambia) y el servicio la completa después: `pending`/`handling` → "en preparación", `ready_to_ship` → "listo
para despachar", `shipped` → "en camino". `delivered`, `not_delivered`, `cancelled`, `returned`, estado
desconocido, falla o envíos con estados distintos → se guarda como `persona`, sin texto.
**Por qué**: "figura entregado y no llegó" es para una persona (estudio §5). Un texto con `{...}` sin
completar no puede llegar nunca a la pantalla: se valida antes de guardar.
**Consulta única**: los envíos se piden una vez por evaluación y sirven para R3 y R4.

## R5 — Gestiones

**Decisión**: tabla `ml_gestiones`, colgada de la conversación. El vínculo con la venta se calcula por el
pack (`ml_ordenes.ml_order_id` / `ml_pack_id`), igual que el panel de la spec 124.
**Por qué**: la venta puede crearse después del mensaje, y un pack puede tener varias. Guardar `venta_id`
quedaría vacío o desactualizado.
**Descartado**: campos en `ventas` (tocan el módulo fiscal y no guardan historia ni quién resolvió);
escribir en `nota_interna` (se mezcla con lo que escriben las personas).
**Cuándo se crea**: si el caso tiene `gestion` en el catálogo y la decisión fue sugerir, "ya atendido", o
persona por falta de datos del envío. Con confianza baja no: el caso no es seguro.
**Listado de ventas**: las gestiones abiertas son pocas; se leen una vez por pedido y se cruzan en memoria
con las órdenes de las filas, sin una consulta por fila. El ícono va en la columna `id`, junto al aviso de ML
existente; el id limpio para el checkbox ya es `id_num`.

## R6 — Pantalla y tiempo real

**Decisión**: cada cambio de sugerencia o gestión hace `touch()` de la conversación. El polling de 5 s ya
devuelve las conversaciones tocadas y vuelve a pedir la abierta; `show` pasa a traer `sugerencias` y
`gestiones`. Desaparecen la lista `sugerencias` del polling y el mapa en memoria del navegador.
**Por qué**: corrige de paso un defecto de la spec 033: al recargar la página, las sugerencias ya generadas
no se veían, porque sólo llegaban por polling.
**Cuidado**: hoy repintar la conversación borra `sugerenciaSeleccionadaId`. Si entra algo entre "Usar
sugerencia" y "Enviar", el envío quedaría sin asociar y la medición daría mal. Se conserva mientras sea la
misma conversación y la sugerencia siga en la respuesta.

## R7 — Asociar la respuesta a la sugerencia

**Decisión**: `EnvioRespuestaMercadoLibre` acepta la sugerencia si es de la misma conversación y sigue
vigente, en lugar de exigir que sea del último mensaje. La edición se compara sin espacios al inicio y al
final.
**Por qué**: con R2 puede usarse la sugerencia de una tanda anterior ("factura" + "gracias").

## R8 — Reemplazo de la spec 033

Se eliminan `GenerarSugerenciaMercadoLibre`, `GeneradorDeSugerencias`, `GeneradorDeSugerenciasOpenAI`, su
binding, `services.openai`, `OPENAI_API_KEY` de `.env.example` y el paquete `openai-php/client` (no lo usa
nadie más). `ml_bot_configuracion.instrucciones_tono` queda en la tabla sin uso, para no borrar datos. La
migración marca las filas viejas de `ml_sugerencias` como reemplazadas: no se ven ni se cuentan.

## R9 — Fallas, costo y privacidad

- Error de IA o de ML → sugerencia `error` con mensaje entendible y "Reintentar". El trabajo tiene 1 intento y
  80 s de límite (menos que los 90 s de `retry_after` de la cola, para que no lo tome otro worker); `failed()` marca el error. Una fila `generando` de más de 2 minutos se muestra como error.
- Tope diario: suma de `costo_usd` del día (hora argentina) contra `ia.tope_usd_por_dia`. Protege de bucles;
  el uso esperado es menor a USD 0,01 por día.
- `motivo` de la IA puede citar al comprador: se guarda en la base, nunca en logs ni en el informe agregado.

## R10 — Medición

Resultado de cada sugerencia (`lista`), calculado, no guardado:

| Resultado | Condición |
|---|---|
| descartada | `descartada_en` |
| sin cambios / con cambios | respuesta exitosa asociada, según `sugerencia_editada` |
| sin usar | el negocio contestó después y no hay respuesta asociada |
| pendiente | nadie contestó todavía |

Se excluyen las reemplazadas. El criterio usa sólo las enviadas y descartadas (ver Clarifications). Para
"sin usar", `--detalle` muestra el texto sugerido junto a lo que se contestó, para revisarlo a mano.
