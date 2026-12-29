# Checklist de requisitos: automatización de reclamos y bandeja

**Purpose**: calidad de los requisitos donde hay riesgo (mensajes irreversibles, plata, reputación) y de la bandeja nueva
**Created**: 2026-12-29
**Feature**: [spec.md](../spec.md)

## Seguridad de lo automático

- [x] CHK001 ¿Están todas las condiciones para que salga el primer contacto enumeradas y en orden? [Completeness, Spec §FR-022, contracts/primer-contacto.md]
- [x] CHK002 ¿Está definido qué pasa si Mercado Libre rechaza el mensaje (sin reintento, para responder)? [Exception Flow, Spec §US4-6]
- [x] CHK003 ¿Está definido que lo anterior a prender el interruptor nunca sale? [Clarity, Spec §FR-022]
- [x] CHK004 ¿Está acotado el tope diario y qué pasa al alcanzarlo? [Edge Case, Spec §US4-5]
- [x] CHK005 ¿Se exige relectura en ML antes de enviar y de ejecutar acciones? [Consistency, Spec §FR-023, §FR-032]
- [x] CHK006 ¿Queda explícito que el bot nunca ejecuta acciones de plata? [Clarity, Spec §FR-035]
- [x] CHK007 ¿Se define el comportamiento ante zonas distintas en un carrito? [Edge Case, Spec §Edge Cases]
- [x] CHK008 ¿Se define que el bot no escribe en mediación ni en reabiertos? [Coverage, Spec §FR-022, §Edge Cases]

## Acciones de plata

- [x] CHK009 ¿Cada acción tiene su consecuencia descrita para el modal? [Completeness, Spec §FR-031]
- [x] CHK010 ¿El reembolso parcial se limita a los porcentajes que ofrece ML y excluye el 100%? [Clarity, research R3]
- [x] CHK011 ¿Está definido el permiso, quién lo tiene por defecto y la respuesta sin permiso? [Completeness, Spec §FR-033, §US5-5]
- [x] CHK012 ¿Se cubre el doble clic / ejecución concurrente? [Edge Case, Spec §US5-6]
- [x] CHK013 ¿Se exigen fotos para los motivos de revisión que ML exige (SRF2, SRF4)? [Completeness, Spec §FR-034]
- [x] CHK014 ¿Queda registrado quién, cuándo, qué y el resultado de cada acción? [Traceability, data-model ml_reclamo_acciones]

## Bandeja

- [x] CHK015 ¿Está definido qué entra en cada pestaña (incluidas compras y conversaciones bloqueadas)? [Completeness, Spec §FR-003, §US1-3]
- [x] CHK016 ¿Está definido el orden dentro de cada pestaña? [Clarity, Spec §FR-004]
- [x] CHK017 ¿Está definida la pestaña inicial y la apertura desde campanita/ícono de reclamos? [Coverage, Spec §FR-005]
- [x] CHK018 ¿Hay una lista cerrada de estados por fila y la condición de cada uno? [Clarity, Spec §FR-006/007, data-model]
- [x] CHK019 ¿Se definió qué se deja de mostrar en una conversación respondida? [Clarity, Spec §FR-010]
- [x] CHK020 ¿Se definió el comportamiento en el celular? [Coverage, Spec §US1-6]
- [x] CHK021 ¿Queda claro que la pantalla de Reclamos (DataTable) sigue existiendo? [Consistency, Spec §Clarifications]

## Resolver los "gracias"

- [x] CHK022 ¿Se acota a mensajes de cierre (no "sólo adjuntos", no "ya contestada")? [Clarity, research R6]
- [x] CHK023 ¿Se define que las gestiones abiertas no se cierran? [Consistency, Spec §FR-015]
- [x] CHK024 ¿Se define la vuelta a pendiente si escribe de nuevo? [Recovery, Spec §US3-3]

## Dependencias

- [x] CHK025 ¿Está documentado el paso operativo de tildar los avisos en ML y que la consulta de 10 min queda de respaldo? [Dependency, Spec §FR-040/041, quickstart §5]
- [x] CHK026 ¿Los textos nuevos quedan marcados como a aprobar por el usuario? [Assumption, checklist requirements Notes]
- [x] CHK027 ¿SC-004 se puede medir con datos que ya se guardan (etapa del reclamo)? [Measurability, Spec §SC-004]
