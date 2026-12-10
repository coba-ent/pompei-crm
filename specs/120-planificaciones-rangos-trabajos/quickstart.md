# Quickstart — Validación de la spec 120

## 1. Preparación (local, MySQL de XAMPP)

```bash
php artisan migrate            # agrega fecha_hasta/hora_hasta, crea trabajos + pivote, backfill
npm run build
```

Antes de migrar, anotar 3 planificaciones existentes (una con hora, una sin hora, una con varias
ventas): `select id, fecha, hora from planificaciones order by id desc limit 3`.

## 2. Tests

```bash
php artisan test tests/Feature/Planificaciones tests/Feature/Calendario tests/Feature/TransportistaAbmTest.php
```

Todos verdes, incluidos los nuevos (`TrabajoAbmTest`, `PlanificacionRangoHorarioTest`,
`PlanificacionTrabajosTest`, `CalendarioRangoTest`, `MigracionRangoPlanificacionesTest`).

## 3. Datos existentes (US4, SC-003)

Las 3 planificaciones anotadas: `fecha` igual que antes, `fecha_hasta = fecha`, `hora` igual,
`hora_hasta` NULL, sin trabajos. En el Calendario se ven en el mismo día y hora que antes; la que no
tenía hora abre en Editar con "Todo el día" marcado.

## 4. Recorrido en el navegador (Chrome DevTools)

1. **Detalle de una Venta → Nueva Planificación**, tipo Instalación:
   - "Todo el día" viene marcado y las horas ocultas.
   - En Trabajos: elegir "Colocación de vanitory"; el desplegable se reabre solo; elegir "Cambio de
     filtro". "＋ Crear…" → "Instalación de termotanque" → queda elegido y el resto del formulario
     intacto.
   - Fecha desde 14/12/2026, Fecha hasta 15/12/2026. Guardar.
   - La tabla muestra "14/12/2026 al 15/12/2026 · Todo el día" y debajo del tipo los tres trabajos.
2. **Ver**: rango, "Todo el día" y la lista de trabajos.
3. **Editar**: desmarcar "Todo el día", guardar sin hora → error "Ingresá la hora desde…". Hora desde
   "9", hora hasta "8" → error en hora hasta. Hora hasta "17" → guarda; tabla y Ver dicen
   "09:00 a 17:00".
4. **Cambiar tipo a Envío** → desaparece Trabajos; guardar → Ver no muestra trabajos.
5. **Editar lista**: renombrar "Cambio de filtro" a "Cambio de filtro de agua" → las planificaciones
   que lo usan muestran el nombre nuevo. Eliminar un trabajo en uso → toast de error (409). Eliminar
   uno sin uso → desaparece. Cerrar el modal de la lista → el modal de planificación sigue
   scrolleable (gotcha de modales apilados).
6. **Crear un trabajo "colocación DE vanitory"** → no duplica, elige el existente.
7. **Fecha hasta anterior a desde** → error. **Rango de 40 días** → error de 31 días.
8. **Calendario**:
   - La de 14–15/12 es una barra que cubre los dos días; vista Día del 15 → aparece (SC-005).
   - Texto: "09:00–17:00 · Instalación — Técnico · Colocación de vanitory, …".
   - Una de un día con 09:00 a 13:00 → en vista Semana ocupa de 9 a 13.
   - Arrastrar la de 14–15 al 21 → queda 21–22 (Ver lo confirma). Arrastrar una de un día con horario
     a otra franja → corre desde y hasta. Soltarla en la franja de día completo → queda "Todo el día".
   - Intentar estirar un evento desde el borde → no se puede.
9. **Nueva Venta → Agendar instalación / envío**: cargar rango, horario y trabajos → el resumen del
   botón muestra rango, horario y trabajos; guardar la venta → la planificación queda con todo.
   Poner fecha hasta anterior → la venta no se guarda y el modal se reabre con el error.
10. Consola del navegador sin errores en todo el recorrido.

## 5. Garantía del módulo

`PlanificacionSinEfectosTest` sigue verde y cubre crear/editar/borrar trabajos: cero movimientos de
stock, tesorería o comprobantes (FR-022).

## 6. Producción (cuando el usuario pida deployar)

Backup → `git pull` → `migrate --force` → `npm run build` → caches. Validación **sólo lectura**:
contar planificaciones con `fecha_hasta <> fecha` (debe ser 0 recién migrado), ver que existan los
2 trabajos de ejemplo, abrir el Calendario y el detalle de una venta con planificación como Admin
(GET). No crear planificaciones de prueba en producción.
