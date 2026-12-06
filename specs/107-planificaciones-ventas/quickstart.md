# Quickstart: validación de Planificaciones (spec 107)

Guía de validación **manual en el navegador**, más los tests automatizados que deben quedar en
verde. Recordá la regla del proyecto: la suite verde no garantiza nada en MySQL estricto — hay que
validar en el navegador (ver memoria "MySQL estricto vs tests en SQLite").

> ⚠️ **Todo esto se valida en LOCAL.** El VPS está en uso real; nunca se prueba ahí.

## Prerrequisitos

```bash
php artisan migrate
php artisan db:seed --class=PermisoSeeder   # permisos nuevos de planificaciones/tecnicos
npm run dev                                  # o npm run build
```

## Tests automatizados

```bash
php artisan test --filter=Planificacion
php artisan test --filter=TecnicoAbm
```

Deben cubrir como mínimo:

| Test | Qué prueba | Requisito |
|---|---|---|
| `PlanificacionCrudTest` | alta, edición, cambio de estado, borrado | FR-001..FR-005, FR-010 |
| `PlanificacionVentasMultiplesTest` | un evento con N ventas; quitar una deja el resto; evento sin ventas sobrevive | FR-006, FR-007a, US4 |
| `PlanificacionSinEfectosTest` | **ninguna operación crea movimientos de stock, tesorería ni comprobantes** | FR-011, SC-004 |
| `TecnicoAbmTest` | alta/edición, inactivo no se ofrece pero sigue visible en históricas, no se elimina con asociaciones | FR-017..FR-020 |

## Validación manual

### Escenario 1 — Agendar una instalación desde la Venta (US1)

1. Entrar al detalle de una venta cuyo cliente **tenga domicilio cargado**.
2. Verificar que existe la sección **Planificaciones**, ubicada junto a Cobranzas y Remitos.
3. Clic en el botón de alta → se abre el modal **sin recargar la página**.
4. **Verificar**: la dirección viene precargada con el domicilio del cliente, y es editable.
5. **Verificar**: el campo fecha muestra `dd/mm/aaaa`, **no** el datepicker nativo del navegador.
   Probar con un día ≤ 12 (ej. 05/08) y confirmar que se guarda esa fecha y no la invertida.
6. Elegir tipo **Instalación** → verificar que el selector de Transportista se deshabilita/oculta y
   el de Técnico queda disponible (FR-008).
7. Guardar → toast de éxito, la tabla se actualiza en el lugar, **sin recarga**.
8. Volver a la ficha del cliente → **verificar que su domicilio NO cambió** (FR-007).

### Escenario 2 — Completar el ciclo (US2)

1. Sobre la planificación creada, marcarla **Realizada**.
2. Verificar que el estado se distingue visualmente en la tabla (FR-016).
3. Volverla a **Pendiente** → debe permitirlo (FR-005, los estados no son de una sola vía).
4. Marcarla **Cancelada** → sigue visible en la lista, no desaparece.

### Escenario 3 — Reparto con varias ventas (US4) ← *el caso que motivó el muchos-a-muchos*

1. Crear una planificación de tipo **Envío** para una fecha, con transportista.
2. Asociarle **tres ventas distintas** con el Select2 múltiple.
3. **Verificar**: la dirección **NO** se precarga (hay más de un cliente) — FR-007.
4. Entrar al detalle de **cada una** de las tres ventas → el mismo evento aparece en las tres.
5. Quitar una venta del evento → **verificar** que el evento sigue existiendo con las otras dos, y
   que la venta quitada ya no lo muestra.
6. Quitar las dos restantes → **verificar** que el evento sigue existiendo como planificación suelta
   (el sistema no lo borra solo).

### Escenario 4 — ABM de Técnicos (US3)

1. Entrar a la pantalla de Técnicos desde el sidebar.
2. Dar de alta un técnico con nombre y teléfono → toast, tabla actualizada sin recarga.
3. Asignarlo a una planificación.
4. Volver a Técnicos y marcarlo **inactivo**.
5. **Verificar**: en una planificación **nueva** ya no aparece en el selector (FR-019).
6. **Verificar**: la planificación que ya lo tenía **lo sigue mostrando** correctamente.
7. Intentar **eliminarlo** → debe impedirlo con un mensaje que explique que tiene planificaciones y
   sugiera desactivarlo (FR-020).

### Escenario 5 — Planificación suelta (US5)

1. Crear una planificación **sin asociar ninguna venta**.
2. **Verificar**: se guarda, se lista, se edita igual que una asociada.
3. **Verificar**: no muestra enlaces a venta ni datos de cliente vacíos que confundan.

### Escenario 6 — Verificación de ausencia de efectos (SC-004) ← *innegociable*

Antes y después de crear/editar/completar/cancelar/eliminar una planificación, comparar:

```sql
SELECT COUNT(*) FROM movimientos_stock;
SELECT COUNT(*) FROM movimientos_tesoreria;
SELECT COUNT(*) FROM comprobantes_fiscales;
```

**Los tres conteos deben ser idénticos.** Cualquier diferencia es un bug que viola FR-011 y el
principio rector del módulo (es aditivo puro).

### Escenario 7 — Planificar al emitir la Venta (US6, ampliación 05/12/2026)

1. Abrir **Nueva Venta**. **Verificar**: lo único nuevo es el botón "Agendar instalación / envío"
   debajo de Métodos de Envío (FR-032). En **Editar Venta** no aparece.
2. Elegir un cliente con domicilio, tocar el botón. **Verificar**: se abre el modal de siempre, sin
   "Ventas asociadas" ni "Estado", con la dirección precargada (FR-033, FR-035).
3. Completar Instalación, fecha con día ≤ 12, hora `930`, técnico; Confirmar. **Verificar**: no hubo
   request a `planificaciones` (pestaña Network) y el botón muestra el resumen con Editar/Quitar.
4. Poner una hora inválida con Editar (`25:99`), Confirmar, **Guardar** la venta. **Verificar**: 422,
   no se creó la venta (contar ventas antes/después) y el modal se reabre con el error en Hora.
5. Corregir y **Cobrar**. **Verificar**: en el detalle de la venta nueva, sección Planificaciones,
   aparece la planificación Pendiente con la fecha correcta (no invertida).
6. Emitir otra venta **sin** tocar el botón. **Verificar**: comportamiento idéntico al anterior, sin
   planificación (FR-037).
7. Con un usuario sin `planificaciones.crear`: el botón no aparece (FR-039).
8. Escenario 6 (conteos de stock/tesorería/fiscal) aplicado a la venta: los únicos movimientos son los
   que ya genera la venta sola (FR-040).

### Escenario 8 — Regresiones de la validación manual (05/12/2026)

1. Técnicos: alta, edición y activar/desactivar desde `/tecnicos` funcionan (antes 422 "Activo debe
   ser verdadero o falso").
2. Desactivar un técnico asignado, abrir la planificación para editar: se ve "Nombre (inactivo)";
   guardar sin tocar lo conserva; en una planificación nueva no se ofrece.
3. Desde el Calendario: elegir una venta ⇒ se precarga su domicilio; sumar otra ⇒ se vacía; quitarla
   ⇒ vuelve; una dirección escrita a mano no se pisa.
4. Calendario con buen contraste (líneas, números, hoy marcado, leyenda de colores).

## Checklist de reglas obligatorias de CLAUDE.md

- [ ] Ninguna operación recargó la página en ningún momento
- [ ] Todas las tablas son DataTables server-side (no `@forelse` estático)
- [ ] Todas las notificaciones son toasts (ningún `alert()` del navegador)
- [ ] Todos los selects de datos dinámicos son Select2, con `dropdownParent` correcto dentro del modal
- [ ] Ningún `<input type="date">` en ninguna vista nueva
- [ ] Una fecha de día ≤ 12 se guarda correctamente (el bug de locale que motivó `AppFecha`)
