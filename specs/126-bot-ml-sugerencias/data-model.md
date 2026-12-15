# Data Model: Bot ML — sugerencias en producción

## `ml_sugerencias` (existente, se amplía)

Una fila por decisión del bot sobre una tanda. `ml_mensaje_id` es el último mensaje de la tanda.

| Columna nueva | Tipo | Notas |
|---|---|---|
| `ml_conversacion_id` | FK nullable → `ml_conversaciones`, cascade | se completa en las filas viejas desde el mensaje |
| `modo` | string(20) nullable | `automatico`/`sugerencia`/`persona`/`no_contesta`/`esperar`/`no_interviene` (el de la Decisión); vacío en filas de la spec 033 |
| `caso` | string(40) nullable | código del catálogo u `otro` |
| `motivo` | text nullable | regla o explicación de la IA |
| `aviso` | string(255) nullable | explicación corta para la pantalla cuando la ve una persona (`motivo` puede citar al comprador o ser técnico) |
| `confianza` | decimal(4,3) nullable | |
| `modelo` | string(80) nullable | |
| `costo_usd` | decimal(10,6) default 0 | |
| `deriva` | boolean default false | la conversación queda derivada a una persona |
| `pedida_por` | FK nullable → `users` | vacío = la generó el bot solo |
| `reemplazada_en` | timestamp nullable | una decisión posterior cubre la misma tanda; nunca en una descartada, para que el error se siga contando |
| `descartada_en` / `descartada_por` | timestamp / FK `users`, nullable | "No corresponde" |

`estado` (existente, string 20): `generando` → `lista` (hay texto) · `persona` (la ve una persona) ·
`sin_accion` (cierre, sólo foto, persona reciente, ya atendido) · `error`.

Índices: (`ml_conversacion_id`, `created_at`), (`modo`, `created_at`).

**Vigente**: sin `reemplazada_en` ni `descartada_en`, `estado` ≠ `sin_accion`, y sin mensaje del negocio
posterior a su mensaje.

La migración marca `reemplazada_en` en todas las filas existentes (textos libres de la spec 033), para que
ninguna vuelva a mostrarse ni entre en el informe.

## `ml_gestiones` (nueva)

| Columna | Tipo | Notas |
|---|---|---|
| `id` | | |
| `ml_conversacion_id` | FK → `ml_conversaciones`, cascade | |
| `ml_sugerencia_id` | FK nullable → `ml_sugerencias`, null on delete | la que la abrió |
| `tipo` | string(20) | `factura` · `cambio` · `entrega` · `embalaje` |
| `detalle` | text | texto del comprador; los pedidos repetidos se agregan con su fecha |
| `estado` | string(12) default `abierta` | `abierta` → `resuelta` ⇄ `abierta`; `abierta` → `descartada` |
| `cerrada_por` / `cerrada_en` | FK `users` / timestamp, nullable | se vacían al reabrir |
| timestamps | | |

Índices: (`estado`), (`ml_conversacion_id`, `tipo`, `estado`).

**Regla**: una sola `abierta` por (conversación, tipo). Se garantiza con `lockForUpdate` sobre la
conversación al crear o reabrir. Reabrir con otra abierta del mismo tipo → rechazado.

| Caso del catálogo | `tipo` | Etiqueta |
|---|---|---|
| `factura` | `factura` | Factura pedida |
| `danado` | `cambio` | Cambio pendiente |
| `entrega` | `entrega` | Indicación de entrega |
| `embalaje` | `embalaje` | Embalaje extra |

## `config/bot_mensajeria.php`

- `ia.tope_usd_por_dia` (0.50), `espera_segundos` (60), `max_caracteres` (350), `sugerencia_vencida_segundos`
  (120), `criterio_automatico` (`min_enviadas` 15, `min_sin_cambios` 0.95).
- `gestiones`: tipo → etiqueta e ícono. Cada caso con acción suma `gestion` (uno de esos tipos);
  `CatalogoCasos` valida que exista y que los textos, con el agregado y el estado de envío más largo, entren
  en 350 caracteres.

## `ml_bot_configuracion`

Sin cambios de esquema. `instrucciones_tono` queda sin uso.

## Relaciones

`MercadoLibreConversacion` hasMany sugerencias y gestiones; `gestionesAbiertas`.
Venta → `mlOrden` → conversación post-venta cuyo `pack_id_ml` es `ml_order_id` o `ml_pack_id` de la orden.
