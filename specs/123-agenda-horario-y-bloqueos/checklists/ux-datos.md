# Checklist de calidad de requisitos: horario de trabajo y bloqueos

**Created**: 2026-12-10 · **Audiencia**: revisor antes de implementar · **Profundidad**: estándar
**Feature**: [spec.md](../spec.md)

## Completeness
- [x] CHK001 - ¿Están cubiertos todos los puntos de alta/edición donde aplica la regla (formulario, arrastre, Nueva Venta)? [Spec §FR-011]
- [x] CHK002 - ¿Está definido el horario por defecto y cómo se cambia? [Spec §FR-002, §FR-003]
- [x] CHK003 - ¿Está definido qué pasa con planificaciones existentes al bloquear o cambiar el horario? [Spec §FR-004, §FR-009, §FR-013]
- [x] CHK004 - ¿Está definido cómo se abre/edita/borra un bloqueo? [Spec §FR-008, research D4]

## Clarity
- [x] CHK005 - ¿Está claro cuándo un horario "entra" en una franja (entero, punto sin hora hasta)? [Spec §FR-011, Edge Cases]
- [x] CHK006 - ¿Están definidos los textos de los rechazos? [Spec §FR-012, contracts]
- [x] CHK007 - ¿Está claro qué significa "Todo el día" frente a bloqueos parciales? [Clarifications]

## Consistency
- [x] CHK008 - ¿Es consistente la regla con el rango de varios días de la spec 120 (jornada diaria)? [Edge Cases]
- [x] CHK009 - ¿Son consistentes los permisos con los del resto de la agenda? [Clarifications]
- [x] CHK010 - ¿Es consistente "no revalidar si no se movió" con el arrastre (que sí mueve)? [Spec §FR-011, §FR-013]

## Coverage / Edge cases
- [x] CHK011 - ¿Se cubre la falla de la fuente de feriados? [Spec §FR-010]
- [x] CHK012 - ¿Se cubren duplicados al cargar feriados? [Spec US3]
- [x] CHK013 - ¿Se cubre el horario vacío? [Spec §FR-014]
- [x] CHK014 - ¿Se cubren franjas que se pisan o invertidas? [Spec US4]

## Datos
- [x] CHK015 - ¿La migración es aditiva y no toca planificaciones? [research Riesgos]
- [x] CHK016 - ¿Se mantiene la garantía sin efectos? [Spec §FR-016]
