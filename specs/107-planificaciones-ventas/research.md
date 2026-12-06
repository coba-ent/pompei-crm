# Research: Planificaciones de Venta (spec 107)

**Fecha**: 2026-09-19

## Decisión 1 — Relación Planificación↔Venta: muchos a muchos

**Decisión**: tabla pivote `planificacion_venta` (`planificacion_id`, `venta_id`, único compuesto).

**Rationale**: el usuario confirmó (19/09/2026) que un reparto entrega varias ventas en la misma
vuelta. Modelarlo con una FK simple `venta_id` en `planificaciones` obligaría a duplicar el evento
una vez por venta: mismo camión, misma fecha, mismo transportista, cinco filas. Eso ensucia el
calendario (cinco eventos donde hay una salida), duplica la edición (cambiar la fecha del reparto
serían cinco ediciones) y hace imposible responder "¿qué sale el jueves?" sin agrupar a mano.

La dirección inversa también se da: una venta puede tener un envío **y** una instalación. Con FK
simple eso ya funcionaba (dos planificaciones apuntando a la misma venta), pero el pivote lo cubre
igual sin costo adicional.

**Alternativas consideradas**:

- **FK simple `venta_id` nullable en `planificaciones`**: más simple de implementar y de mostrar en
  el detalle de venta (un `hasMany` directo). Descartada por lo de arriba: no representa el reparto
  real, que es el caso de uso más frecuente del tipo Envío.
- **FK simple + campo "evento padre"** (agrupar eventos hermanos): resuelve el reparto pero inventa
  una jerarquía artificial y complica más que el pivote estándar de Eloquent.

**Consecuencia para el detalle de Venta**: la sección lee `$venta->planificaciones` (belongsToMany),
no un `hasMany`. Una planificación que agrupa cinco ventas aparece en las cinco secciones.

## Decisión 2 — Técnico con ABM propio vs. alta al vuelo como Transportista

**Decisión**: `tecnicos` es tabla con ABM propio (pantalla, permisos, `activo`), con campos nombre,
teléfono, especialidad. `transportistas` se reutiliza **tal cual** (sólo nombre, alta al vuelo).

**Rationale**: pedido explícito del usuario. La asimetría tiene sentido de negocio: el transportista
es un dato de referencia que se escribe en un remito (basta el nombre), mientras que el técnico es
alguien a quien hay que llamar para coordinar (teléfono) y que tiene incumbencias (especialidad).

**Patrón a seguir para `activo`**: `Vendedor::scopeActivos()` / `Deposito::scopeActivos()` — baja
lógica ya establecida en el proyecto (spec 101). El selector ofrece sólo activos; los registros
históricos que referencian un inactivo lo siguen mostrando porque la FK no se toca.

**Alternativas consideradas**:

- **Reutilizar `vendedores` para técnicos**: descartada, son roles distintos (el vendedor cobra
  comisión sobre la venta, el técnico ejecuta un trabajo físico).
- **Una sola tabla `personal` con un campo tipo**: descartada por mezclar entidades con reglas
  distintas; `transportistas` ya existe aparte y no se va a fusionar.

## Decisión 3 — Sin soft delete

**Decisión**: borrado físico con confirmación en el modal.

**Rationale**: el principio III de la constitución exige soft delete para "documentos fiscales o con
impacto contable". Una planificación no es ninguna de las dos cosas: no tiene importes, no emite
comprobante, no mueve stock ni tesorería. Agregarle soft delete sería ceremonia sin beneficio y
ensuciaría las consultas del calendario con un `whereNull('deleted_at')` permanente.

**Alternativas consideradas**: soft delete "por las dudas" — descartada; si el uso real muestra que
se borran eventos por error, se agrega en una spec posterior con la justificación concreta.

## Decisión 4 — Fecha + hora separadas, hora nullable

**Decisión**: columnas `fecha` (date) y `hora` (time, nullable), no un único `datetime`.

**Rationale**: un evento puede estar agendado "el jueves" sin horario definido, y eso es un dato
distinto de "el jueves a las 00:00". Con `datetime` no se distinguen. El Calendario (spec 108) los
va a mostrar distinto: los que tienen hora van ubicados en la grilla horaria, los que no van como
eventos de día completo — que es exactamente la distinción `allDay` de FullCalendar.

**Consecuencia para el frontend**: `fecha` usa `data-fecha-ar` con `AppFecha` (regla obligatoria
#6 de CLAUDE.md); `hora` es un input de texto común con máscara/validación `HH:MM`, que no está
afectado por el problema de locale que motivó `AppFecha` (la hora no invierte componentes).

## Decisión 5 — DataTables server-side aunque el volumen sea bajo

**Decisión**: la sección de Planificaciones del detalle de Venta y el listado de Técnicos usan
DataTables con `serverSide`, vía endpoints `data()` con Yajra (patrón de
`OrdenCompraController::data()`).

**Rationale**: regla obligatoria #1 de CLAUDE.md, sin excepción documentada. **Se aparta del
precedente inmediato**: la sección de Remitos del detalle
(`resources/views/ventas/detalle.blade.php:265-295`) usa `@forelse` estático. Ese precedente
incumple la regla; no se propaga. Tampoco se arregla Remitos acá (sería alcance ajeno a esta spec).

**Nota de implementación**: para la sección embebida en el detalle de venta, el endpoint filtra por
la venta (`planificaciones/data?venta_id=N`), y el mismo endpoint sin filtro sirve al futuro
Calendario y a un eventual listado general.

## Decisión 6 — Precarga de dirección sólo con una venta

**Decisión**: el formulario precarga `direccion` con el domicilio del cliente **sólo** si la
planificación tiene exactamente una venta asociada. Con cero o varias, queda vacío.

**Rationale**: con varias ventas no existe "el domicilio correcto" — elegir el de la primera sería
arbitrario y potencialmente peligroso (el chofer leyendo una dirección que corresponde a otro
cliente del reparto). Vacío es honesto: el usuario escribe la zona o el recorrido.

**Alternativas consideradas**: concatenar todos los domicilios — descartada, produce un campo
ilegible y no es lo que se quiere imprimir/leer.

## Decisión 7 — Alcance de la asociación con Remito

**Decisión**: ninguna. Una planificación de Envío no genera, no exige ni se vincula a un Remito.

**Rationale**: son documentos de naturaleza distinta y el usuario no lo pidió. Vincularlos
automáticamente forzaría decisiones no relevadas (¿el remito se crea al agendar o al completar? ¿qué
ítems lleva si el evento agrupa cinco ventas?). Se deja como posible spec futura.

## Decisión 8 — US6: el modal no graba, se graba con la venta (2026-12-05)

**Decisión**: el modal en Nueva Venta es un *borrador* en memoria; la planificación se crea en la
misma transacción que la venta.

**Rationale**: la venta todavía no existe cuando se abre el modal, así que no hay a qué asociarla.
Grabarla suelta y asociarla después deja huérfanas si la venta se abandona o falla la validación, y
obliga a una limpieza. Con la transacción única la invariante es simple: o están las dos o ninguna.

**Alternativas descartadas**: (a) grabar al confirmar y asociar al guardar — huérfanas; (b) crear la
planificación en un segundo request tras el `201` de la venta — si el segundo falla, la venta queda
sin la planificación que el usuario creyó cargar, y el redirect al detalle ya ocurrió.

## Decisión 9 — US6: reutilizar el mismo modal en modo borrador, no un modal nuevo

**Decisión**: `planificaciones/_modal.blade.php` + `planificaciones.js` con un modo borrador
(`abrirBorrador`), ocultando Ventas asociadas y Estado.

**Rationale**: mismas reglas (FR-008 tipo↔asignado), mismos catálogos gestionables, mismo aspecto
que ya conocen del detalle y del Calendario. Un segundo formulario duplicaría reglas que ya se
desalinearon una vez (bugs de FR-007/FR-019 de la validación).

## Decisión 10 — US6: payload anidado `planificacion` en `POST ventas` + servicio compartido

**Decisión**: el bloque opcional `planificacion` viaja dentro del alta de venta; las reglas salen de
una única definición con prefijo, y la creación de un servicio `CrearPlanificacion` usado por ambos
controladores.

**Rationale**: atomicidad gratis con la transacción existente, idempotencia gratis con el
`submit_token` existente (FR-038), y una sola implementación de la regla de alta. Los errores llegan
como `planificacion.campo`, fáciles de mapear de vuelta al modal.

## Decisión 11 — US6: ubicación del botón y alcance

**Decisión**: debajo de "Métodos de Envío", sólo en Nueva Venta, sólo con `planificaciones.crear`.

**Rationale**: pedido explícito del usuario — la pantalla está saturada y los usuarios mayores ya la
dominan; un botón en el lugar donde ya se piensa el envío es el cambio mínimo. Editar Venta ya tiene
el detalle con la sección completa (múltiples planificaciones, edición), duplicarlo no aporta.

## Decisión 12 — Hora como texto HH:MM (2026-12-05)

**Decisión**: `<input type="text" inputmode="numeric">` + `normalizarHora()` ("9"→"09:00",
"930"/"9:30"→"09:30"); el backend sigue validando `date_format:H:i`.

**Rationale**: el `type="time"` nativo se dibuja con el locale del navegador (a.m./p.m. en la
validación manual), igual que el `type="date"` que motivó la regla 6. Corrige lo que decía el
comentario original del modal ("la hora no tiene ambigüedad de locale"): no la tiene en el *valor*,
pero sí en cómo se *muestra*, que es lo que confunde a los usuarios.

## Referencias de código consultadas

- `app/Models/Transportista.php` — entidad a reutilizar (spec 064).
- `app/Models/Vendedor.php`, `app/Models/Deposito.php` — patrón `scopeActivos()` para baja lógica.
- `app/Http/Controllers/OrdenCompraController.php` — patrón canónico DataTables server-side + filtros.
- `resources/views/ventas/detalle.blade.php:265-295` — estructura de la sección Remitos (a calcar en
  disposición, no en técnica de render).
- `database/seeders/PermisoSeeder.php` — catálogo de permisos `modulo.accion`.
- `resources/js/fecha-ar.js` — helper `AppFecha` obligatorio para fechas.
