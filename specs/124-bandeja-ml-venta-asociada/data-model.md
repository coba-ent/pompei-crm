# Data Model — Spec 124

Sin tablas nuevas. Un cambio de estructura y dos índices.

## `ml_ordenes` (existente) — columna nueva

| Columna | Tipo | Notas |
|---|---|---|
| `ml_pack_id` | string(40), nullable, índice | `payload.pack_id` de la orden. NULL si la orden no está en un pack (en ese caso ML usa el `order_id` como pack). Lo completa `TraductorOrdenes` en cada sincronización; la migración lo rellena para las órdenes ya guardadas. |

Búsqueda de órdenes de una conversación: `ml_order_id = {pack}` **o** `ml_pack_id = {pack}`.

## `ml_conversaciones` (existente) — sin columnas nuevas

- Índice nuevo en `updated_at` (cursor de novedades, R2).
- `comprador_nickname` pasa a completarse (R7).
- `ml_orden_id` sigue apuntando a **una** orden (la primera encontrada del pack); el panel resuelve todas
  por `pack_id_ml`.
- Estado (`pendiente | respondida | cerrada`) recalculado por mensaje (R3):
  - `cerrada`: pregunta borrada/bloqueada en ML.
  - `pendiente`: último mensaje del comprador.
  - `respondida`: último mensaje del negocio.

## `ml_mensajes` (existente) — sin columnas nuevas

- Índice nuevo en `created_at` (cursor de novedades, R2).
- Respuesta a una pregunta: `origen = negocio`, `ml_id = "{question_id}-r"`, `texto = answer.text`,
  `enviado_en = answer.date_created`.
- Si el CRM contestó la pregunta (spec 032), `EnvioRespuestaMercadoLibre` ya crea el mensaje del negocio;
  para no duplicarlo cuando ML notifica la respuesta, ese mensaje pasa a guardarse con el mismo
  `ml_id = "{question_id}-r"`.
