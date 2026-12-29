# Research: spec 136

## R1. ¿Se puede ver la "IA de Mercado Libre" que ofrece el reclamo?

- **Decisión**: no se intenta; se reacciona al reclamo abierto (primer contacto + avisos `claims`).
- **Motivo**: en producción (29/12/2026) 0 mensajes del agente de mensajería (user 3037674934) en las conversaciones
  de los 45 reclamos; la documentación ("Nueva arquitectura de mensajería") dice que los agentes de IA operan en MLB y
  MLC. En Argentina el comprador entra por "Mis compras → Tengo un problema", que no pasa por la mensajería. 37 de 45
  reclamos no tenían ningún mensaje previo.
- **Alternativas**: leer `conversation_status.path` buscando `/conversations/post_sale_agent` — se deja: ya se lee
  al enviar (`EnvioRespuestaMercadoLibre`), si aparece en MLA el envío sigue funcionando.

## R2. Zona del comprador

- **Decisión**: `logistic_type` del envío (`GET /shipments/{id}`): `self_service` = Flex (cadetería de Pompei);
  cualquier otro valor = Mercado Envíos. Provincia y localidad de `receiver_address`, guardadas en `ml_ordenes`.
- **Motivo**: en los 45 reclamos, todos los `self_service` son CABA/GBA y todos los del interior son `xd_drop_off` o
  `fulfillment`. No hace falta preguntarle la dirección al comprador.
- **Alternativas**: por provincia (CABA/Buenos Aires) — descartado: hay GBA por Mercado Envíos (Bahía Blanca, Mar del
  Plata, Necochea, Villa Gesell), donde la cadetería no llega.

## R3. Endpoints de resolución (documentación oficial, leída 29/12/2026)

| Acción | Llamada | Requisito |
|---|---|---|
| Aceptar devolución | `POST /post-purchase/v1/claims/{id}/expected-resolutions/allow-return` | `allow_return` (o `allow_return_label`) en `available_actions`; PDD con Mercado Envíos entregado genera etiqueta; el dinero se reintegra al despachar/entregar la devolución |
| Reembolso parcial | `GET .../partial-refund/available-offers` → `POST .../expected-resolutions/partial-refund {"percentage": N}` | `allow_partial_refund`; PDD, `return_product` pending; nunca 100%; porcentaje fuera de la lista → 400 |
| Devolver el dinero | `POST .../expected-resolutions/refund` | `refund` |
| Revisión de la devolución | `POST /post-purchase/v1/returns/{return_id}/return-review` (`{}` = OK; `[{reason, message, attachments}]` = falla) | `return_review_ok`/`return_review_fail`; `return_id` de `GET /post-purchase/v2/claims/{id}/returns`; fotos con `POST /post-purchase/v1/claims/{id}/returns/attachments`; adjuntos obligatorios para SRF2 y SRF4; motivos `GET /post-purchase/v1/returns/reasons?flow=seller_return_failed&claim_id=` |
| Mensaje al comprador | `POST .../actions/send-message {receiver_role: complainant, message}` (ya usado, spec 134) | `send_message_to_complainant` |
| Cambio de producto | `allow-replace` / `/changes` | **Fuera de alcance**: sólo Full; cross docking "próximamente" |

## R4. Grupos de motivo

- **Decisión**: mapa fijo en `config/bot_mensajeria.php`:
  - `arrepentimiento`: PDD9939 (y otros con `name = repentant_buyer`/texto "no lo quiero").
  - `danado`: PDD9947 (embalaje dañado) y textos con "dañad", "roto", "golpead".
  - `diferente`: PDD9942, PDD9943, PDD9944 y textos "otro tipo", "no cumple", "no es de la marca", "distinto".
  - `no_recibido`: prefijo `PNR`.
  - Los "Llegó bien" (PDD9946, PDD9949, PDD9952, PDD9955) son motivos padre cuyo detalle real está en `problema`
    (`/claims/{id}/detail`): se clasifican por las palabras de `problema`; si no encajan, sin grupo.
- **Motivo**: determinístico, testeable y explicable; en 45 reclamos cubre ~85%. Sin IA: un mensaje en un reclamo
  pesa en la mediación.
- **Alternativas**: clasificar con la IA del bot — descartado por riesgo (ver spec 134: el bot fuera de los reclamos).

## R5. Estado único en la bandeja y orden en SQL

- **Decisión**: una expresión `CASE` (alias `para_responder`) para ordenar y contar, y el motivo en PHP sólo para las
  filas de la página. "Respuesta en camino" = existe sugerencia no reemplazada de esa conversación con
  `estado = generando` o `automatica = programada` (o `fuera_horario = programada`).
- **Motivo**: DataTables pagina en el servidor; ordenar en PHP obligaría a traer todo. ONLY_FULL_GROUP_BY: se usa
  `EXISTS`, no `GROUP BY`.

## R6. Resolver los "gracias"

- **Decisión**: sólo cuando el sugeridor llega a `SIN_ACCION` por *mensaje de cierre* (regla `esCierre` o decisión
  `NO_CONTESTA` de la IA) y el área tiene la automática prendida. No con "ya la contestaron" (eso ya la deja
  respondida) ni con "sólo adjuntos" (`ESPERAR`: hay que mirar la foto → para responder).
- **Motivo**: es exactamente lo que hoy se resuelve a mano con el botón de la spec 130.

## R7. Tope y horario del primer contacto

- **Decisión**: tope 30 por día, a cualquier hora (igual que la post-venta automática), demora 0 (sale en la misma
  evaluación tras releer).
- **Motivo**: ~15 reclamos/mes; el tope es sólo de seguridad. El plazo de 48 h para no afectar la reputación corre a
  toda hora.

## R8. Avisos `claims` / `claims_actions`

- **Decisión**: aceptar en el mismo webhook (una sola callback por aplicación). El payload sigue el formato estándar
  (`resource`, `user_id`, `topic`, `application_id`); se extrae el número final del `resource`.
- **Pendiente operativo**: tildar los topics en la aplicación de ML (lo hace el usuario; quickstart §5).
