# Checklist: requisitos del envío automático

**Purpose**: Comprobar que los requisitos del primer envío del bot sin intervención humana estén completos, claros y
sin contradicciones (prueba de la redacción, no de la implementación).
**Created**: 2026-12-18
**Feature**: [spec.md](../spec.md)
**Audiencia**: revisión de la spec antes de implementar.

## Completitud

- [x] CHK001 ¿Están enumeradas todas las condiciones que deben cumplirse a la vez para enviar? [Completeness, Spec §FR-001]
- [x] CHK002 ¿Está definido qué pasa con cada condición que falla (qué se anota)? [Completeness, Spec §FR-007]
- [x] CHK003 ¿Está definido qué pasa si Mercado Libre no responde al consultar la pregunta? [Exception Flow, Spec §FR-003]
- [x] CHK004 ¿Está definido qué pasa si Mercado Libre rechaza el envío, y que no se reintenta? [Exception Flow, Spec §FR-008, Edge Cases]
- [x] CHK005 ¿Está definido quién figura como autor de la respuesta y cómo se ve en la bandeja? [Completeness, Spec §FR-005]
- [x] CHK006 ¿Están definidos los valores por defecto (horario, texto, espera, tope) y que llega apagada? [Completeness, Clarifications]
- [x] CHK007 ¿Está definido el comportamiento con el bot general apagado, distinto del de la función apagada? [Consistency, Spec §US2-4, §US2-5]

## Claridad

- [x] CHK008 ¿"Fuera de horario" está definido sin ambigüedad, con zona horaria y feriados? [Clarity, Spec §FR-002]
- [x] CHK009 ¿Está claro qué tipos de feriado cuentan y cuáles no? [Clarity, Clarifications]
- [x] CHK010 ¿Está claro qué momento se evalúa (entrada de la pregunta y envío)? [Clarity, Edge Cases]
- [x] CHK011 ¿"Sin respuesta encontrada" remite a resultados ya definidos por la spec 128 (dato útil o sin respuesta)? [Clarity, Spec §FR-001]
- [x] CHK012 ¿El placeholder `{horario}` tiene definida su forma en palabras? [Clarity, Clarifications]

## Consistencia

- [x] CHK013 ¿El cambio respecto de la spec 128 ("nunca un acuse") está declarado y acotado? [Consistency, Dependencies]
- [x] CHK014 ¿La exclusión de post-venta y compras es coherente entre historias, requisitos y criterios? [Consistency, Spec §US2-3, §FR-015, §SC-001]
- [x] CHK015 ¿Las respuestas automáticas quedan fuera del criterio de "listo para automático" en el informe? [Consistency, Spec §FR-012]
- [x] CHK016 ¿El modo prueba aplica las mismas reglas que el envío real (tope, 12 h)? [Consistency, Spec §FR-006]

## Medición y criterios

- [x] CHK017 ¿Los criterios de éxito se pueden verificar con datos del informe o de tests? [Measurability, Spec §SC-001–SC-005]
- [x] CHK018 ¿Está definido cómo saber si los compradores vuelven a preguntar? [Measurability, Spec §FR-012]

## Riesgos y supuestos

- [x] CHK019 ¿Está documentado el costo de gastar la única respuesta y que el usuario lo aceptó? [Assumption, Contexto]
- [x] CHK020 ¿Está acotado el riesgo de muchos envíos (tope diario, una por comprador y publicación cada 12 h)? [Coverage, Spec §FR-001, §FR-010]
- [x] CHK021 ¿Está definido que no hay costo de IA nuevo? [Non-Functional, Spec §SC-005]
- [x] CHK022 ¿Está definido que no hay toasts ni campanita por lo que el bot manda solo? [Consistency con CLAUDE.md, Spec §FR-011]
