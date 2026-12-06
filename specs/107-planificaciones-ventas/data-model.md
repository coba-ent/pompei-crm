# Data Model: Planificaciones de Venta (spec 107)

**Fecha**: 2026-09-19

Consolidado en `docs/modelo_datos.md` (secciones `tecnicos`, `planificaciones`,
`planificacion_venta`, y la nota de ampliación en `transportistas`).

## `tecnicos` (nueva)

Persona que ejecuta instalaciones. Entidad con **ABM propio**, a diferencia de `transportistas`.

| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| `id` | bigint unsigned PK | no | |
| `nombre` | string(150) | no | Obligatorio |
| `telefono` | string(50) | sí | |
| `especialidad` | string(100) | sí | Texto libre (ej. "Gasista matriculado") |
| `activo` | boolean | no | Default `true`. Baja lógica |
| `created_at` / `updated_at` | timestamp | sí | |

**Reglas**:

- `scopeActivos()` — calco de `Vendedor::scopeActivos()` / `Deposito::scopeActivos()` (spec 101).
- El selector de técnico ofrece **sólo activos**; las planificaciones que referencian a un inactivo
  lo siguen mostrando (la FK no se toca).
- **No se puede eliminar** un técnico con planificaciones asociadas → error explicativo (FR-020),
  mismo criterio que una cuenta de tesorería con operaciones (§11 del doc principal).
- Sin soft delete: la baja se representa con `activo = false`.

## `planificaciones` (nueva)

Evento de trabajo agendado. **No es fiscal, no mueve stock, no es un remito.**

| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| `id` | bigint unsigned PK | no | |
| `tipo` | enum(`instalacion`,`envio`,`otro`) | no | FR-002 |
| `fecha` | date | no | FR-003. Contrato ISO hacia el backend |
| `hora` | time | sí | FR-003. Null = evento sin horario definido (día completo en el Calendario) |
| `estado` | enum(`pendiente`,`realizada`,`cancelada`) | no | Default `pendiente`. FR-004 |
| `direccion` | string(255) | sí | Snapshot editable; no altera la ficha del cliente. FR-007 |
| `notas` | text | sí | |
| `tecnico_id` | FK → `tecnicos` | sí | Aplica a Instalación y Otro. FR-008 |
| `transportista_id` | FK → `transportistas` | sí | Aplica a Envío y Otro. FR-008. **Entidad existente, spec 064** |
| `responsable_id` | FK → `users` | sí | Quien coordina. Distinto del técnico que ejecuta. FR-009 |
| `creado_por_id` | FK → `users` | sí | Auditoría |
| `created_at` / `updated_at` | timestamp | sí | |

**Índices**: `fecha` (el Calendario y la sección filtran por rango de fechas), `estado`, `tipo`.

**Reglas**:

- **Sin soft delete** (principio III no alcanza: no es documento fiscal ni contable). Borrado físico
  con confirmación del usuario. FR-010, `research.md` Decisión 3.
- **Estados libres en cualquier dirección** — no es una máquina de estados de una sola vía. FR-005.
- **Coherencia tipo↔asignado** (FR-008): `instalacion` no admite `transportista_id`; `envio` no
  admite `tecnico_id`; `otro` admite ambos. Ambos son siempre **opcionales**. Se valida en el
  FormRequest, no con un CHECK de base (el tipo puede cambiar en edición).
- **Sin control de solapamiento**: un técnico puede tener dos eventos a la misma hora. Decisión
  consciente de alcance.
- **Ningún efecto colateral**: no crea movimientos de stock, movimientos de tesorería ni
  comprobantes fiscales en ninguno de sus estados. FR-011, verificado por test (SC-004).

### Transiciones de estado

```
        ┌──────────────┐
   ┌───►│  pendiente   │◄───┐
   │    └──────┬───────┘    │
   │           │            │
   │     ┌─────┴─────┐      │
   │     ▼           ▼      │
┌──┴─────────┐  ┌───────────┴──┐
│ realizada  │◄►│  cancelada   │
└────────────┘  └──────────────┘
```

Todas las transiciones están permitidas (FR-005). El estado inicial al crear es siempre
`pendiente` (FR-004).

## `planificacion_venta` (nueva — tabla pivote)

Relación **muchos a muchos** entre eventos y ventas.

| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| `id` | bigint unsigned PK | no | |
| `planificacion_id` | FK → `planificaciones` | no | `cascadeOnDelete` |
| `venta_id` | FK → `ventas` | no | `cascadeOnDelete` |

**Índice único compuesto**: `(planificacion_id, venta_id)` — una venta no se asocia dos veces al
mismo evento.

**Por qué muchos a muchos** (decisión del usuario, 19/09/2026): un reparto entrega varias ventas en
la misma vuelta → **un** evento con N ventas, no N eventos. Y una venta puede tener varias
planificaciones (un envío y una instalación). Ver `research.md` Decisión 1.

**Consecuencias**:

- La sección del detalle de Venta lee `$venta->planificaciones` (`belongsToMany`).
- Una planificación que agrupa cinco ventas aparece en las cinco secciones.
- **La dirección se precarga sólo con exactamente una venta asociada** (FR-007): con varias no hay
  un único domicilio correcto.
- Un evento que se queda **sin ventas sigue existiendo** como planificación suelta; el sistema no lo
  elimina automáticamente (edge case de la spec).
- Eliminar una planificación elimina sus vínculos, **sin afectar las ventas**.

## `transportistas` (existente — spec 064, NO se modifica la tabla)

Se le agrega únicamente la relación `hasMany(Planificacion)` en el modelo. **Estructura intacta**:
sigue siendo sólo `id` + `nombre`, con alta al vuelo y sin ABM propio. FR-022 prohíbe explícitamente
crear una entidad nueva de transportistas.

## `ventas` (existente — NO se modifica la tabla)

Se le agrega únicamente la relación `belongsToMany(Planificacion)` en el modelo. Ninguna columna
nueva, ninguna lógica de venta alterada.

## Permisos nuevos (en `PermisoSeeder`)

Siguiendo el catálogo granular `modulo.accion` existente:

```
'planificaciones' => [
    'ver'      => 'Ver planificaciones',
    'crear'    => 'Crear planificaciones',
    'editar'   => 'Editar planificaciones',
    'eliminar' => 'Eliminar planificaciones',
],
'tecnicos' => [
    'ver'      => 'Ver técnicos',
    'crear'    => 'Crear técnicos',
    'editar'   => 'Editar técnicos',
    'eliminar' => 'Eliminar técnicos',
],
```

## Ampliación 2026-12-05

- **Sin cambios de esquema** para US6: la planificación creada desde la emisión es una fila normal de
  `planificaciones` + su fila en `planificacion_venta`.
- `planificacion_venta.created_at/updated_at` existían en la migración pero quedaban `NULL`: las
  relaciones `belongsToMany` pasan a `->withTimestamps()` en ambos modelos.
