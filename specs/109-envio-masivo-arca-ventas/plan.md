# Implementation Plan: Envío masivo de Ventas a ARCA

**Branch**: `109-envio-masivo-arca-ventas` | **Date**: 2026-09-20 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/109-envio-masivo-arca-ventas/spec.md`

## Summary

Llevar al listado de Ventas el patrón de selección múltiple que ya tiene Productos (spec 004) y
colgarle una única acción masiva: **Enviar a ARCA**. El envío se procesa server-side en tandas
secuenciales de 10 Ventas, encadenadas desde el front, con un modal que muestra el desenlace
individual de cada Venta (CAE obtenido, o el rechazo textual de ARCA).

**Enfoque técnico**: no se reimplementa nada fiscal. El lote es un **orquestador** que llama por cada
Venta al mismo camino que ya usa el envío individual (`EmisorComprobante::emitir()`), extraído a un
servicio compartido para que listado individual y lote no diverjan. Sin migraciones, sin entidades
nuevas: la evidencia durable sigue siendo `comprobantes_fiscales` + `arca_logs_auditoria`.

**El riesgo central de esta feature no es técnico sino fiscal**: emitir de más. Todo el diseño se
ordena alrededor de tres barreras — clasificación previa visible, reevaluación por Venta en el
instante previo al envío, y envío estrictamente secuencial.

## Technical Context

**Language/Version**: PHP 8.2 (Laravel 12)

**Primary Dependencies**: Eloquent, Yajra DataTables (server-side), Bootstrap 5 (NexaDash), jQuery,
Toastr. Integración ARCA existente: `App\Services\Arca\EmisorComprobante` (WSAA + WSFEv1 vía SOAP).

**Storage**: MySQL. **Sin migraciones en esta feature** — se reutilizan `ventas`,
`comprobantes_fiscales` y `arca_logs_auditoria`.

**Testing**: PHPUnit (Feature tests). Foco obligatorio por Principio IV: es lógica con impacto fiscal.

**Target Platform**: Aplicación web, navegador de escritorio.

**Project Type**: Web application (Laravel monolito con Blade + JS).

**Performance Goals**: Señal de avance al usuario cada ≤10s (SC-006). Con tandas de 10 Ventas y
~1-3s por solicitud a ARCA, cada tanda cierra en ~10-30s; el avance se refresca al completarse cada
tanda y, dentro de ella, no hay forma de reportar sin romper la atomicidad de la respuesta.

**Constraints**:
- Envío **estrictamente secuencial** hacia ARCA (FR-024a): la numeración de comprobantes es
  correlativa por punto de venta.
- Sin recarga de página en toda la operación (CLAUDE.md §2).
- El mensaje de rechazo de ARCA se muestra **textual** (FR-020).

**Scale/Scope**: El histórico cargado ronda las ~24.000 Ventas. Un lote realista es de 10 a 300
Ventas. El diseño debe tolerar que el usuario seleccione "todo el filtro" sobre un filtro amplio.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principio | Estado | Justificación |
|---|---|---|
| **I. Documentación de dominio como fuente de verdad** | ✅ PASS | Se leyeron §4.1 y las actualizaciones de spec 034/040/097 de `documentacion_principal_crm.md` antes de especificar. La feature **no** introduce entidades ni campos nuevos (Q4 de clarify), así que `modelo_datos.md` no se toca. Sí hay que documentar la pantalla en el doc principal antes de `/speckit-tasks`. |
| **II. Desarrollo spec-driven** | ✅ PASS | Cadena completa: specify → clarify (4 Q) → plan → checklist → tasks → analyze. |
| **III. Corrección fiscal innegociable (ARCA)** | ✅ PASS — **es el eje del diseño** | No se emite sin CAE aprobado; los rechazos se conservan (FR-026); resiliencia ante caída de ARCA con reintento manual explícito (FR-023a/c); **sin ningún disparo automático** (lección del incidente 04/08/2026). La reevaluación por Venta (FR-027) es la barrera contra doble emisión del incidente 14/08/2026. |
| **IV. Testing donde hay dinero o impacto fiscal** | ✅ PASS | Feature tests obligatorios sobre: clasificación de elegibles, reevaluación previa al envío, corte por caída de ARCA, y no-duplicación en reintento. Detallados en `quickstart.md`. |
| **V. Convenciones Laravel + dominio en español** | ✅ PASS | Servicio `App\Services\Arca\EnvioMasivoVentas`, rutas `ventas.arca.*`, nombres de dominio en español. Sin `empresa_id` (single-tenant). |

**Veredicto**: sin violaciones. Complexity Tracking no aplica.

### Nota sobre el gate III

Esta feature multiplica por N un riesgo que ya existía. Dos reglas del dominio, ya documentadas y
pagadas con incidentes reales, son **requisitos de implementación no negociables** acá:

1. `Venta::comprobanteFiscal()` devuelve el comprobante **vigente** (aprobado primero, luego último
   intento). Toda verificación de elegibilidad debe pasar por `puedeEnviarseAArca()`, nunca por una
   consulta ad-hoc a `comprobantes_fiscales`.
2. Una Venta puede acumular varios comprobantes. El lote **nunca** decide elegibilidad con datos
   leídos al armar la selección: los relee por Venta, en el momento (FR-027).

## Project Structure

### Documentation (this feature)

```text
specs/109-envio-masivo-arca-ventas/
├── plan.md              # Este archivo
├── spec.md              # Especificación (con Clarifications)
├── research.md          # Fase 0 — decisiones técnicas
├── data-model.md        # Fase 1 — sin cambios de esquema; modelo en memoria
├── quickstart.md        # Fase 1 — guía de validación y escenarios de test
├── contracts/
│   └── envio-masivo-arca-api.md   # Contrato de los endpoints del lote
└── tasks.md             # Fase 2 (/speckit-tasks)
```

### Source Code (repository root)

```text
app/
├── Http/
│   ├── Controllers/
│   │   └── VentaController.php            # MOD: + previsualizarEnvioMasivo(), + enviarArcaMasivo()
│   └── Requests/Venta/
│       └── EnvioMasivoArcaRequest.php     # NUEVO: valida selección (ids | filtro) y tanda
├── Services/
│   └── Arca/
│       ├── EmisorComprobante.php          # SIN CAMBIOS (se reutiliza tal cual)
│       ├── EnvioArcaVenta.php             # NUEVO: envío de UNA Venta (extraído de enviarArca())
│       └── EnvioMasivoVentas.php          # NUEVO: clasificación + orquestación de la tanda

resources/
├── js/
│   └── ventas.js                          # MOD: selección múltiple + orquestación de tandas
└── views/ventas/
    ├── index.blade.php                    # MOD: columna checkbox, barra de selección
    └── _modales_arca_masivo.blade.php     # NUEVO: confirmación + progreso/resultado

routes/
└── web.php                                # MOD: 2 rutas nuevas bajo ventas.arca.*

tests/Feature/
├── EnvioMasivoArcaTest.php                # NUEVO: clasificación, tandas, corte, permisos
└── EnvioMasivoArcaNoDuplicaTest.php       # NUEVO: la barrera antidoble-emisión (FR-027)
```

**Structure Decision**: monolito Laravel existente. La feature se apoya en la estructura vigente y
agrega un servicio de dominio (`EnvioMasivoVentas`) más un servicio extraído (`EnvioArcaVenta`).

**Por qué extraer `EnvioArcaVenta`**: hoy el armado del payload fiscal vive dentro de
`VentaController::enviarArca()` (líneas ~780-795). Si el lote lo duplicara, tendríamos dos lugares
donde se arma un payload que va al fisco, y la próxima corrección fiscal (como la del DocTipo del
14/08/2026) arreglaría uno solo. FR-028 exige que ambos caminos produzcan el mismo resultado: la
única forma honesta de garantizarlo es que sean el mismo código.

## Constitution Check — re-evaluación post-diseño (Fase 1)

Revisado contra los artefactos generados. **Sin violaciones nuevas.**

| Principio | Post-diseño | Evidencia |
|---|---|---|
| I | ✅ PASS | `data-model.md` confirma cero cambios de esquema → `modelo_datos.md` intacto. Pendiente antes de `/speckit-tasks`: documentar la pantalla en `documentacion_principal_crm.md` §4.1. |
| II | ✅ PASS | Artefactos completos: research, data-model, contracts, quickstart. |
| III | ✅ PASS | El contrato fija las 5 garantías del endpoint de tanda, con FR-027 como barrera explícita. `quickstart.md` incluye la consulta SQL que detecta doble emisión como criterio bloqueante. |
| IV | ✅ PASS | Dos archivos de test, uno dedicado exclusivamente a la no-duplicación. Los tests de spec 040 quedan como regresión obligatoria **sin modificar**. |
| V | ✅ PASS | Nombres en español; servicios en `App\Services\Arca`; sin pelear con el framework. |

**Una decisión de diseño merece señalarse**: extraer `EnvioArcaVenta` toca código fiscal que hoy
funciona en producción. Es la única forma de cumplir FR-028 de manera estructural en lugar de por
promesa, pero implica riesgo. La mitigación es el criterio de regresión del `quickstart.md`: si los
tests de spec 040 necesitan cambiar, la extracción dejó de ser mecánica y hay que revisarla.

## Complexity Tracking

> Sin violaciones de la constitución. Tabla no aplicable.
