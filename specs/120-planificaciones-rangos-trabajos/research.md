# Research — Spec 120: Planificaciones, trabajos a realizar y rangos de fecha/hora

## Decisión 1 — Columnas: se conservan `fecha` y `hora` como "desde", se agregan `fecha_hasta` y `hora_hasta`

- **Decision**: `planificaciones.fecha` pasa a significar *fecha desde* y `planificaciones.hora`
  *hora desde*, sin renombrarlas. Se agregan `fecha_hasta` (DATE, NOT NULL tras el backfill
  `fecha_hasta = fecha`) y `hora_hasta` (TIME, nullable). El contrato HTTP mantiene `fecha`/`hora` y
  suma `fecha_hasta`, `hora_hasta`, `todo_el_dia` y `trabajo_ids`.
- **Rationale**: el módulo está en producción con datos reales; renombrar columnas toca migración,
  modelo, 3 controladores, 2 JS, el bloque `planificacion[...]` de `POST ventas` y 7 archivos de tests
  sin ningún beneficio funcional. Mantener los nombres deja el contrato existente intacto (los
  clientes que no envían los campos nuevos siguen funcionando: una planificación de un día) y reduce
  el riesgo del deploy. La ambigüedad de nombre se documenta en `modelo_datos.md` y en el modelo.
- **Alternatives considered**: renombrar a `fecha_desde`/`hora_desde` (más claro, mucho más
  superficie de cambio y una migración con `renameColumn` sobre datos productivos).

## Decisión 2 — "Todo el día" no es columna: es `hora IS NULL`

- **Decision**: no se agrega columna `todo_el_dia`. Una planificación es "todo el día" cuando no
  tiene hora desde (exactamente como hoy). El request acepta `todo_el_dia` (boolean, opcional):
  - `todo_el_dia = 1` ⇒ se descartan `hora` y `hora_hasta` (`exclude_if`).
  - `todo_el_dia = 0` ⇒ `hora` obligatoria (`required_if_declined`).
  - ausente ⇒ regla anterior: `hora` opcional (compatibilidad con el contrato de la spec 107).
  Las respuestas (`show`, `detalle`, `data`, eventos) devuelven `todo_el_dia` calculado.
- **Rationale**: una columna redundante permitiría estados contradictorios (todo_el_dia = 1 con
  hora cargada). La migración de existentes (FR-021: sin hora ⇒ todo el día) sale gratis.
- **Alternatives considered**: columna booleana explícita (más fácil de filtrar, pero nadie filtra
  por esto — spec, Assumptions).

## Decisión 3 — Trabajos: catálogo propio + pivote, sin `activo`

- **Decision**: tabla `trabajos` (id, nombre único, timestamps) y pivote
  `planificacion_trabajo` (planificacion_id cascade, trabajo_id **restrict**, único compuesto). Sin
  baja lógica: se borra si no está en uso; si está en uso, 409 (mismo criterio que Transportista).
  `TrabajoController` con `opciones`/`store`/`update`/`destroy`, calco de `TransportistaController`.
  La migración inserta "Colocación de vanitory" y "Cambio de filtro" (FR-007).
- **Rationale**: es un catálogo de nombres, como Transportista; Técnico tiene baja lógica porque
  tiene datos propios (teléfono, especialidad) y aparece en históricos con su ficha. Acá renombrar
  alcanza para corregir, y el FK restrict garantiza FR-005 aun ante un bug de la UI.
- **Unicidad sin distinguir mayúsculas** (FR-006): el `store` busca con
  `whereRaw('LOWER(nombre) = ?', [mb_strtolower(trim($nombre))])` antes de crear — portable entre
  MySQL (collation ya *ci*) y SQLite de los tests (case-sensitive). El `update` aplica la misma
  comparación excluyendo el propio id. Índice `unique('nombre')` en base como red.
- **Permisos** (FR-023): `opciones` bajo `planificaciones.ver`; `store`/`update`/`destroy` bajo
  `planificaciones.crear` (Transportista no tiene permiso propio y cuelga sólo de `auth`; acá se
  ata al módulo porque las rutas viven en su grupo).

## Decisión 4 — Envío sin trabajos: se limpian, no se rechazan

- **Decision**: si `tipo = envio`, el servicio/controlador hace `trabajos()->sync([])` e ignora
  `trabajo_ids`. No es un `prohibited_if`.
- **Rationale**: FR-004 pide que *al guardar* un envío quede sin trabajos. Rechazar obligaría a la UI
  a limpiar el select antes de mandar, y un PUT del arrastre del Calendario (que reenvía lo que
  devolvió `show`) nunca debería fallar por esto.

## Decisión 5 — Rango: validación y consulta por solapamiento

- **Decision**:
  - Regla: `fecha_hasta` → `nullable|date|after_or_equal:{prefijo}fecha` + closure "no más de 31 días
    después de `fecha`" (`ReglasPlanificacion::alta`, compartida con `POST ventas`). El servicio guarda
    `fecha_hasta ?? fecha`.
  - Filtros (`PlanificacionController::data`, `CalendarioController::eventos`): solapamiento —
    `fecha <= :hasta AND fecha_hasta >= :desde` (en eventos, `end` es exclusivo: `fecha < :end AND
    fecha_hasta >= :start`). Índice compuesto `(fecha, fecha_hasta)`.
- **Rationale**: FR-011/FR-012/SC-005 — una planificación del 14 al 15 tiene que aparecer al mirar
  sólo el 15. El filtro actual por `fecha` la perdería.
- **Hora hasta**: `nullable|date_format:H:i|after:{prefijo}hora`. `after` de Laravel compara con
  `strtotime`, válido para "HH:MM" del mismo día; como el horario es jornada diaria (FR-018), no hay
  cruce de medianoche.

## Decisión 6 — Calendario: eventos de varios días y arrastre

- **Decision** (`CalendarioController::aEvento` + `calendario.js`):
  - Un día, con hora: `start = fecha T hora`, `end = fecha T hora_hasta` (si hay), `allDay = false`.
  - Un día, todo el día: `start = fecha`, `allDay = true` (como hoy).
  - Varios días: `allDay = true`, `start = fecha`, `end = fecha_hasta + 1 día` (FullCalendar usa
    `end` exclusivo en eventos de día completo); si tiene horario, el título arranca con
    "09:00–17:00 ·" (FR-018: jornada diaria, no bloque continuo).
  - Título: `Tipo — Técnico · Trabajo1, Trabajo2` (+ "(N ventas)" como hoy).
  - `eventDurationEditable: false`: no se estira el evento (fuera de alcance; evita que un resize
    mande datos que el PUT no espera).
  - `eventDrop`: se calcula el corrimiento en días con `info.delta.days` (más `info.delta.milliseconds`
    para las horas) y se aplica a `fecha` y `fecha_hasta` del dato original traído por `show()`, así la
    duración en días se conserva aunque el evento se muestre como barra. Si se soltó en una franja
    horaria (`!info.event.allDay`), `hora` = hora de la franja y `hora_hasta` se corre lo mismo que la
    hora desde (vacía si pasaría de 23:59). Si se soltó en la franja de día completo, `todo_el_dia = 1`.
    El PUT reenvía `trabajo_ids` y el resto del dato completo (el PUT exige el objeto entero, research
    de la spec 108).
- **Rationale**: FR-013 y Edge Cases. `info.delta` es la fuente confiable del corrimiento; recalcular
  desde `event.start/end` falla cuando FullCalendar cambia de allDay a timed (le asigna duración por
  defecto).

## Decisión 7 — Editar lista de trabajos con selección múltiple

- **Decision**: Select2 `multiple` con opción "＋ Crear…" (reutiliza el modal genérico
  `#modal-nuevo-catalogo-planificacion` con `data-catalogo="trabajo"`) y un link "Editar lista" junto a
  la etiqueta que abre un modal apilado `#modal-trabajos-lista` con una fila por trabajo (renombrar
  inline / eliminar con confirmación). Al volver, se refrescan las opciones y los seleccionados
  conservan su selección (o desaparecen si se eliminaron).
- **Rationale**: con varios elegidos, lápiz/tacho junto a la etiqueta no sabe sobre cuál actuar (spec
  FR-001). Modal apilado: aplicar el gotcha conocido (re-agregar `modal-open` al cerrar el modal de
  arriba, memoria "Gotchas de modales/forms Bootstrap").
- **Carga en lote** (CLAUDE.md regla 5): tras elegir un trabajo se reabre el desplegable con
  `setTimeout(() => $el.select2('open'), 0)` para cargar el siguiente sin volver a hacer clic.

## Decisión 8 — Formulario: "Todo el día" y defaults

- **Decision**: orden de campos en la primera fila: Tipo · Fecha desde · Fecha hasta; segunda fila:
  casilla "Todo el día" · Hora desde · Hora hasta (ocultas con la casilla marcada); los trabajos van
  debajo, sólo para Instalación/Otro (`#pl-trabajos-wrap`, mismo mecanismo que muestra/oculta
  Técnico/Transportista según el tipo). Alta nueva: "Todo el día" marcado por defecto (equivale al
  comportamiento actual de hora vacía). Al editar: marcado si `hora` es null. Fecha hasta se
  autocompleta con la fecha desde al cambiar ésta si estaba vacía o era anterior.
- **Rationale**: la casilla marcada por defecto mantiene el alta rápida de hoy (fecha y listo); la
  hora obligatoria sólo aparece cuando el usuario decide dar horario.

## Decisión 9 — Presentación de rango y horario (una sola función)

- **Decision**: `Planificacion::textoFecha()` y `Planificacion::textoHorario()` en el modelo
  devuelven "14/12/2026" o "14/12/2026 al 15/12/2026", y "09:00 a 13:00" / "desde las 09:00" /
  "Todo el día". `data` y `detalle` los exponen (`fecha_ar`, `horario_ar`); el JS de tabla, Ver y
  resumen del borrador sólo los pinta (el borrador, que no pasa por el backend, replica el formato en
  una función JS `textoRango()` — único lugar duplicado, cubierto por quickstart).
- **Rationale**: FR-014/FR-019 en un solo lugar, mismo criterio que `etiquetaEstado()`.

## Riesgos

- **MySQL vs SQLite** (memoria del proyecto): el filtro por solapamiento usa comparaciones simples de
  fecha, sin funciones específicas; la closure de 31 días usa Carbon, no SQL. La migración de backfill
  usa `UPDATE planificaciones SET fecha_hasta = fecha` (portable). Validar igual en navegador contra
  MySQL local.
- **Datos productivos**: la migración es aditiva (agrega columnas, backfill, crea tablas); `down()`
  las quita. No toca `fecha` ni `hora`.
