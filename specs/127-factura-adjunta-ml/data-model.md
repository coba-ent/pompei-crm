# Data Model: factura adjunta

## `ml_sugerencias` (existente)

| Columna nueva | Tipo | Notas |
|---|---|---|
| `origen` | string(20) default `mensaje` | `mensaje` · `factura_posterior` |
| `adjuntos` | json nullable | ids de `comprobantes_fiscales`; vacío = sin adjunto |

`aviso` (existente) pasa a mostrarse también con `estado = lista`: el motivo por el que no se adjuntó.

**Vigente**: sin reemplazar ni descartar, `estado` ≠ `sin_accion` y
- `origen = mensaje`: sin mensaje posterior del negocio (igual que hoy);
- `origen = factura_posterior`: sin respuesta exitosa propia y con gestión `factura` abierta en la conversación.

Una posterior se guarda con `caso = factura`, `modo = automatico`, `estado = lista`, costo 0 y sin modelo.

## `ml_respuestas_enviadas` (existente)

| Columna nueva | Tipo | Notas |
|---|---|---|
| `posterior` | boolean default false | salió de una sugerencia `factura_posterior` |
| `adjuntos` | json nullable | `[{comprobante_id, ml_adjunto_id}]` |

`ml_mensaje_id_si_exito` (generada, única) pasa a `resultado = 'exito' AND posterior = 0`.
`sugerencia_editada` también es verdadera si se quitó la factura.

## `ml_mensajes` (existente)

| Columna nueva | Tipo | Notas |
|---|---|---|
| `adjuntos` | json nullable | `[{id, nombre, tipo, tamano, peligroso}]`; `id` = `filename` de ML. Vacío = sin adjuntos o sin datos |

## `config/bot_mensajeria.php`

`casos.factura.textos`:
- `default`: el actual.
- `con_factura`: "Hola, ¿cómo estás? Te enviamos adjunta la factura correspondiente a tu compra de Mercado Libre. ¡Gracias!"
- `con_facturas`: "Hola, ¿cómo estás? Te enviamos adjuntas las facturas correspondientes a tu compra de Mercado Libre. ¡Gracias!"

`factura.correccion`: palabras de R3.

## Motivos de "no se adjunta"

| Código | Lo que lee la persona |
|---|---|
| `sin_venta` | La compra todavía no tiene venta en el CRM. |
| `sin_factura` | La venta todavía no tiene factura aprobada. |
| `falta_una` | La compra tiene varias ventas y falta facturar alguna. |
| `nota_credito` | La factura tiene una nota de crédito: revisala antes de enviarla. |
| `otra_letra` | La venta tiene factura {B} y el comprador pide {A}. |
| `otro_cuit` | El CUIT que escribió el comprador no es el de la factura. |
| `ya_adjuntado` | Ya se mandó un adjunto después del pedido: si era la factura, marcala resuelta. (sólo en la gestión) |
| `esta_mal` | El comprador dice que la factura está mal. (a persona, sin texto) |

Sin tablas nuevas. No se escribe en ventas ni en comprobantes.
