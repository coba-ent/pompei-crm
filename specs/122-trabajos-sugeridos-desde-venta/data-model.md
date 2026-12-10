# Data Model — Spec 122

## `trabajos` (se amplía, spec 120)

| Columna | Tipo | Notas |
|---|---|---|
| producto_id | FK → productos, nullable, **unique**, nullOnDelete | Producto de servicio que cobra este trabajo en la venta |
| tecnico_id | FK → tecnicos, nullable, nullOnDelete | Técnico que hace el trabajo (se precarga en la planificación) |

Migración: agrega las columnas y vincula los trabajos existentes cuyo nombre sale de un producto activo
"… Mauricio" (research D2). `down()` quita las columnas.

## Modelo `Trabajo`
- `producto(): BelongsTo`, `tecnico(): BelongsTo`.
- `static nombreDesdeProducto(string $nombreProducto): string` (regla de limpieza, research D2).
- `static sugeridos(array $productoIds): array` → `['trabajos' => Collection, 'tecnico' => ?Tecnico]`.

## Lecturas
- Ítems de venta: `venta_items.producto_id` de las ventas pedidas.
