# Data Model: Quitar "Funciones Avanzadas"

## Tabla eliminada: `funciones_avanzadas`

Se elimina entera (esquema en `docs/modelo_datos.md`, sección `funciones_avanzadas`). Antes de
borrarla, la migración:

- copia `activa` de la fila `clave='mercadolibre_bot'` a `ml_bot_configuracion.activo`;
- informa las filas con `disponible=1 AND activa=0` (funciones construidas que estaban apagadas y
  pasan a estar siempre habilitadas).

## Columna nueva: `ml_bot_configuracion.activo`

| Campo | Tipo | Notas |
|---|---|---|
| activo | boolean, default false | Encendido del bot de sugerencias (spec 033). Antes vivía en `funciones_avanzadas` (fila `mercadolibre_bot`). Editable desde Configuración → Mercado Libre → Bot. |

Modelo `MercadoLibreBotConfiguracion`: `activo` en `$fillable` y cast `boolean`.

## Permiso eliminado: `permisos.codigo = 'configuracion.funciones'`

Se borra la fila; sus asignaciones en `permiso_rol` caen por `cascadeOnDelete`. `PermisoSeeder` deja
de declararlo.

## Condiciones derivadas (sin persistencia nueva)

| Condición | Fuente | Memo |
|---|---|---|
| Facturación electrónica habilitada | existe `certificados_fiscales` con `activo=1` | por request |
| WhatsApp configurada | `wa_configuracion` id 1 con `phone_number_id` y `access_token` cargados | por request |
| Mercado Libre operable | `ml_cuentas` con `estado='conectada'` (+ `ml_configuracion.modo_solo_lectura` para escrituras) | — (sin cambios) |
| Tiendanube operable | `tn_conexion_rest` completa y no caída (+ `modo_solo_lectura`) | — (sin cambios) |

## Reversión (`down()`)

Recrea `funciones_avanzadas` con su esquema original y 8 filas (facturacion_electronica, mercadolibre,
tiendanube, abonos, retenciones, depositos, whatsapp activas y disponibles; mercadolibre_bot con el
valor de `ml_bot_configuracion.activo`), quita `ml_bot_configuracion.activo` y recrea el permiso
`configuracion.funciones` (sin reasignarlo a roles).
