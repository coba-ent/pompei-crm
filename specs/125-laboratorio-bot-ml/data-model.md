# Data Model: Laboratorio del bot de mensajería de ML

Sin tablas nuevas ni cambios de esquema. Todo es configuración versionada, objetos en memoria y
archivos locales fuera del repo.

## Configuración — `config/bot_mensajeria.php`

| Clave | Env | Default |
|---|---|---|
| `ia.base_uri` | `BOT_IA_BASE_URI` | `https://openrouter.ai/api/v1` |
| `ia.api_key` | `OPENROUTER_API_KEY` | — |
| `ia.modelo` | `BOT_IA_MODELO` | `anthropic/claude-haiku-5.5` (elegido en la calibración; arrancó con `openai/gpt-4o-mini`) |
| `ia.umbral_confianza` | `BOT_IA_UMBRAL` | `0.8` (casos automáticos) |
| `ia.umbral_sugerencia` | `BOT_IA_UMBRAL_SUGERENCIA` | `0.7` (casos en modo sugerencia; agregado en la calibración) |
| `ia.tope_usd_por_corrida` | `BOT_IA_TOPE_USD` | `2` |
| `ia.timeout_segundos` | — | `30` |
| `tanda_minutos` | — | `10` |
| `ventana_humano_horas` | — | `24` |
| `laboratorio.ruta_datos` | `BOT_LABORATORIO_DATOS` | `null` |
| `reglas.riesgo` | — | lista de expresiones (denuncia, estafa, abogado, defensa del consumidor, devolución rechazada, …) |
| `reglas.cierre` | — | lista de expresiones de cierre cortas |
| `casos` | — | catálogo (abajo) |

## Caso del catálogo (`casos.<codigo>`)

| Campo | Descripción |
|---|---|
| `nombre` | "Pide factura", … |
| `descripcion` | Para la IA: qué es y ejemplos parafraseados (sin datos personales) |
| `modo` | `automatico` \| `sugerencia` \| `persona` |
| `textos` | Variantes: `default`; `cadeteria` / `mercado_envios` (entrega); `sin_foto` (dañado, agregado) |
| `accion` | Texto de la acción que dejaría en el CRM (sólo se describe) |
| `alto_riesgo` | bool (casos de persona que generan error grave si se contestan solos) |
| `requiere` | Condición de contexto: `envio_conocido` (entrega), `botiquin` (instalación) |

Catálogo v1: `factura` (automático), `entrega` (automático, requiere envío conocido), `danado`
(automático), `cuando_llega` (sugerencia; texto genérico provisorio — el estado real del envío se
integra en el paso 4), `instalacion` (sugerencia, requiere botiquín), `embalaje` (sugerencia),
`equivocado`, `cambio_modelo`, `compra_duplicada`, `reclamo` (persona, alto riesgo), `cambio_direccion`
(persona; agregado al armar el catálogo: el estudio §2.3 manda los cambios de dirección a una persona),
`consulta_producto`, `garantia` (persona) — 13 casos.

**Validación**: al cargar el catálogo, ningún texto puede contener teléfonos, mails ni URLs (regla
del estudio §3.1) y todos los códigos de modo/variante deben ser válidos; si no, error al arrancar los
comandos.

## Objetos en memoria

- **MensajeTanda**: `de` (comprador|negocio), `texto`, `adjunto` (bool), `fecha`.
- **Tanda**: lista de `MensajeTanda` del comprador + `inicio`.
- **ContextoTanda**: `previos` (mensajes anteriores), `envio` (`cadeteria`|`mercado_envios`|null),
  `botiquin` (bool|null), `hay_foto` (en la tanda o en previos), `humano_reciente` (bool),
  `atendidos` (códigos ya atendidos por el bot en la conversación).
- **Decision**: `caso_detectado` (código|otro|null), `modo` (`automatico`|`sugerencia`|`persona`|
  `no_contesta`|`esperar`|`no_interviene`), `texto` (nullable), `accion` (nullable), `motivo`
  (regla aplicada o "IA"), `confianza` (nullable), `costo_usd`, `error` (nullable).

## Archivos locales (fuera de git, `BOT_LABORATORIO_DATOS`)

- `historial.jsonl` — del estudio (líneas `tipo=post_venta` con `pack`, `mensajes[{de, fecha, texto, adjunto}]`).
- `etiquetas.json` — `{ "<pack>": ["factura", "entrega"] }`. Puede incluir `aviso_negocio` (conversación
  iniciada por Pompei): no es un caso del catálogo; para el puntaje equivale a "no atender nada".
- `contexto.json` — `{ "<pack>": {"envio": "cadeteria"|"mercado_envios"|null, "titulos": [...], "botiquin": bool} }`.
- `reportes/examen-AAAAMMDD-HHMMSS.json` — resultado completo (incluye textos; nunca al repo).
