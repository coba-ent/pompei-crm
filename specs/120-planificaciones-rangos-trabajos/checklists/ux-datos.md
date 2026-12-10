# Checklist de calidad de requisitos: UX del formulario/Calendario y datos existentes

**Purpose**: Validar que los requisitos de la spec 120 estén completos, claros y sin contradicciones antes de implementar
**Created**: 2026-12-09
**Audiencia**: revisor, antes de `implement` · **Profundidad**: estándar
**Feature**: [spec.md](../spec.md)

## Requirement Completeness

- [x] CHK001 - ¿Están definidos todos los lugares de la UI donde se cargan o se ven los campos nuevos? [Completeness, Spec §FR-020]
- [x] CHK002 - ¿Se especifica qué pasa con los trabajos al cambiar el tipo a Envío y al volver de Envío? [Completeness, Spec §FR-004, Edge Cases]
- [x] CHK003 - ¿Se especifica cómo se administra la lista (crear, renombrar, eliminar) sin salir del formulario? [Completeness, Spec §FR-001]
- [x] CHK004 - ¿Está definido el valor por defecto de fecha hasta y de "Todo el día" en un alta nueva? [Completeness, Spec §FR-009, research D8]
- [x] CHK005 - ¿Están definidos los mensajes de error de cada validación nueva (rango, hora desde, hora hasta, trabajo en uso)? [Completeness, contracts/planificaciones-api.md, contracts/trabajos-api.md]
- [x] CHK006 - ¿Se define el contenido inicial de la lista de trabajos? [Completeness, Spec §FR-007]

## Requirement Clarity

- [x] CHK007 - ¿Está claro si el horario de un rango de varios días es por jornada o un bloque continuo? [Clarity, Spec §FR-018, US3 escenario 6]
- [x] CHK008 - ¿Está cuantificado el límite del rango de fechas? [Clarity, Spec §FR-010]
- [x] CHK009 - ¿Está definido el formato exacto del rango y del horario en pantalla? [Clarity, Spec §FR-014, §FR-019]
- [x] CHK010 - ¿Está definida la regla de "nombre repetido" (mayúsculas, espacios)? [Clarity, Spec §FR-006]
- [x] CHK011 - ¿Está definido dónde y en qué orden se muestran los trabajos en cada vista? [Clarity, Spec §FR-008]

## Requirement Consistency

- [x] CHK012 - ¿Es coherente "Todo el día" con la regla anterior "sin hora = todo el día" de la spec 107 y con la migración de existentes? [Consistency, Spec §FR-015, §FR-021]
- [x] CHK013 - ¿Es coherente el patrón de "Editar lista" con el de Técnico/Transportista, y está justificada la diferencia? [Consistency, Spec §FR-001, Clarifications]
- [x] CHK014 - ¿Coinciden los filtros por fecha de la tabla y del Calendario en el criterio de solapamiento? [Consistency, Spec §FR-011, §FR-012]
- [x] CHK015 - ¿Son coherentes los permisos de trabajos con los de planificaciones y transportistas? [Consistency, Spec §FR-023]

## Scenario & Edge Case Coverage

- [x] CHK016 - ¿Se cubre el arrastre en el Calendario para los tres casos (todo el día, con horario, varios días) y el fallo del guardado? [Coverage, Spec §FR-013, Edge Cases]
- [x] CHK017 - ¿Se cubre el caso de fecha desde posterior a fecha hasta durante la edición? [Edge Case, Spec Edge Cases]
- [x] CHK018 - ¿Se cubre eliminar un trabajo que está elegido en el formulario abierto? [Edge Case, Spec Edge Cases]
- [x] CHK019 - ¿Se cubre el flujo de error del borrador de Nueva Venta con los campos nuevos? [Coverage, Spec Edge Cases]
- [x] CHK020 - ¿Está explícitamente fuera de alcance estirar eventos en el Calendario, el filtro por trabajo y el solapamiento de horarios? [Coverage, Spec Assumptions]

## Datos existentes y migración

- [x] CHK021 - ¿Está definida la correspondencia campo a campo de las planificaciones existentes? [Completeness, Spec §FR-021, US4]
- [x] CHK022 - ¿Hay un criterio medible para comprobar que no se perdió ningún dato? [Measurability, Spec §SC-003]
- [x] CHK023 - ¿Está definida la reversión de la migración? [Recovery, data-model.md, research Riesgos]
- [x] CHK024 - ¿Se mantiene la garantía "sin efectos colaterales" para las entidades nuevas? [Consistency, Spec §FR-022]

## Acceptance Criteria Quality

- [x] CHK025 - ¿Cada historia tiene una prueba independiente y escenarios verificables? [Measurability, Spec US1–US4]
- [x] CHK026 - ¿Los criterios de éxito son verificables sin conocer la implementación? [Measurability, Spec §SC-001–SC-005]

## Notes

- Ítems resueltos en la misma corrida: CHK011 (orden alfabético, agregado a FR-008), CHK017 y CHK018
  (agregados a Edge Cases).
