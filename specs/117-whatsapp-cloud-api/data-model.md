# Data Model: Integración con WhatsApp (spec 117)

Prefijo `wa_` (mismo criterio que `ml_`/`tn_`). Sin relaciones polimórficas de Eloquent: el origen de un
mensaje se guarda como `origen_tipo` (string corto: `venta`, `presupuesto`, …) + `origen_id`, resuelto
por `DocumentosEnviables` — evita las barras invertidas de los morphs (gotcha conocido en MySQL) y deja
que Seguimientos sume tipos sin `morphMap`.

## `funciones_avanzadas` (fila nueva)

| clave | nombre | descripcion | disponible | activa | orden |
|---|---|---|---|---|---|
| `whatsapp` | WhatsApp | Enviar comprobantes y presupuestos por WhatsApp (API oficial de Meta) | true | false | siguiente al último |

Insertada por migración idempotente (`updateOrInsert` sin pisar `activa`) y agregada al seeder.

## `wa_configuracion` — fila única

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | siempre 1 (`WhatsappConfiguracion::instancia()`) |
| phone_number_id | string(50), nullable | No secreto |
| waba_id | string(50), nullable | No secreto |
| app_id | string(50), nullable | Necesario para resumable upload |
| app_secret | text, nullable | **cast `encrypted`**, `$hidden`. Firma del webhook |
| access_token | text, nullable | **cast `encrypted`**, `$hidden`. Token permanente del usuario del sistema |
| version_api | string(10) | default `ClienteWhatsapp::VERSION_POR_DEFECTO` |
| verify_token | text | **cast `encrypted`**; 40 chars aleatorios generados al crear; visible para el admin |
| estado | string(20) | `no_configurada` / `conectada` / `caida` (enum `EstadoConexionWhatsapp`) |
| ultimo_error | text, nullable | Motivo de la caída (traducido, sin credenciales) |
| numero_visible | string(30), nullable | `display_phone_number` de Meta |
| nombre_visible | string(150), nullable | `verified_name` |
| estado_nombre | string(30), nullable | `name_status` (APPROVED, PENDING_REVIEW, …) |
| estado_numero | string(30), nullable | `status` (CONNECTED, …) |
| calidad | string(20), nullable | `quality_rating` (GREEN/YELLOW/RED/NA) |
| limite_mensajeria | string(30), nullable | `whatsapp_business_manager_messaging_limit` (TIER_250, …) |
| verificada_en | timestamp, nullable | Última "Probar conexión" exitosa |
| ultimo_webhook_en | timestamp, nullable | Último POST de Meta con firma válida |
| plantillas_sincronizadas_en | timestamp, nullable | |
| actualizada_por | FK → usuarios, nullable, nullOnDelete | |
| timestamps | | |

Reglas: guardar credenciales cambia `estado` a `no_configurada` hasta la próxima prueba exitosa. Los
campos secretos vacíos en el formulario **no** pisan el valor guardado. Sin `phone_number_id` +
`access_token` → `no_configurada`.

## `wa_plantillas`

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| meta_id | string(50), unique | id de la plantilla en Meta |
| nombre | string(191) | 191 y no 512: el índice único `(nombre, idioma)` no entra en utf8mb4 con 512 |
| idioma | string(10) | `es_AR`, `es`, … |
| categoria | string(20) | `UTILITY` / `MARKETING` / `AUTHENTICATION` |
| estado | string(20) | `APPROVED`, `PENDING`, `REJECTED`, `PAUSED`, `DISABLED`, … |
| formato_parametros | string(12) | `positional` / `named` |
| tipo_encabezado | string(12), nullable | `DOCUMENT`, `IMAGE`, `TEXT`, … o null |
| cuerpo | text | Texto del BODY con `{{…}}` |
| variables | json | Lista ordenada de variables del cuerpo (`["1","2"]` o `["nombre", …]`) |
| motivo_rechazo | string(255), nullable | |
| sugerida_para | string(40), nullable | `UsoPlantilla` si la creó el CRM |
| sincronizada_en | timestamp | |
| timestamps | | |

Índice único `(nombre, idioma)`. Una plantilla que desaparece de Meta al sincronizar se marca
`estado = 'ELIMINADA'` (no se borra: puede haber mensajes que la referencian).

## `wa_usos_plantilla`

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uso | string(40), unique | valor de `UsoPlantilla` |
| plantilla_id | FK → wa_plantillas, nullable, nullOnDelete | |
| mapa_variables | json | `{"1":"cliente_nombre","2":"documento_numero",…}` — cada dato debe pertenecer al uso |
| actualizado_por | FK → usuarios, nullable | |
| timestamps | | |

**Listo para enviar** (calculado): plantilla asignada, `estado = APPROVED`, encabezado `DOCUMENT` (para
usos de documento) y **todas** las variables mapeadas a un dato válido del uso.

## `wa_mensajes`

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| direccion | string(10) | `saliente` / `entrante` |
| wamid | string(150), nullable, **unique** | id de Meta. Nulo sólo si Meta rechazó en el momento |
| telefono | string(20) | E.164 con `+` |
| bsuid | string(100), nullable | `user_id` de Meta si viene |
| nombre_perfil | string(150), nullable | Entrantes: `contacts[].profile.name` |
| cliente_id | FK → clientes, nullable, nullOnDelete | |
| origen_tipo | string(30), nullable | `venta`, `presupuesto`, `prueba`, … |
| origen_id | bigint, nullable | Índice `(origen_tipo, origen_id)` |
| origen_etiqueta | string(150), nullable | Snapshot ("Venta 0001-00001234") para el historial aunque se borre |
| uso | string(40), nullable | |
| plantilla_id | FK → wa_plantillas, nullable, nullOnDelete | |
| tipo | string(20) | `template`, `text`, `document`, `image`, `audio`, … |
| cuerpo | text, nullable | Saliente: texto final renderizado. Entrante: `text.body` o `caption` |
| archivo_nombre | string(255), nullable | |
| media_id | string(100), nullable | Saliente: id de `/media`. Entrante: id del archivo (no se descarga) |
| media_mime | string(100), nullable | |
| responde_a_wamid | string(150), nullable | `context.id` de un entrante |
| es_prueba | boolean, default false | |
| usuario_id | FK → usuarios, nullable, nullOnDelete | Quién envió |
| estado | string(12) | `EstadoMensaje`; entrantes nacen `recibido` |
| enviado_en / entregado_en / leido_en / fallido_en | timestamp, nullable | Fechas de cada transición (timestamp de Meta) |
| meta_timestamp | timestamp, nullable | Entrantes: cuándo lo mandó el cliente |
| error_codigo | string(20), nullable | |
| error_mensaje | string(500), nullable | Traducido |
| categoria_facturacion | string(30), nullable | `pricing.category` |
| facturable | boolean, nullable | `pricing.billable` |
| timestamps | | |

Retención: **indefinida** (clarify). Índices: `(direccion, created_at)`, `(estado)`, `(telefono)`,
`(cliente_id)`.

### Máquina de estados (saliente)

```text
(envío HTTP ok) → aceptado(1) → enviado(2) → entregado(3) → leido(4)
(envío HTTP error / timeout) → fallido
aceptado|enviado --failed--> fallido     (ignorado si entregado/leido)
evento de rango ≤ actual → ignorado (idempotente, tolera desorden)
```

## `wa_operaciones_log`

Mismas columnas y semántica que `tn_rest_operaciones_log` (`operacion`, `metodo`, `endpoint`, `sentido`,
`resultado`, `codigo_http`, `duracion_ms`, `mensaje_error`, `payload_bloqueado` (no usado, se mantiene
por simetría), `usuario_id`, `created_at`). Saneado previo: nunca `access_token`, `app_secret`, `pin`,
`Authorization`, ni el cuerpo del PDF. Retención 30 días / 5.000 registros, depuración oportunista.

## Enums (código, sin tabla)

- `UsoPlantilla`: `envio_venta`, `envio_presupuesto`. Método `datos(): DatoPlantilla[]`,
  `requiereDocumento(): bool`, `etiqueta()`.
- `DatoPlantilla`: `cliente_nombre` (nombre de pila, o el nombre sin el teléfono que suele venir
  pegado — ver `NombreCliente`; vacío → "cliente"), `documento_tipo` ("Venta"/"Presupuesto"),
  `documento_numero` (el número que imprime el PDF: en Venta el fiscal si tiene CAE, si no
  `ventas.nro_comprobante`; en Presupuesto el **id**, porque el PDF imprime "PRESUPUESTO {id}"),
  `documento_fecha` (d/m/Y), `documento_total` ("$ 125.400,00"), `empresa_nombre` (razón social de
  `datos_empresa`), `vendedor_nombre` (vacío → nombre del negocio). Método `reemplazo()`.
- `EstadoMensaje`: `aceptado`, `enviado`, `entregado`, `leido`, `fallido`, `recibido`; `rango()`,
  `etiqueta()` en castellano (`aceptado` → "Enviado — esperando confirmación de entrega", `enviado` → "Enviado", "Entregado", "Leído", "Falló", "Recibido").

## Cambios a tablas existentes

- `clientes.telefono_celular`: sin cambio de esquema; se actualiza sólo si el usuario tilda "Guardar
  como celular del cliente" (se guarda el E.164).
