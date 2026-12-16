# Contrato: factura adjunta

Errores: `{ok:false, message}` con 4xx, en español.

## `GET /mensajeria/{conversacion}`

Cada sugerencia suma:

```json
"origen": "mensaje",
"aviso": null,
"adjuntos": [{"id": 910, "etiqueta": "Factura A 0009-00001234", "url": "/mensajeria/sugerencias/12/factura/910"}]
```

- `adjuntos`: `[]` si no lleva. `aviso`: motivo por el que no se adjuntó; con `estado = persona` sigue yendo en `motivo`.
- Si la factura dejó de ser correcta: `adjuntos: []` y `aviso` con el motivo.

Cada gestión de factura **abierta** suma `aviso`: el motivo por el que no hay factura para enviar, o `null`.

## `GET /mensajeria/sugerencias/{sugerencia}/factura/{comprobante}` — `mensajeria.ver`

PDF `inline`, para el visor compartido. `404` si ese comprobante no es uno de los adjuntos de la sugerencia.

## `POST /mensajeria/{conversacion}/responder` — `mensajeria.responder`

Suma `adjuntar_factura` (boolean, default false). No se aceptan ids de comprobantes: el servidor usa los de la
sugerencia o, si no viene una que traiga factura, los de las ventas de la compra (adjuntada a mano, 16/12/2026).
La conversación trae `factura: {adjuntos, texto, aviso, ya_enviada} | null`, y se ve en
`GET /mensajeria/{conversacion}/factura/{comprobante}` (`404` si no es de esa compra).

| Situación | Respuesta |
|---|---|
| `adjuntar_factura` con sugerencia vigente que lleva factura | sube, envía, registra y cierra la gestión |
| `adjuntar_factura` con una sugerencia de otra conversación o no vigente | `422`, no envía |
| `adjuntar_factura` sin sugerencia, o con una que no trae factura | manda la de la venta; `422` si no hay ninguna aprobada |
| lo mismo, ya respondida y con la factura ya mandada | `422`, "La factura ya se le mandó al comprador." |
| la factura dejó de ser correcta | `422` con el motivo, no envía |
| falló una subida | `422`, "No se pudo adjuntar la factura: …", no envía |
| otro envío en curso en la conversación | `409`, "Ya se está enviando una respuesta." |
| sugerencia posterior en conversación respondida, con la factura quitada | `422`: esa sugerencia sólo sirve para mandar la factura |

## `GET /mensajeria/mensajes/{mensaje}/adjunto/{indice}` — `mensajeria.ver`

Archivo del adjunto número `indice` (desde 0) de ese mensaje. `inline` para JPG, PNG, GIF y PDF; si no, `attachment`.
`404` si no existe el índice, `403` si está marcado como peligroso, `502` con texto en español si Mercado Libre no lo
entrega.

Cada mensaje de la conversación suma `archivos: [{nombre, clase: "imagen"|"pdf"|"archivo"|"bloqueado", url}]`.

## Mercado Libre

1. `POST /messages/attachments?tag=post_sale&site_id={sitio}` — multipart, `file` = PDF, nombre `Factura-A-0009-00001234.pdf`. → `{"id": "…pdf"}`
2. `POST /messages/packs/{pack}/sellers/{seller}[/conversations/{type}]?tag=post_sale` — el cuerpo actual más
   `"attachments": ["…pdf"]`. Sin factura, la clave no se manda.

## `php artisan mensajeria:bot-facturas`

Programado cada 5 minutos, sin superposición. Con el bot apagado no hace nada. Salida: cuántas revisó y cuántas
sugerencias creó, sin datos de compradores. Nunca envía.

## `mensajeria:bot-informe`

"Pide factura" se divide en "Pide factura" y "Pide factura (con factura)", cada una con su criterio. Las
posteriores van en una línea aparte: creadas, enviadas, descartadas, pendientes.
