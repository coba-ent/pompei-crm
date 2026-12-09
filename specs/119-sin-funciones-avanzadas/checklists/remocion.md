# Checklist de requisitos: remoción de Funciones Avanzadas

**Purpose**: validar que los requisitos de la remoción estén completos, claros y sin contradicciones
antes de desglosar tareas.
**Created**: 2026-12-09
**Feature**: [spec.md](../spec.md)

## Completitud

- [x] CHK001 ¿Está definido el reemplazo de **cada uno** de los 11 switches (o que no lo necesita)? [Completeness, Spec §Contexto tabla, Plan §Summary]
- [x] CHK002 ¿Se especifica qué pasa con la pantalla standalone y con la pestaña dentro de Configuración? [Completeness, Spec §FR-001, FR-005]
- [x] CHK003 ¿Se especifica el destino del permiso `configuracion.funciones` y de quien lo usaba (pantalla del bot)? [Completeness, Spec §FR-004, FR-015]
- [x] CHK004 ¿Se documenta qué ve el usuario en Ingresos → ML/Tiendanube sin cuenta conectada, ahora que el link es siempre visible? [Gap→resuelto, Research R8, Contrato §Pantallas]
- [x] CHK005 ¿Está definido el texto que reemplaza "función desactivada en Funciones Avanzadas" en los bloqueos? [Completeness, Contrato §Comportamiento — se quita, quedan los mensajes de conexión existentes]
- [x] CHK006 ¿Se contempla la limpieza de tests y una línea base contra la cual medir "sin fallas nuevas"? [Completeness, Spec §SC-004, Research R9]

## Claridad

- [x] CHK007 ¿"Facturación habilitada" está definido con una condición verificable (certificado activo) y no con un adjetivo? [Clarity, Spec §FR-007]
- [x] CHK008 ¿"WhatsApp configurada" está distinguido de "conectada" y justificado? [Clarity, Spec §Clarifications, Research R4]
- [x] CHK009 ¿Está claro qué pestaña se abre por defecto? [Clarity, Spec §FR-005]

## Consistencia

- [x] CHK010 ¿Lo que dice la spec 118 ("visible con la función WhatsApp activa") se actualiza para no contradecir esta spec? [Consistency, Docs §5.5 — tarea de documentación]
- [x] CHK011 ¿La spec 033 / modelo de datos ("el flag del bot vive en funciones_avanzadas") se corrige? [Consistency, Data model, tarea de documentación]
- [x] CHK012 ¿La excepción "Ventas sin stock" de §5.1 queda absorbida por la nueva decisión sin contradicción? [Consistency, Docs §5.1]

## Escenarios y bordes

- [x] CHK013 ¿Está definido qué pasa en una base con una función construida apagada? [Edge Case, Spec §Edge Cases, FR-016]
- [x] CHK014 ¿Está definida la reversión de la migración? [Recovery, Spec §FR-017, Data model §Reversión]
- [x] CHK015 ¿Está cubierto el certificado vencido pero activo? [Edge Case, Spec §Edge Cases]
- [x] CHK016 ¿Está cubierta la conexión de WhatsApp caída con credenciales cargadas? [Edge Case, Spec §Edge Cases]

## No funcionales

- [x] CHK017 ¿Se exige no agregar consultas por fila al reemplazar `activaEnRequest`? [Performance, Plan §Technical Context]
- [x] CHK018 ¿Se exige que producción no cambie de comportamiento y cómo verificarlo sin pruebas funcionales allí? [Non-functional, Spec §SC-002, Quickstart §7]

## Notes

- Todos los ítems pasan; CHK004 se resolvió durante el plan agregando el aviso en las pantallas de
  Ingresos (Research R8).
