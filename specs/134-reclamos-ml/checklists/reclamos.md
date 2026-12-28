# Checklist de calidad de requisitos: Reclamos de Mercado Libre

**Purpose**: validar que la spec 134 esté completa, clara y consistente antes de las tareas (revisor: autor, antes de tasks)
**Created**: 2026-12-28
**Feature**: [spec.md](../spec.md)

## Completitud

- [x] CHK001 ¿Están definidos todos los datos que se guardan de un reclamo, incluido el cierre? [Completeness, Spec §FR-001]
- [x] CHK002 ¿Se define cómo se evita duplicar mensajes del reclamo? [Completeness, Spec §FR-002]
- [x] CHK003 ¿Se define qué se trae en la carga inicial y con qué alcance temporal? [Completeness, Spec §FR-004]
- [x] CHK004 ¿Está definido qué pasa cuando Mercado Libre no responde durante la sincronización? [Exception Flow, Spec §FR-006]
- [x] CHK005 ¿Están definidos los reclamos sin venta y sin conversación? [Edge Case, Spec §Edge Cases]
- [x] CHK006 ¿Se especifica qué ve un usuario sólo con permiso de ver? [Coverage, Spec §US2-8]
- [x] CHK007 ¿Se especifica la auditoría de cada respuesta enviada? [Completeness, Spec §FR-020]
- [x] CHK008 ¿Está definido el comportamiento con el modo sólo lectura activo? [Edge Case, Spec §Edge Cases, §FR-020]

## Claridad

- [x] CHK009 ¿Está definido sin ambigüedad cuándo un reclamo "espera a Pompei"? [Clarity, Spec §FR-009]
- [x] CHK010 ¿Está cuantificado el orden de urgencia del panel? [Clarity, Spec §FR-011]
- [x] CHK011 ¿Está definido qué es una "novedad" y cuándo deja de resaltarse? [Clarity, Spec §FR-010, Clarifications]
- [x] CHK012 ¿Están cuantificados los límites de adjuntos (tipos, tamaño)? [Clarity, Spec §FR-017]
- [x] CHK013 ¿Está cuantificada la frecuencia de sincronización y la vigencia de la relectura? [Clarity, Spec §FR-003, §FR-005]
- [x] CHK014 ¿Está definido a quién se dirige la respuesta en cada etapa? [Clarity, Spec §FR-016]
- [x] CHK015 ¿Se define una cantidad máxima de adjuntos por respuesta? [Gap → resuelto: máx. 5, agregado a FR-017]
- [x] CHK016 ¿Se define un largo máximo del texto de respuesta? [Gap → resuelto: 2000 caracteres, agregado a FR-016]

## Consistencia

- [x] CHK017 ¿El filtro "Me toca" y la barra usan la misma regla? [Consistency, Spec §FR-022, §FR-009]
- [x] CHK018 ¿La regla de cancelaciones (ocultas, nunca alertan) es la misma en barra, pantalla y venta? [Consistency, Spec §FR-009, §FR-022, §FR-023]
- [x] CHK019 ¿Los permisos coinciden con la decisión del usuario (los de mensajería)? [Consistency, Clarifications, Assumptions]
- [x] CHK020 ¿La regla de toasts (sólo acciones propias) es consistente con la alerta? [Consistency, Spec §FR-013]

## Cobertura de escenarios

- [x] CHK021 ¿Se cubre la doble respuesta simultánea? [Edge Case, Spec §FR-019]
- [x] CHK022 ¿Se cubre el cambio de etapa (a mediación) con la ficha abierta? [Edge Case]
- [x] CHK023 ¿Se cubre el reclamo reabierto (recontacto)? [Edge Case]
- [x] CHK024 ¿Se cubre el rechazo de Mercado Libre conservando el texto? [Exception Flow, Spec §FR-019]
- [x] CHK025 ¿Se cubre qué pasa si Mercado Libre responde "sin permiso" al contestar? [Gap → resuelto: agregado a Edge Cases]

## Criterios de aceptación

- [x] CHK026 ¿Los criterios de éxito son medibles sin conocer la implementación? [Measurability, Spec §SC-001..005]
- [x] CHK027 ¿SC-005 tiene un período de observación definido? [Measurability, Spec §SC-005 — primer mes]

## Dependencias y supuestos

- [x] CHK028 ¿Está documentado el supuesto del permiso de escritura y cómo se confirma? [Assumption, Spec §Assumptions]
- [x] CHK029 ¿Está explícito lo que queda fuera (acciones de plata, avisos inmediatos, bot)? [Scope, Spec §FR-024, §FR-025, §Assumptions]

## Notes

- CHK015, CHK016 y CHK025 estaban sin cubrir; se agregaron a la spec en este mismo paso.
