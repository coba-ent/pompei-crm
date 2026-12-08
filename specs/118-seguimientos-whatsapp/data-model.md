# Data Model: Seguimientos por WhatsApp (spec 118)

Tablas nuevas: `seguimientos`, `seguimientos_configuracion`, `productos_recambio`, `recambio_clientes`.
Columnas nuevas en `clientes`. Enums de código nuevos/ampliados (sin migración): `UsoPlantilla`,
`DatoPlantilla`, `EstadoSeguimiento`, `TipoSeguimiento`, `OrigenSeguimiento`, `MotivoSeguimiento`.

## `seguimientos`

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| tipo | string(20) | `presupuesto` / `recambio` (`TipoSeguimiento`) |
| estado | string(20) | `programado`, `enviando`, `enviado`, `cancelado`, `fallido`, `omitido` (`EstadoSeguimiento`) |
| origen | string(20) | `boton`, `regla`, `compra`, `manual` (`OrigenSeguimiento`) |
| cliente_id | FK → clientes, `cascadeOnDelete` | destinatario (`clientes` no tiene soft delete: borrar un cliente borra sus seguimientos, que ya no podrían enviarse) |
| presupuesto_id | FK → presupuestos, nullable, `nullOnDelete` | tipo `presupuesto` (los presupuestos se borran físicamente: el seguimiento queda sin link y, si estaba programado, el observer lo cancela antes) |
| producto_recambio_id | FK → productos_recambio, nullable | tipo `recambio` |
| venta_id | FK → ventas, nullable | venta que originó el recordatorio (origen `compra`) |
| telefono | string(20), nullable | E.164 elegido al programar; null = se resuelve al enviar |
| nombre_saludo | string(60), nullable | null = el que se deduce del cliente |
| programado_para | datetime (UTC) | |
| clave_programado | string(80), nullable, **unique** | ver research R5: no null sólo en `programado`/`enviando` |
| reclamado_en | datetime, nullable | inicio del envío (R2) |
| envio_automatico | boolean, nullable | true = lo mandó el comando (cuenta para el tope diario); false = "Enviar ahora" |
| enviado_en | datetime, nullable | |
| wa_mensaje_id | FK → wa_mensajes, nullable, `nullOnDelete` | mensaje resultante |
| motivo | string(40), nullable | `MotivoSeguimiento` (cancelación, omisión o falla) |
| motivo_detalle | string(500), nullable | texto traducido del error de Meta, etc. |
| reintento_de_id | FK → seguimientos, nullable | intento anterior (FR-034) |
| respuesta_mensaje_id | FK → wa_mensajes, nullable, `nullOnDelete` | primer entrante del mismo teléfono (R9) |
| respondido_en | datetime, nullable | |
| creado_por_id | FK → users, nullable, `nullOnDelete` | null = sistema |
| actualizado_por_id | FK → users, nullable, `nullOnDelete` | |
| timestamps | | |

Índices: `(estado, programado_para)`, `(presupuesto_id, estado)`, `(producto_recambio_id, cliente_id,
estado)`, `(cliente_id)`, `(telefono, enviado_en)`.

**Transiciones**:

```text
programado ──reclamo──▶ enviando ──OK Meta──▶ enviado
    │                      │──error Meta────▶ fallido
    │                      └──>10 min sin fin─▶ fallido (motivo interrumpido)
    ├──motivo deja de valer / usuario cancela──▶ cancelado
    └──sin teléfono / sin plantilla al vencer──▶ omitido (sin teléfono) | sigue programado (sin plantilla, FR US5-3)
fallido | omitido ──Reintentar──▶ (registro nuevo, programado, reintento_de_id = anterior)
```

El detalle posterior al envío (entregado, leído, fallido por webhook) sale de `wa_mensajes.estado`; la
tabla muestra un **estado visible** combinado: `Enviado` → `Entregado` → `Leído` → `Respondido`, o
`Fallido` si el mensaje falló en Meta.

`MotivoSeguimiento`: `presupuesto_convertido`, `presupuesto_rechazado`, `presupuesto_aceptado`,
`presupuesto_eliminado`, `regla_desactivada`, `producto_sin_recambio`, `cliente_excluido`,
`cliente_no_acepta`, `venta_eliminada`, `cancelado_usuario`, `sin_telefono`,
`interrumpido`, `error_meta`, `marketing_rechazado` (131050), `limite_marketing` (131049).

## `seguimientos_configuracion` (fila única)

| Campo | Tipo | Default |
|---|---|---|
| regla_activa | boolean | false |
| regla_dias | unsigned tinyint (1–90) | 7 |
| regla_importe_minimo | decimal(14,2), nullable | null |
| regla_activada_en | datetime, nullable | |
| ventana_desde | time | 09:00 |
| ventana_hasta | time | 20:00 |
| ventana_dias | json (ISO 1=lun … 7=dom) | `[1,2,3,4,5,6]` |
| tope_diario | unsigned smallint (1–2000) | 100 |
| actualizada_por_id | FK → users, nullable | |
| timestamps | | |

## `productos_recambio`

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| producto_id | FK → productos, **unique**, `cascadeOnDelete` | |
| intervalo_meses | unsigned tinyint (1–36) | |
| nombre_mensaje | string(80), nullable | cómo se nombra en el mensaje ("el cartucho del purificador"); null = nombre del producto, que en la base arrastra códigos y marcas |
| activo | boolean | desmarcar = `false` (conserva historial) |
| desde | datetime | corte para compras nuevas (R8); se renueva al reactivar |
| historicas_incluidas_en | datetime, nullable | cuándo se corrió "Incluir compras anteriores" |
| creado_por_id | FK → users, nullable | |
| timestamps | | |

## `recambio_clientes`

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| producto_recambio_id | FK → productos_recambio, cascade | |
| cliente_id | FK → clientes, `cascadeOnDelete` | unique con el anterior |
| origen | string(10) | `compra` / `manual` |
| ultima_compra_en | date, nullable | |
| ultima_venta_id | FK → ventas, nullable, `nullOnDelete` | |
| proxima_fecha | date, nullable | manual o vencido aceptado por el admin |
| telefono | string(20), nullable | manual |
| excluido | boolean, default false | quitado de la lista (FR-024) |
| excluido_en | datetime, nullable | |
| vencido_pendiente | boolean, default false | histórico ya vencido esperando decisión del admin (FR-023) |
| timestamps | | |

## `clientes` (columnas nuevas)

| Campo | Tipo | Notas |
|---|---|---|
| no_enviar_seguimientos | boolean, default false | FR-008 |
| no_enviar_seguimientos_en | datetime, nullable | |
| no_enviar_seguimientos_motivo | string(100), nullable | "Pidió no recibir promociones en WhatsApp" / "Marcado a mano" |

## Enums de WhatsApp ampliados (sin migración)

- `UsoPlantilla`: `seguimiento_presupuesto` (requiere documento, sugerida MARKETING) y
  `recordatorio_recambio` (sin documento, sugerida MARKETING). Nuevo método `categoriaSugerida()`.
- `DatoPlantilla`: `dias_desde_emision`, `producto_nombre`, `fecha_ultima_compra`.

Cuerpos sugeridos:

- `crm_seguimiento_presupuesto`: "Hola {{1}}, ¿cómo estás? Te escribimos por el presupuesto N° {{2}}
  que te pasamos hace {{3}} días. ¿Pudiste resolverlo? Cualquier consulta, estamos a tu disposición."
- `crm_recordatorio_recambio`: "Hola {{1}}, ¿cómo estás? Ya pasó un tiempo desde que compraste
  {{2}} ({{3}}) y es momento de cambiarlo. Si querés coordinar el recambio, respondé este mensaje."

## Permisos (PermisoSeeder, módulo `seguimientos`)

`seguimientos.ver`, `seguimientos.gestionar`. Sin asignar a roles (Admin pasa por `Gate::before`).
