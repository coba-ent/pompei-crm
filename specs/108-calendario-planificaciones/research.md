# Research: Calendario de Planificaciones (spec 108)

**Fecha**: 2026-09-19

## Decisión 1 — FullCalendar del template, versión 5.5.1

**Decisión**: usar `public/vendor/fullcalendar` (FullCalendar **v5.5.1**), ya presente en el
proyecto y **ya registrado** en `config/dz.php` bajo el pagelevel `app-calender` (la página de
ejemplo del template NexaDash).

**Verificado en el repo**:

- `public/vendor/fullcalendar/js/main.min.js` → `FullCalendar v5.5.1`
- `public/vendor/fullcalendar/css/main.min.css`
- `public/vendor/fullcalendar/lib/locales/es.js` → **locale español disponible** (FR-003)
- `config/dz.php:885-896` → pagelevel `app-calender` con css + js ya declarados

**Rationale**: pedido explícito del usuario ("si quieres, puedes utilizar la del template"). Evita
sumar una dependencia nueva (FR-025) y mantiene coherencia visual con el resto del CRM.

**Ojo — hay cuatro carpetas de FullCalendar en el repo**: `fullcalendar` (5.5.1, la registrada),
`fullcalendar-5.11.0`, `fullcalendar_old` y `day-fullcalendar`. **Se usa la registrada en
`config/dz.php`** (`vendor/fullcalendar`); las otras son residuo del template y no se tocan. Si en
la implementación se quisiera subir a 5.11.0, es un cambio de `config/dz.php` aparte, con su
justificación — no se hace de paso.

**Alternativas consideradas**:

- **FullCalendar 5.11.0** (también presente): descartada por no estar registrada en `config/dz.php`;
  cambiarla es alcance extra sin beneficio demostrado para este caso.
- **Traer FullCalendar 6.x por npm**: descartada, viola FR-025 y agrega peso de build sin necesidad.

## Decisión 2 — Reutilizar el modal de la spec 107, no duplicarlo

**Decisión**: el calendario **incluye** el partial del modal de la spec 107
(`resources/views/planificaciones/_modal.blade.php`) y reutiliza su JS, en lugar de tener su propio
formulario.

**Rationale**: las reglas del evento (precarga condicional de dirección, coherencia tipo↔asignado,
validaciones, `AppFecha`) son no triviales. Duplicar el formulario garantiza que en algún momento
las dos copias diverjan y una quede con una regla vieja. Es el mismo criterio con el que el proyecto
comparte `modal-pdf.blade.php` globalmente.

**Consecuencia**: `resources/js/planificaciones.js` debe exponer su lógica de modal de forma
reutilizable (ej. `window.AppPlanificaciones.abrirModal(id | {fecha})`), en vez de acoplarse al DOM
del detalle de Venta. **Esto hay que tenerlo en cuenta al implementar la spec 107** — si la 107 se
implementa con el modal acoplado a la vista de venta, esta spec obliga a refactorizarlo.

**Alternativas consideradas**: modal propio del calendario — descartada por lo de arriba (FR-026 lo
prohíbe explícitamente).

## Decisión 3 — Carga por rango visible, con descarte de respuestas tardías

**Decisión**: el calendario pide al backend sólo los eventos del rango visible (el `start`/`end` que
FullCalendar entrega), y descarta las respuestas que llegan fuera de orden.

**Rationale**: FR-007 y FR-008. El caso concreto: el usuario aprieta "mes siguiente" tres veces
rápido; si la respuesta del primer pedido llega después de la del tercero, la grilla termina
mostrando eventos de un mes que no es el visible. Es un bug clásico de carreras que se previene
descartando toda respuesta cuyo rango no coincida con el rango actualmente visible.

**Alternativas consideradas**:

- **Cargar todos los eventos de una** y filtrar en el cliente: más simple y con el volumen esperado
  funcionaría, pero degrada sin techo a medida que se acumulan años de historial.
- **Ignorar el problema de carrera**: descartado, produce un síntoma confuso y difícil de reportar
  ("a veces muestra cosas de otro mes").

## Decisión 4 — Un evento agrupador aparece una sola vez

**Decisión**: el endpoint devuelve **una entrada por planificación**, no una por par
(planificación, venta).

**Rationale**: FR-006 y SC-005. Es la consecuencia directa del M:N decidido en la spec 107: un
reparto que entrega cinco ventas es **una** salida del camión, y verlo cinco veces en el jueves
sería exactamente el ruido que el M:N vino a evitar. El evento muestra cuántas ventas agrupa.

## Decisión 5 — Arrastrar cambia la fecha, con reversión ante error

**Decisión**: el arrastre dispara el endpoint de cambio de fecha ya existente; si falla, se revierte
la posición visual del evento.

**Rationale**: FR-014 y FR-015. FullCalendar entrega un callback de reversión (`info.revert()`) para
exactamente este caso. Sin usarlo, un fallo de red deja el evento pintado en una fecha que no se
guardó — el usuario cree que reprogramó y no lo hizo. Es el peor error posible en una agenda.

**Nota de alcance**: el arrastre cambia **fecha** (y hora si se suelta en una franja horaria). No
cambia tipo, técnico ni ningún otro campo.

## Decisión 6 — Colores por tipo, apariencia por estado

**Decisión**: el **tipo** determina el color del evento; el **estado** modifica su apariencia
(los cancelados atenuados/tachados, los realizados distinguibles de los pendientes).

**Rationale**: FR-004 pide distinguir ambas dimensiones. Usar color para las dos sería ilegible (9
combinaciones de color). Tipo es la categoría primaria (qué trabajo es) y estado es el modificador
(en qué situación está), que se lee bien como variación de intensidad.

**Accesibilidad**: el color no puede ser el **único** portador de la información — el evento muestra
también su tipo en el texto, para no depender de distinguir colores.

**Ajuste de contraste (05/12/2026, pedido de la clienta)**: los usuarios son personas mayores y los
grises del template (bordes `#ebedf3`, encabezados y botones `#b5b5c3`) los confundían. Se oscurecen
grilla, encabezados, números de día y botones, se marca fuerte el día de hoy, se apagan los días de
otro mes, y los colores de tipo pasan a tonos con texto blanco legible: Instalación `#1d4ed8`, Envío
`#c2410c`, Otro **violeta** `#6d28d9` (antes gris, que se confundía con "deshabilitado"). Se agrega
una leyenda de colores arriba de la grilla. Detalle en `docs/documentacion_principal_crm.md §3.6ter`.

## Referencias verificadas en el repo

- `public/vendor/fullcalendar/js/main.min.js` — FullCalendar v5.5.1.
- `public/vendor/fullcalendar/lib/locales/es.js` — locale español.
- `config/dz.php:885-896` — pagelevel `app-calender` ya declarado.
- `public/js/plugins-init/fullcalendar-init.js` — init de ejemplo del template (referencia, **no** se
  reutiliza tal cual: trae datos de demo hardcodeados).
- `specs/107-planificaciones-ventas/contracts/planificaciones-api.md` — contrato que esta vista consume.
