# Checklist: Calidad de requisitos — Diseño obligatorio, dominio y relación M:N

**Purpose**: Validar que los requisitos de la spec 107 estén completos, claros y sin contradicciones
antes de implementar — en particular sobre las reglas obligatorias de CLAUDE.md, la ausencia de
efectos sobre stock/tesorería/fiscal, y la relación muchos-a-muchos Planificación↔Venta.
**Created**: 2026-09-19
**Feature**: [spec.md](../spec.md)
**Depth**: Release gate (módulo nuevo completo)
**Audience**: Revisor, antes de `/speckit-implement`

## Especificaciones de diseño obligatorias (CLAUDE.md)

- [ ] CHK001 - ¿Está especificado que **todos** los listados del módulo usan procesamiento
      server-side, sin excepciones tácitas? [Completeness, Spec §FR-024]
- [ ] CHK002 - ¿Está documentado explícitamente que la spec **se aparta** del precedente de la
      sección Remitos (tabla estática Blade), con su justificación? [Consistency, Plan §Cumplimiento,
      Research §Decisión 5]
- [ ] CHK003 - ¿Se especifica el comportamiento de la tabla **después** de cada operación (alta,
      edición, borrado) sin recarga de página? [Clarity, Spec §FR-015, §FR-025]
- [ ] CHK004 - ¿Están definidos los requisitos de notificación para **todos** los desenlaces
      (éxito, error de validación, error de servidor, operación impedida)? [Coverage, Spec §FR-026]
- [ ] CHK005 - ¿Se especifica el `dropdownParent` de cada selector que vive dentro de un modal?
      [Completeness, Spec §FR-027]
- [ ] CHK006 - ¿Está especificado **cuál** selector necesita carga por AJAX por ser catálogo grande,
      y cuál puede cargarse completo? [Clarity, Contract §opciones-ventas]
- [ ] CHK007 - ¿Se prohíbe explícitamente el input de fecha nativo y se nombra el helper obligatorio
      de lectura/escritura/serialización? [Completeness, Spec §FR-028]
- [ ] CHK008 - ¿Está definido el contrato de ida y vuelta de fechas (formato visible vs. formato
      hacia el backend) sin ambigüedad sobre quién convierte? [Clarity, Contract §Invariantes]
- [ ] CHK009 - ¿Se especifica que el campo `hora` **no** está sujeto a la regla de `AppFecha`, con su
      razón? [Ambiguity resuelta, Research §Decisión 4]
- [ ] CHK010 - ¿Está definido el caso de la fecha de día ≤ 12 (el bug de locale que motivó la regla)
      como escenario de validación explícito? [Edge Case, Quickstart §Escenario 1]
- [ ] CHK011 - ¿Se especifica el formato de retorno de los errores de validación para pintarlos en el
      modal? [Completeness, Spec §FR-029]

## Ausencia de efectos sobre stock, tesorería y fiscal

- [ ] CHK012 - ¿Está afirmado el carácter **aditivo puro** del módulo en términos verificables, no
      sólo declarativos? [Measurability, Spec §FR-011, §SC-004]
- [ ] CHK013 - ¿La ausencia de efectos se especifica para **todos** los estados y operaciones (crear,
      editar, completar, cancelar, eliminar), y no sólo para el alta? [Coverage, Spec §FR-011]
- [ ] CHK014 - ¿Está documentado el **deslinde contra Remito** (qué es cada cosa) con criterio
      suficiente para que nadie los vincule por iniciativa propia? [Clarity, Spec §Contexto,
      Research §Decisión 7]
- [ ] CHK015 - ¿Se justifica la **ausencia de soft delete** contra el principio III de la
      constitución, en vez de omitirla en silencio? [Traceability, Plan §Constitution Check,
      Research §Decisión 3]
- [ ] CHK016 - ¿Está especificado que eliminar una planificación **no** afecta las ventas asociadas?
      [Completeness, Data-model §planificacion_venta]
- [ ] CHK017 - ¿Existe un criterio de verificación objetivo de la no-afectación (comparable antes y
      después)? [Measurability, Quickstart §Escenario 6]

## Relación muchos-a-muchos Planificación↔Venta

- [ ] CHK018 - ¿Está especificada la cardinalidad en **ambas direcciones** (un evento con N ventas y
      una venta con N eventos)? [Completeness, Spec §FR-006]
- [ ] CHK019 - ¿Está documentada la **razón de negocio** del M:N (el reparto), y no sólo la decisión
      técnica? [Traceability, Research §Decisión 1, Spec §US4]
- [ ] CHK020 - ¿Se especifica qué pasa con la **precarga de dirección** en cada cardinalidad posible
      (cero, una, varias ventas)? [Coverage, Spec §FR-007]
- [ ] CHK021 - ¿Está definido el comportamiento de un evento que **se queda sin ventas** (¿sobrevive
      o se borra solo?)? [Edge Case, Spec §Edge Cases]
- [ ] CHK022 - ¿Se especifica cómo se **agregan y quitan** ventas de un evento existente sin
      recrearlo? [Completeness, Spec §FR-007a]
- [ ] CHK023 - ¿Está definido que la misma venta no puede asociarse dos veces al mismo evento?
      [Completeness, Data-model §índice único]
- [ ] CHK024 - ¿Se especifica qué ve el usuario en el detalle de una venta cuando el evento agrupa
      **otras** ventas además de la suya? [Clarity, Spec §FR-007a, §US4]
- [ ] CHK025 - ¿Está definido el comportamiento ante una venta eliminada (soft delete) que
      pertenecía a un evento con varias ventas? [Edge Case, Spec §Edge Cases]

## Entidades: Técnico (nuevo) vs Transportista (reutilizado)

- [ ] CHK026 - ¿Está **prohibido explícitamente** crear una entidad nueva de transportistas, en vez
      de sólo sugerir reutilizar la existente? [Clarity, Spec §FR-022]
- [ ] CHK027 - ¿Se especifica que la estructura de la tabla de transportistas **no se modifica**?
      [Completeness, Data-model §transportistas]
- [ ] CHK028 - ¿Está justificada la **asimetría** entre Técnico (ABM propio) y Transportista (alta al
      vuelo) en términos de negocio? [Traceability, Research §Decisión 2]
- [ ] CHK029 - ¿Está definida la regla de coherencia tipo↔asignado (qué se puede asignar a
      Instalación, a Envío y a Otro) sin ambigüedad? [Clarity, Spec §FR-008]
- [ ] CHK030 - ¿Se especifica **dónde** se valida esa coherencia y por qué no en la base de datos?
      [Clarity, Data-model §planificaciones]
- [ ] CHK031 - ¿Está definido el comportamiento completo de la baja lógica de Técnico (qué pasa con
      los nuevos y con los históricos)? [Coverage, Spec §FR-019]
- [ ] CHK032 - ¿El mensaje al impedir eliminar un técnico ofrece la **alternativa correcta** en vez
      de dejar al usuario sin salida? [Clarity, Contract §tecnicos DELETE]

## Ciclo de vida y estados

- [ ] CHK033 - ¿Está especificado que las transiciones de estado son **libres en cualquier
      dirección**, en vez de dejarlo a interpretación? [Clarity, Spec §FR-005]
- [ ] CHK034 - ¿Se define el estado inicial al crear, de forma no ambigua? [Completeness, Spec §FR-004]
- [ ] CHK035 - ¿Está especificado que un evento cancelado **sigue visible** y no se oculta?
      [Coverage, Spec §US2]
- [ ] CHK036 - ¿Se especifica cómo se distingue visualmente cada estado en el listado?
      [Measurability, Spec §FR-016]

## Alcance, supuestos y exclusiones

- [ ] CHK037 - ¿Está la exclusión del Calendario declarada de forma que no quede duda de qué entra en
      esta spec y qué en la 108? [Clarity, Spec §Out of Scope]
- [ ] CHK038 - ¿Está la ausencia de control de solapamiento documentada como **decisión consciente**
      y no como omisión? [Assumption, Spec §Assumptions]
- [ ] CHK039 - ¿Está documentado el supuesto de que la ficha de Cliente tiene un domicilio
      utilizable, y el comportamiento si no lo tiene? [Assumption, Spec §Assumptions, §Edge Cases]
- [ ] CHK040 - ¿Está diferenciado con claridad el **responsable** (quien coordina) del **técnico**
      (quien ejecuta), para que no se implementen como lo mismo? [Ambiguity, Spec §Assumptions]
- [ ] CHK041 - ¿Está justificada la **política de fidelidad** aplicada (funcionalidad propia sin
      relevamiento de Contagram) con referencia al doc de dominio? [Traceability, Spec §Contexto,
      Docs §3.6ter]
- [ ] CHK042 - ¿Se especifican los permisos nuevos y su integración al esquema de roles existente?
      [Completeness, Spec §FR-030, Data-model §Permisos]

## Ampliación US6 — Planificar desde la emisión (2026-12-05)

- [X] CHK043 - ¿Está especificado con precisión **dónde** va el botón y que no se agrega ningún otro
      campo al formulario de venta? [Clarity, Spec §FR-032]
- [X] CHK044 - ¿Queda explícito que el botón **no** está en Editar Venta, y por qué? [Completeness,
      Spec §FR-032, Research Decisión 11]
- [X] CHK045 - ¿Se define qué campos del modal se ocultan en modo borrador y por qué (Ventas, Estado)?
      [Clarity, Spec §FR-033]
- [X] CHK046 - ¿Se especifica que confirmar el modal **no** persiste nada? [Clarity, Spec §FR-034]
- [X] CHK047 - ¿Está definida la atomicidad venta+planificación en ambos sentidos (venta inválida ⇒
      sin planificación; planificación inválida ⇒ sin venta)? [Consistency, Spec §FR-036, Edge Cases]
- [X] CHK048 - ¿Se define cómo se muestran los errores de la planificación cuando el modal ya está
      cerrado al guardar? [Completeness, Spec §FR-036, US6 escenario 5]
- [X] CHK049 - ¿Está cubierta la idempotencia del doble clic para la planificación? [Coverage, Spec
      §FR-038]
- [X] CHK050 - ¿Se especifica el comportamiento sin planificación como **idéntico** al actual (sin
      regresión en el flujo más usado)? [Consistency, Spec §FR-037, SC-008]
- [X] CHK051 - ¿Está definida la fuente del domicilio a precargar (cliente elegido en la venta) y el
      caso sin cliente? [Clarity, Spec §FR-035]
- [X] CHK052 - ¿Se trata el cambio de cliente después de confirmar el modal? [Edge Case, Spec §Edge
      Cases US6]
- [X] CHK053 - ¿Se trata el alta al vuelo de técnico/transportista dentro del borrador si la venta no
      se guarda? [Edge Case, Spec §Edge Cases US6]
- [X] CHK054 - ¿Están los permisos definidos tanto en UI como en backend? [Completeness, Spec §FR-039]
- [X] CHK055 - ¿Se reafirma FR-011 (sin efectos) para el camino nuevo? [Consistency, Spec §FR-040]
- [X] CHK056 - ¿La precisión de FR-007 define qué pasa con una dirección escrita a mano y al abrir una
      planificación existente? [Clarity, Spec §FR-007]
- [X] CHK057 - ¿La precisión de FR-019 cubre el formulario de edición y la no-oferta en altas
      nuevas? [Clarity, Spec §FR-019]
- [X] CHK058 - ¿Está justificado el cambio de la hora a texto frente al comentario original que lo
      descartaba? [Traceability, Research Decisión 12]

## Notas

- Los ítems verifican **la calidad de los requisitos escritos**, no el funcionamiento del código.
- CHK002 y CHK015 son los dos puntos donde la spec se aparta deliberadamente de un precedente o de
  una lectura literal de la constitución: si alguno quedara sin justificación explícita, es una
  regresión de calidad, no un detalle.
- CHK018–CHK025 concentran el riesgo real de esta spec: el M:N es la decisión que más superficie
  toca (modelo, UI del detalle de venta, precarga de dirección, futuro calendario).
