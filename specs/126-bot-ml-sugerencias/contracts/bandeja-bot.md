# Contrato: bot en la bandeja

Todas las respuestas son JSON. Errores: `{ok:false, message}` con 4xx, en español.

## `GET /mensajeria/{conversacion}` — permiso `mensajeria.ver`

Agrega a `conversacion`:

```json
"sugerencias": [{
  "id": 12, "ml_mensaje_id": 340, "estado": "lista",
  "caso": "factura", "caso_nombre": "Pide factura",
  "texto": "Hola, ¿cómo estás? ...", "motivo": null, "error": null,
  "pedida_a_mano": false, "creada_en": "..."
}],
"gestiones": [{
  "id": 5, "tipo": "factura", "etiqueta": "Factura pedida", "detalle": "...",
  "estado": "abierta", "creada_en": "...", "cerrada_por": null, "cerrada_en": null
}]
```

- `sugerencias`: sólo las vigentes, la más nueva primero; `[]` si el bot está apagado. (Las preguntas también traen,
  desde la spec 128.)
- `sugerencias_contestadas` (16/12/2026): hasta 5 de mensajes que el negocio ya contestó, sólo para consultar: `id`,
  `estado`, `caso`, `caso_nombre`, `mensaje`, `texto`, `con_factura`, `fuentes`, `consultada_en`, `motivo`, `usada`,
  `usada_con_cambios`. Sin descartadas ni reemplazadas; `[]` con el bot apagado.
- `motivo`: sólo con `estado=persona`, en palabras ("Mensaje con una queja seria", "No estoy seguro del
  caso", "No se pudo saber el tipo de envío"); nunca el texto crudo de la IA.
- `gestiones`: abiertas, y las cerradas de los últimos 30 días (para poder reabrir). Se envían aunque el bot
  esté apagado.

## `GET /mensajeria/datatable`

- Parámetro `gestion=1`: sólo conversaciones con gestión abierta.
- Cada fila agrega `gestiones: [{tipo, etiqueta}]` (abiertas).

## `GET /mensajeria/actualizaciones`

Se quita `sugerencias`. Un cambio de sugerencia o gestión aparece como conversación modificada.

## `POST /mensajeria/{conversacion}/sugerencia` — permiso `mensajeria.responder` (antes `ver`)

Pide una sugerencia a mano. `202 {ok:true}`. Si ya hay una generándose, `202` sin encolar otra.
`422` si el bot está apagado, es una pregunta, no hay mensajes del comprador o el negocio ya contestó.

## `POST /mensajeria/sugerencias/{sugerencia}/descartar` — `mensajeria.responder`

"No corresponde". Descarta la sugerencia y la gestión abierta que ella creó. `200 {ok:true}`.
`422` si ya se usó, se reemplazó o ya estaba descartada.

## `PATCH /mensajeria/gestiones/{gestion}` — `mensajeria.responder`

Cuerpo: `{estado: "resuelta" | "abierta"}`. `200 {ok:true, gestion}`.
`422` si está descartada o si ya hay otra abierta del mismo tipo.

## `POST /mensajeria/{conversacion}/responder`

Sin cambios de forma; `texto` admite hasta 350 caracteres en post-venta y 2000 en preguntas. `sugerencia_id` se asocia si es de esta conversación y está vigente; si no, se envía
igual sin asociar.

## `PUT /configuracion/mercadolibre/bot`

Cuerpo: `{activo: 0|1}`. `422` si `activo=1` y falta la clave de la IA.

## Ventas

- `GET /ventas/data`: la columna `id` suma un ícono con tooltip por gestión abierta.
- `GET /ventas/{venta}`: aviso con tipo, fecha y texto del comprador de cada gestión abierta, y botón
  ~~"Marcar resuelta"~~ el botón Resolver de la conversación (spec 130, sólo con `mensajeria.responder`).
