# Contrato: endpoints internos del CRM (spec 118)

Respuestas JSON `{ok, mensaje?, …}`; validación 422 con `errors` estándar. Todo el grupo responde 404
si WhatsApp no está configurado (middleware `whatsapp.configurada`, spec 119). Fechas hacia/desde el backend en ISO (`YYYY-MM-DD` y
`YYYY-MM-DDTHH:MM` hora de Argentina); la UI usa `data-fecha-ar` (CLAUDE.md #6).

## Programar desde un presupuesto — prefijo `seguimientos/presupuesto/{presupuesto}`, nombre `seguimientos.presupuesto.*`

Permiso: `seguimientos.gestionar` + `presupuestos.ver`.

| Método | Ruta | Nombre | Cuerpo | Respuesta |
|---|---|---|---|---|
| GET | `/` | `.contexto` | — | `{listo, motivo?, puede_programar, motivo_no_puede? ("El presupuesto ya pasó a venta", …), programado:{id, programado_para, telefono, origen, creado_por}?, telefonos:[…mismo formato spec 117…], telefono_propuesto, vista_previa:{archivo_nombre, cuerpo_con_marca, marca_nombre, nombre_saludo, nombre_reemplazo}, anteriores:[{fecha, estado_visible, telefono, respuesta?}]}` |
| POST | `/` | `.programar` | `cuando` ∈ `48h`,`72h`,`7d`,`fecha`; `fecha_hora?` (si `fecha`, futura); `telefono` (mismo criterio que el envío manual: `+54 9` implícito); `nombre_saludo?` (≤60) | 200 `{ok, seguimiento:{…}}` · 409 si ya hay uno programado (`{ok:false, programado:{…}}`) · 422 si el presupuesto no califica |

## Pantalla Seguimientos — prefijo `seguimientos`, nombre `seguimientos.*`

| Método | Ruta | Nombre | Permiso | Cuerpo | Respuesta |
|---|---|---|---|---|---|
| GET | `/` | `.index` | `seguimientos.ver` | — | vista Blade (pestañas Seguimientos · Recambio* · Configuración*; *sólo Admin) |
| POST | `/data` | `.data` | `seguimientos.ver` | DataTables + `estado?`, `tipo?`, `origen?`, `cliente_id?`, `desde?`, `hasta?` | DataTables JSON: id, tipo, cliente, origen (documento/producto con link), teléfono, programado_para (dd/mm/aaaa hh:mm AR), "sale el" si cae fuera de ventana, origen, estado_visible (badge), motivo, respuesta (texto corto), creado_por, acciones |
| GET | `/kpis` | `.kpis` | `seguimientos.ver` | mismos filtros | `{programado, enviado, respondido, cancelado, fallido, omitido}` |
| POST | `/{seguimiento}/cancelar` | `.cancelar` | `seguimientos.gestionar` | — | `{ok}`; 422 si no está `programado` |
| POST | `/{seguimiento}/reprogramar` | `.reprogramar` | `seguimientos.gestionar` | `fecha_hora` (futura) | `{ok}`; 422 si no está `programado` |
| POST | `/{seguimiento}/enviar-ahora` | `.enviarAhora` | `seguimientos.gestionar` | — | `{ok, mensaje}` (pasa por la verificación de FR-003 y el reclamo atómico; ignora ventana y tope) · 409 si otro proceso lo está enviando |
| POST | `/{seguimiento}/reintentar` | `.reintentar` | `seguimientos.gestionar` | `telefono?`, `fecha_hora?` (vacía = ahora) | `{ok, seguimiento}`: crea uno nuevo con `reintento_de_id`; 422 si el original no está `fallido`/`omitido` o el cliente no acepta seguimientos |
| POST | `/clientes/{cliente}/no-enviar` | `.clientes.noEnviar` | `seguimientos.gestionar` | `valor` (bool) | `{ok}`; al marcar cancela sus programados (`cliente_no_acepta`) |

## Recambio (sólo Admin) — prefijo `seguimientos/recambio`, nombre `seguimientos.recambio.*`

| Método | Ruta | Nombre | Cuerpo | Respuesta |
|---|---|---|---|---|
| GET | `productos` | `.productos` | — | `{productos:[{id, producto:{id,codigo,nombre}, intervalo_meses, activo, integrantes, programados, vencidos_pendientes}]}` |
| POST | `productos` | `.productos.guardar` | `producto_id`, `intervalo_meses` (1–36), `incluir_anteriores` (bool) | `{ok, programados, vencidos}` |
| PUT | `productos/{productoRecambio}` | `.productos.actualizar` | `intervalo_meses`, `activo` | `{ok}`; desactivar cancela pendientes (`producto_sin_recambio`); cambiar intervalo recalcula los programados de origen `compra` |
| POST | `productos/{productoRecambio}/clientes/data` | `.clientes.data` | DataTables + `estado?` (`activos`/`excluidos`/`vencidos`) | DataTables JSON: cliente, teléfono propuesto, última compra (link a la venta), próximo recordatorio, origen, acciones |
| POST | `productos/{productoRecambio}/clientes` | `.clientes.agregar` | `cliente_id`, `proxima_fecha` (≥ hoy), `telefono?` | `{ok}` |
| POST | `productos/{productoRecambio}/vencidos/aceptar` | `.vencidos.aceptar` | `ids[]` o `todos=1`, `proxima_fecha` | `{ok, programados}` |
| DELETE | `productos/{productoRecambio}/clientes/{integrante}` | `.clientes.quitar` | — | `{ok}` (marca `excluido`, cancela pendientes) |
| POST | `productos/{productoRecambio}/clientes/{integrante}/restaurar` | `.clientes.restaurar` | — | `{ok}` |

## Configuración del módulo (sólo Admin) — `seguimientos/configuracion`, nombre `seguimientos.configuracion.*`

| Método | Ruta | Nombre | Cuerpo | Respuesta |
|---|---|---|---|---|
| GET | `/` | `.mostrar` | — | `{regla_activa, regla_dias, regla_importe_minimo, regla_activada_en, ventana_desde, ventana_hasta, ventana_dias, tope_diario, usos:[{uso, etiqueta, listo, motivo, plantilla, categoria}]}` |
| PUT | `/` | `.guardar` | los mismos campos editables | `{ok}`; desactivar la regla cancela los de origen `regla` (`regla_desactivada`) |

Los usos `seguimiento_presupuesto` y `recordatorio_recambio` se asignan en la pantalla existente
Configuración → WhatsApp → Usos (contrato de la spec 117 sin cambios; `plantillas/sugeridas/{uso}` crea
la plantilla con la categoría de `UsoPlantilla::categoriaSugerida()`).

## Comando

`php artisan seguimientos:procesar {--sin-enviar}` — cada minuto desde el scheduler
(`withoutOverlapping`). `--sin-enviar` reconcilia y cancela sin llamar a Meta (para pruebas y
diagnóstico). Sale sin hacer nada si la función `whatsapp` está inactiva o la integración no está
`conectada` (los programados quedan para la próxima corrida).

## Webhook (cambios sobre el de la spec 117)

- Estado `failed` con código 131050 → el seguimiento asociado queda visible como fallido con motivo
  `marketing_rechazado` y el cliente pasa a `no_enviar_seguimientos` (cancelando sus programados).
- Estado `failed` con código 131049 → motivo `limite_marketing` (reintento manual, no antes de 24 h:
  la acción Reintentar propone esa fecha).
- Mensaje entrante → asigna `respuesta_mensaje_id` al seguimiento enviado más reciente a ese teléfono
  en los últimos 7 días (R9).

## UI

- `presupuestos/_row_actions.blade.php` y `presupuestos/documento.blade.php`: "Programar seguimiento"
  (`.js-seguimiento-programar`, `data-id`), visible con función `whatsapp` activa y
  `seguimientos.gestionar`.
- `presupuestos/documento.blade.php`: tarjeta "Seguimiento" con el programado (Cambiar fecha /
  Cancelar). Los enviados ya aparecen en "Envíos anteriores" del modal de WhatsApp (origen presupuesto).
- Sidebar: Mensajería → Seguimientos (desplegable propio, revisado 08/12/2026; antes colgaba de Ingresos).
