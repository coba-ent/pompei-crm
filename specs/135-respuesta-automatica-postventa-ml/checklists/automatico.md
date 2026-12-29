# Checklist: envío automático de post-venta (calidad de los requisitos)

**Purpose**: que los requisitos de algo que sale a Mercado Libre sin una persona estén completos y sin huecos.
**Created**: 2026-12-29

## Completitud
- [x] CHK001 ¿Está definido qué casos pueden salir solos y cuáles nunca? [Spec §FR-004, FR-009]
- [x] CHK002 ¿Está definido el corte temporal (lo anterior a prender no sale) para el general y para cada caso? [Spec §FR-004]
- [x] CHK003 ¿Están todas las comprobaciones previas al envío, incluida la respuesta dada desde la app de ML? [Spec §FR-005, US3-4]
- [x] CHK004 ¿Está definido qué pasa con la factura aprobada después del pedido? [Spec §Clarifications, US2-3]
- [x] CHK005 ¿Está definido el tope y si se comparte con preguntas? [Spec §FR-008]

## Claridad
- [x] CHK006 ¿Está cuantificada la confianza mínima para salir sola? [Spec §FR-004]
- [x] CHK007 ¿Está claro qué ve el administrador antes de prender (informe por caso, criterio)? [Spec §FR-003]

## Consistencia
- [x] CHK008 ¿Coincide la etiqueta de la bandeja con la de la spec 133? [Spec §FR-010]
- [x] CHK009 ¿Es consistente con la 133 que el interruptor exija el bot encendido? [Spec §US1-5]

## Excepciones y recuperación
- [x] CHK010 ¿Está definido qué pasa si ML no responde la relectura o rechaza el envío (sin reintentos)? [Spec §FR-005, US3-6]
- [x] CHK011 ¿Está cubierta la conversación bloqueada por reclamo o cancelación? [Spec §US3-5]
- [x] CHK012 ¿Está cubierta la carrera de dos trabajos sobre la misma sugerencia? [Spec §Edge Cases, FR-007]
- [x] CHK013 ¿Está definido qué pasa con lo programado al apagar? [Spec §Edge Cases]

## No funcionales
- [x] CHK014 ¿Hay requisito de no loguear textos de compradores? [Spec §FR-012]
- [x] CHK015 ¿Hay requisito de permisos (sólo administradores)? [Spec §FR-001]
- [x] CHK016 ¿Está medido cuánto tarda en salir? [Spec §SC-001]
