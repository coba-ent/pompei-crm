# Research — Spec 122: Trabajos y técnico sugeridos desde la venta

## D1 — Vínculo en la tabla `trabajos`
- **Decision**: columnas `trabajos.producto_id` (FK `productos`, nullable, **unique**, `nullOnDelete`) y
  `trabajos.tecnico_id` (FK `tecnicos`, nullable, `nullOnDelete`).
- **Rationale**: FR-001 (un producto ↔ un trabajo) lo garantiza el índice único; consultar sugerencias
  es un `whereIn('producto_id', …)` directo. Una pivote producto↔trabajo sería más flexible pero el
  negocio no lo necesita (cada trabajo es un producto de servicio).
- **Alternatives**: matchear por texto de la descripción del renglón (frágil: la descripción se edita en
  la venta); pivote muchos-a-muchos (innecesaria).

## D2 — Vinculación automática de los 44 (FR-002)
- **Decision**: en la misma migración, para cada producto activo con "Mauricio" en el nombre se calcula
  el nombre limpio con **la misma regla** que se usó para cargarlos el 10/12/2026 (quitar códigos
  finales, quitar "Mauricio", "p/presupuesto" → "para presupuesto", "Colocacion" → "Colocación",
  espacios dobles, primera letra mayúscula) y se busca el trabajo con ese nombre (sin distinguir
  mayúsculas). Si existe y no tiene producto, se vincula; técnico = el técnico activo llamado
  "Mauricio" si hay exactamente uno. La regla vive en un método estático
  `Trabajo::nombreDesdeProducto()` para testearla (no en la migración suelta).
- **Rationale**: los 44 se crearon desde esos productos; la regla es determinística. En local/tests sin
  esos productos la migración no hace nada.
- **Riesgo**: si alguien renombró un trabajo antes del deploy, queda sin vincular → se vincula a mano
  en "Editar lista" (FR-003). El quickstart cuenta cuántos quedaron vinculados (SC-002).

## D3 — Endpoint de sugerencias
- **Decision**: `GET planificaciones/trabajos/sugeridos` con `venta_ids[]` y/o `producto_ids[]`
  (Nueva Venta todavía no tiene venta guardada → manda los productos del detalle). Devuelve
  `{ trabajos: [{id, nombre}], tecnico: {id, nombre} | null }`. Técnico sólo si todos los trabajos
  sugeridos con técnico coinciden en uno **activo** (FR-006).
- **Rationale**: la lógica queda en el backend (testeable); el front sólo une la selección.

## D4 — Cuándo se aplica en el front (FR-004, FR-005, FR-007)
- Alta desde el detalle de la venta: tras `precargarVentaActual()` se piden sugerencias de esa venta.
- Cambio de "Ventas asociadas" en **alta** (sin `#pl-id`): se piden sugerencias de las ventas
  **agregadas** (no se recalcula todo: los trabajos que el usuario quitó no vuelven salvo que la venta
  nueva los traiga).
- Nueva Venta: `abrirBorrador` recibe `productoIds` desde ventas.js; sólo se sugiere si no hay
  borrador confirmado (`opciones.datos` vacío).
- Edición (`#pl-id` con valor): nunca.
- Tipo Envío: nunca; si el usuario cambia de Envío a Instalación después, no se re-sugiere (simple y
  previsible).
- Unión: `selección = selección ∪ sugeridos`. Si un sugerido no está en el catálogo en memoria, se
  agrega (el endpoint devuelve nombre).
- Aviso: `<div class="form-text" id="pl-trabajos-sugeridos">Tildados según la venta</div>` visible sólo
  si se agregó al menos uno; se oculta al limpiar el formulario.
- Falla del endpoint: se ignora en silencio (FR-009), sin toast.

## D5 — "Editar lista" con producto y técnico
- **Decision**: cada fila del modal `#modal-trabajos-lista` suma dos selects Select2 (`dropdownParent`
  = ese modal): producto con `ajax` a `productos.opciones` (`incluir_servicios=1`), técnico con el
  catálogo de técnicos activos ya cargado; cambiar uno guarda al instante con
  `PATCH trabajos/{id}` (`producto_id`, `tecnico_id`), toast de éxito/error; 422 si el producto ya está
  en otro trabajo, con el nombre de ese trabajo.
- **Rationale**: sin botón "Guardar" extra; mismo patrón de guardado inmediato que el bot de ML.
- El ancho del modal pasa a `modal-lg` para que entren nombre + dos buscadores.
- `opciones` de trabajos devuelve también `producto` ({id,nombre}) y `tecnico` ({id,nombre}).
