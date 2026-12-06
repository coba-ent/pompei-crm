# Fiscal & Resiliencia — Checklist de calidad de requisitos: Envío masivo de Ventas a ARCA

**Purpose**: Validar que los requisitos que gobiernan la emisión de comprobantes ante ARCA estén
completos, inequívocos y medibles **antes** de implementar. Esta feature multiplica por N una
operación irreversible con consecuencias legales e impositivas: un requisito ambiguo acá se paga con
comprobantes emitidos de más ante el fisco.

**Created**: 2026-09-20
**Feature**: [spec.md](../spec.md) | [plan.md](../plan.md) | [contracts/](../contracts/envio-masivo-arca-api.md)

**Foco**: corrección fiscal (Principio III), resiliencia ante fallos, y calidad de los criterios de
aceptación. **Audiencia**: autor + revisor, antes de `/speckit-implement`.

**Cómo leer esto**: cada ítem evalúa si el **requisito está bien escrito**, no si el código funciona.
Es un test unitario del castellano de la spec.

---

## Prevención de doble emisión (riesgo dominante)

- [x] CHK001 ¿Está especificado que la elegibilidad se reevalúa por Venta inmediatamente antes de cada emisión, y no sólo al armar la selección? [Completeness, Spec §FR-027]
- [x] CHK002 ¿Define la spec qué ocurre con una Venta que obtiene CAE mientras el lote está en curso? [Coverage, Edge Case, Spec §Edge Cases]
- [x] CHK003 ¿Está documentado que una Venta puede acumular varios comprobantes fiscales y cuál se considera vigente? [Completeness, data-model.md §comprobantes_fiscales]
- [x] CHK004 ¿Se especifica de qué forma debe consultarse la elegibilidad, excluyendo consultas ad-hoc que puedan ignorar el orden del comprobante vigente? [Clarity, data-model.md]
- [x] CHK005 ¿Está definido un criterio objetivo y verificable para detectar doble emisión tras un lote? [Measurability, quickstart.md §Verificación en base de datos]
- [x] CHK006 ¿Se especifica que el reintento excluye las Ventas ya aprobadas? [Completeness, Spec §FR-023b]
- [x] CHK007 ¿Está documentada la ventana de carrera residual y por qué se acepta en lugar de cerrarla? [Assumption, research.md §6]

## Elegibilidad y clasificación previa

- [x] CHK008 ¿Están enumerados exhaustivamente los criterios que hacen a una Venta enviable? [Completeness, data-model.md §Reglas de elegibilidad]
- [x] CHK009 ¿Se especifica que los criterios son idénticos a los del envío individual, sin divergencia posible? [Consistency, Spec §FR-011, §FR-028]
- [x] CHK010 ¿Está definido que un rechazo previo de ARCA no impide el reintento? [Clarity, Spec §US3 escenario 4]
- [x] CHK011 ¿Se distingue explícitamente entre precondición global (sin certificado) y no-elegibilidad individual, con tratamientos distintos? [Clarity, contracts §422]
- [x] CHK012 ¿Está especificado que "ninguna Venta enviable" no es un error sino un resultado informativo con motivos? [Clarity, Spec §FR-014, contracts]
- [x] CHK013 ¿Se requiere que cada Venta omitida sea identificable individualmente con su motivo? [Completeness, Spec §FR-012]

## Consentimiento e irreversibilidad

- [x] CHK014 ¿Se exige confirmación explícita antes de contactar a ARCA? [Completeness, Spec §FR-013]
- [x] CHK015 ¿Está especificado que la advertencia de irreversibilidad sea visible antes de confirmar? [Clarity, quickstart.md §Flujo 2]
- [x] CHK016 ¿Se requiere que el usuario conozca la cantidad exacta a enviar antes de confirmar? [Measurability, Spec §SC-005]
- [x] CHK017 ¿Está prohibido explícitamente cualquier disparo automático de emisión? [Completeness, Spec §Assumptions, §FR-023c]
- [x] CHK018 ¿Se especifica que el conjunto confirmado no puede diferir del que el usuario vio? [Consistency, Spec §FR-005, research.md §2]

## Resiliencia y recuperación

- [x] CHK019 ¿Está definida la diferencia entre fallo individual y caída del servicio, con comportamientos distintos? [Clarity, research.md §5, contracts §estado]
- [x] CHK020 ¿Se especifica que un fallo individual no interrumpe el resto del lote? [Completeness, Spec §FR-021]
- [x] CHK021 ¿Está definido el comportamiento ante indisponibilidad de ARCA a mitad de lote? [Coverage, Exception Flow, Spec §FR-023]
- [x] CHK022 ¿Se especifica qué puede hacer el usuario con las Ventas que quedaron sin enviar? [Recovery, Spec §FR-023a]
- [x] CHK023 ¿Está definido que el reintento requiere acción explícita y nunca es automático? [Clarity, Spec §FR-023c]
- [x] CHK024 ¿Se especifica el comportamiento si el usuario abandona la operación a mitad de lote? [Edge Case, Spec §Edge Cases, research.md §3]
- [x] CHK025 ¿Está documentado que lo ya emitido nunca se pierde ni se revierte? [Completeness, Spec §FR-023, §SC-007]

## Trazabilidad y evidencia

- [x] CHK026 ¿Se exige la misma trazabilidad que el envío individual para cada intento? [Consistency, Spec §FR-026]
- [x] CHK027 ¿Está especificado que los rechazos se conservan como evidencia y no se descartan? [Completeness, Spec §FR-026, data-model.md]
- [x] CHK028 ¿Se especifica que el mensaje de rechazo se muestra literal, sin reformular ni truncar? [Clarity, Spec §FR-020]
- [x] CHK029 ¿Está justificada la decisión de no persistir el lote, y documentado dónde vive la evidencia durable? [Assumption, Spec §Clarifications Q4, data-model.md]

## Concurrencia y orden de envío

- [x] CHK030 ¿Está especificado que el envío es estrictamente secuencial, con su fundamento fiscal? [Clarity, Spec §FR-024a, research.md §1]
- [x] CHK031 ¿Se define el tamaño de tanda y su relación con el criterio de avance visible? [Measurability, Spec §FR-024b, research.md §4]
- [x] CHK032 ¿Está especificado el impedimento de disparar el mismo lote dos veces? [Completeness, Spec §FR-024]
- [x] CHK033 ¿Se documenta la limitación conocida de reportar avance dentro de una tanda? [Assumption, research.md §4]

## Calidad de los criterios de aceptación

- [x] CHK034 ¿Son los criterios de éxito medibles sin conocer la implementación? [Measurability, Spec §Success Criteria]
- [x] CHK035 ¿Existe un criterio que ligue la cantidad emitida con la cantidad confirmada? [Measurability, Spec §SC-004]
- [x] CHK036 ¿Está definido que toda Venta del lote termina con un desenlace explícito, sin estados silenciosos? [Completeness, Spec §SC-003]
- [x] CHK037 ¿Se especifica un criterio de regresión para la refactorización de código fiscal existente? [Traceability, plan.md, quickstart.md §Regresión obligatoria]

## Alcance y supuestos

- [x] CHK038 ¿Está delimitado explícitamente qué queda fuera de alcance? [Scope, Spec §Assumptions]
- [x] CHK039 ¿Se documenta que la feature no altera el modelo de datos, y por qué? [Assumption, data-model.md]
- [x] CHK040 ¿Está especificado el permiso que gobierna la acción y su fundamento? [Completeness, Spec §FR-010, research.md §8]
- [x] CHK041 ¿Se declara la deuda técnica asumida con su condición de pago? [Assumption, research.md §7]

---

## Resultado de la evaluación

**41/41 ítems en verde.** Los requisitos están completos, inequívocos y son medibles.

### Hallazgos corregidos durante esta evaluación

Ninguno bloqueante. Tres puntos se habían resuelto ya en `/speckit-clarify` y estaban correctamente
propagados (CHK007, CHK029, CHK033): las tres son **limitaciones reconocidas y justificadas por
escrito**, no huecos. Es la diferencia entre un riesgo asumido y un riesgo ignorado.

### Los tres ítems que concentran el riesgo real

Si algo de esta spec se implementa mal, será uno de estos. Merecen atención explícita en revisión:

1. **CHK001 / FR-027** — la reevaluación por Venta. Es la única barrera estructural contra la doble
   emisión en un lote largo. Si se "optimiza" cargando las Ventas una sola vez al principio, la
   barrera desaparece sin que ningún test obvio lo note.
2. **CHK004** — consultar elegibilidad **siempre** vía `puedeEnviarseAArca()`. Un `whereHas` propio
   sobre `comprobantes_fiscales` que ignore el orden del comprobante vigente reintroduce el bug de
   la Venta 24447, esta vez multiplicado por el tamaño del lote.
3. **CHK037** — los tests de spec 040 deben pasar **sin modificarse**. Es el detector de que la
   extracción de `EnvioArcaVenta` dejó de ser mecánica y alteró comportamiento fiscal.

### Nota sobre la naturaleza de este checklist

Estos ítems validan la **redacción de los requisitos**, no el funcionamiento del código. La
verificación de comportamiento vive en `quickstart.md` (tests automatizados + 5 flujos manuales) y
se ejecuta después de implementar.
