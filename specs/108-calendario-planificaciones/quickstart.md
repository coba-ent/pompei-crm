# Quickstart: validación del Calendario (spec 108)

> ⚠️ **Requiere la spec 107 implementada.** Sin planificaciones no hay nada que mostrar.
> ⚠️ **Todo se valida en LOCAL.** El VPS está en uso real; nunca se prueba ahí.

## Prerrequisitos

```bash
# La 107 ya debe estar migrada y seedeada
php artisan migrate
npm run dev
```

Cargar datos de prueba variados: eventos de los 3 tipos, en los 3 estados, con y sin hora, alguno
que agrupe varias ventas, y alguno sin venta asociada.

## Tests automatizados

```bash
php artisan test --filter=CalendarioEventos
```

| Test | Qué prueba | Requisito |
|---|---|---|
| Rango visible | sólo devuelve eventos entre `start` y `end` | FR-007 |
| Agrupación única | un evento con 5 ventas devuelve **1** entrada, no 5 | FR-006, SC-005 |
| `allDay` | evento sin hora → `allDay: true`; con hora → `false` + hora correcta | FR-005 |
| Filtros | tipo/estado/técnico/transportista acotan el resultado | FR-016 |
| Permisos | sin `planificaciones.ver` no se accede | FR-020 |

## Validación manual

### Escenario 1 — Ver qué hay planificado (US1)

1. Abrir el Calendario desde el sidebar.
2. **Verificar**: los eventos aparecen en sus fechas correctas.
3. **Verificar**: el calendario está **en español** (meses, días, botones) — FR-003.
4. Cambiar entre vistas **mes / semana / día** → los eventos se mantienen, sin recarga (FR-002).
5. **Verificar**: los eventos se distinguen por **tipo** (color) y **estado** (apariencia) — FR-004.
6. **Verificar**: el tipo también se lee **en el texto** del evento, no sólo por color
   (accesibilidad, `research.md` Decisión 6).
7. En vista semanal: **verificar** que un evento **con hora** está en su franja y uno **sin hora**
   aparece como día completo (FR-005).
8. Navegar a un mes vacío → se muestra vacío, sin errores (edge case).

### Escenario 2 — Gestionar desde el calendario (US2)

1. Clic en un evento → se abre el modal **sin recargar** (FR-009).
2. **Verificar**: es **el mismo modal** de la spec 107, no un formulario paralelo (FR-026).
3. Editar un campo y guardar → el cambio se ve en la grilla en el lugar, con toast (FR-012).
4. Marcar el evento **Realizado** → cambia su apariencia en la grilla (FR-004).
5. Clic en un **día vacío** → se abre el alta con esa **fecha precargada** (FR-011).
   **Verificar** que la fecha llegó bien (probar con un día ≤ 12 — el bug de locale).
6. Eliminar un evento desde el calendario.
7. **Verificar en el detalle de la venta** que lo tenía: ya no aparece (FR-013 — es el mismo dato).

### Escenario 3 — Filtros (US3)

1. Filtrar por tipo **Instalación** → sólo instalaciones (FR-016).
2. **Navegar a otro mes** → **verificar que el filtro se mantiene** (FR-017).
3. Cambiar de vista → el filtro sigue aplicado (FR-017).
4. Borrar filtros → vuelven todos los eventos (FR-018).

### Escenario 4 — Reprogramar arrastrando (US4)

1. Arrastrar un evento a otra fecha → toast de éxito, queda en la fecha nueva (FR-014).
2. **Verificar en el detalle de la venta**: figura la fecha nueva.
3. **Probar el fallo**: cortar la red (o forzar un error en el endpoint) y arrastrar un evento.
   **Verificar que el evento vuelve visualmente a su fecha original** y se informa el error
   (FR-015). ← *Este es el caso importante: sin la reversión, el usuario cree que reprogramó y no lo
   hizo.*

### Escenario 5 — Casos de borde

1. **Evento agrupador**: un evento con 5 ventas aparece **una sola vez** en el calendario (FR-006,
   SC-005), no cinco veces.
2. **Día con muchos eventos**: cargar ~15 eventos el mismo día → la celda no desborda ni rompe la
   grilla; ofrece ver los que no entran.
3. **Navegación rápida**: apretar "mes siguiente" 4-5 veces seguido rápido → **verificar que la
   grilla termina mostrando el mes visible**, no uno anterior (FR-008, la carrera de respuestas).
4. **Evento cancelado**: sigue visible y claramente distinguible del trabajo pendiente.
5. **Evento sin venta asociada**: se muestra bien, sin enlaces rotos.
6. **Usuario sin permiso de edición**: puede ver el calendario, no puede modificar (FR-020).

### Escenario 6 — Volumen (SC-004)

Cargar ~100 eventos en un mismo mes y abrirlo. **Verificar** que la grilla se dibuja sin degradarse
y sin desbordar.

## Checklist de reglas obligatorias de CLAUDE.md

- [ ] Ninguna operación recargó la página
- [ ] Todas las notificaciones son toasts (ningún `alert()`)
- [ ] Los selectores de filtro son Select2
- [ ] Ningún `<input type="date">` (tampoco en los filtros de fecha si los hubiera)
- [ ] El modal es el **reutilizado** de la 107, no una copia
- [ ] No se agregó ninguna dependencia nueva de calendario (FR-025)
