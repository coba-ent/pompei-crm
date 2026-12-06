# Implementation Plan: Planificaciones de Venta (Instalación / Envío / Otro)

**Branch**: `107-planificaciones-ventas` | **Date**: 2026-09-19 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `specs/107-planificaciones-ventas/spec.md`

## Summary

Se agrega una capa de **planificación de trabajo físico** (instalaciones y envíos) sobre las Ventas
existentes, más un **padrón de Técnicos** con ABM propio. La Planificación es un evento agendado
(fecha, hora opcional, estado, dirección, responsable, técnico/transportista, notas) que puede
agrupar **varias ventas** (un reparto) o ninguna (una visita suelta).

Módulo **aditivo puro**: ninguna operación mueve stock, tesorería ni comprobantes fiscales. La vista
de Calendario que consume estos datos queda para la spec 108.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12
**Primary Dependencies**: Eloquent, `yajra/laravel-datatables` (ya en el proyecto), Bootstrap 5
(NexaDash), Select2, Toastr, DataTables
**Storage**: MySQL — 4 objetos nuevos: `tecnicos`, `planificaciones`, `planificacion_venta`, más
permisos nuevos en el catálogo existente
**Testing**: PHPUnit (Feature tests), suite existente en `tests/Feature/`
**Target Platform**: Web (Blade + Vite)
**Project Type**: Monolito Laravel (web app)
**Performance Goals**: listados con DataTables server-side; volumen esperado bajo (decenas de
eventos por mes) pero la regla del proyecto exige server-side igual
**Constraints**: sin impacto en stock/fiscal/tesorería; sin recarga de página en ninguna operación
**Scale/Scope**: single-tenant, ~4 entidades, 2 pantallas (sección embebida + ABM de técnicos)

## Constitution Check

| Principio | Estado | Justificación |
|---|---|---|
| **I. Documentación de dominio como fuente de verdad** | ✅ Cumple | `docs/documentacion_principal_crm.md §3.6ter` y `docs/modelo_datos.md` (`tecnicos`, `planificaciones`, `planificacion_venta`) actualizados **antes** de `tasks`, en el mismo cambio. Se corrigió además la nota desactualizada de la línea ~692 que decía que Transportista estaba pendiente. |
| **II. Desarrollo spec-driven** | ✅ Cumple | Esta spec precede al código. Cadena completa specify→clarify→plan→checklist→tasks→analyze. |
| **III. Corrección fiscal innegociable (ARCA)** | ✅ No aplica / Cumple | La Planificación **no es documento fiscal ni contable**: sin CAE, sin ARCA, sin importes, sin movimiento de stock ni tesorería (FR-011, SC-004, verificado por test). Por eso **no lleva soft delete** — la exigencia del principio III alcanza a "documentos fiscales o con impacto contable", y ésta no lo es. Decisión documentada en `research.md` Decisión 3. |
| **IV. Testing donde hay dinero o impacto fiscal** | ✅ Cumple | No hay cálculo de importes ni fiscalidad. Aun así se exige un test que **pruebe la ausencia** de efectos (SC-004): que ninguna operación sobre planificaciones genere movimientos de stock/tesorería/comprobantes. Más tests de CRUD y de la regla de técnico inactivo/no eliminable. |
| **V. Convenciones Laravel + dominio en español** | ✅ Cumple | Tablas/modelos/rutas en español snake_case (`planificaciones`, `tecnicos`, `planificacion_venta`). FormRequests, Eloquent, migraciones versionadas. Single-tenant, sin `empresa_id`. |

**Gate**: PASA. Sin violaciones que justificar.

### Cumplimiento de las especificaciones de diseño obligatorias (CLAUDE.md)

| Regla | Aplicación en esta spec |
|---|---|
| 1. DataTables server-side AJAX | `planificaciones.data` y `tecnicos.data` con Yajra, patrón de `OrdenCompraController::data()`. **Se aparta deliberadamente del precedente de Remitos** (tabla estática Blade) — ver `research.md` Decisión 5. |
| 2. Modales Bootstrap + AJAX, sin recarga | Alta/edición/eliminación de planificaciones y de técnicos, todo por modal. La tabla se recarga con `.ajax.reload()`. |
| 3. Toastr | Éxito/error de cada operación. Sin `alert()` ni flash con recarga. |
| 4. Modal PDF compartido | **No aplica**: esta spec no genera documentos imprimibles. |
| 5. Select2 | Técnico, Transportista, Responsable y Ventas. `dropdownParent` = el modal. Transportista con alta al vuelo. El selector de **Ventas es múltiple** (`multiple`) y con `ajax` por ser catálogo grande. |
| 6. `data-fecha-ar` / `AppFecha` | Campo `fecha`. Lectura con `AppFecha.get()`, escritura con `AppFecha.set()`, envío con `AppFecha.serializeArray()`. Contrato al backend en ISO. **Nunca** `<input type="date">`. El campo `hora` es aparte (texto `HH:MM`), no afectado por el bug de locale. |

## Project Structure

### Documentation (this feature)

```
specs/107-planificaciones-ventas/
├── spec.md              # Especificación funcional
├── plan.md              # Este archivo
├── research.md          # Decisiones técnicas y alternativas descartadas
├── data-model.md        # Entidades, columnas, relaciones, validaciones
├── quickstart.md        # Guía de validación manual end-to-end
├── contracts/
│   ├── planificaciones-api.md
│   └── tecnicos-api.md
├── checklists/
│   └── requirements.md
└── tasks.md             # (lo genera /speckit-tasks)
```

### Source Code (repository root)

```
app/
├── Models/
│   ├── Planificacion.php          # NUEVO
│   ├── Tecnico.php                # NUEVO
│   ├── Transportista.php          # MOD: + hasMany(Planificacion)
│   └── Venta.php                  # MOD: + belongsToMany(Planificacion)
├── Http/
│   ├── Controllers/
│   │   ├── PlanificacionController.php   # NUEVO
│   │   └── TecnicoController.php         # NUEVO
│   └── Requests/
│       ├── Planificacion/
│       │   ├── StorePlanificacionRequest.php   # NUEVO
│       │   └── UpdatePlanificacionRequest.php  # NUEVO
│       └── Tecnico/
│           ├── StoreTecnicoRequest.php         # NUEVO
│           └── UpdateTecnicoRequest.php        # NUEVO
database/
├── migrations/
│   ├── 2026_09_19_190001_create_tecnicos_table.php              # NUEVO
│   ├── 2026_09_19_190002_create_planificaciones_table.php       # NUEVO
│   └── 2026_09_19_190003_create_planificacion_venta_table.php   # NUEVO
└── seeders/
    └── PermisoSeeder.php          # MOD: + permisos planificaciones/tecnicos
resources/
├── views/
│   ├── ventas/
│   │   └── detalle.blade.php      # MOD: + sección Planificaciones
│   ├── planificaciones/
│   │   └── _modal.blade.php       # NUEVO (modal compartido alta/edición)
│   └── tecnicos/
│       ├── index.blade.php        # NUEVO
│       └── _modal.blade.php       # NUEVO
├── js/
│   ├── planificaciones.js         # NUEVO
│   └── tecnicos.js                # NUEVO
└── views/elements/sidebar.blade.php  # MOD: entrada a Técnicos
routes/web.php                     # MOD: rutas de ambos módulos
config/dz.php                      # MOD: pagelevel (select2/datatables) de las vistas nuevas
vite.config.js                     # MOD: entradas JS nuevas
tests/Feature/Planificaciones/
├── PlanificacionCrudTest.php          # NUEVO
├── PlanificacionVentasMultiplesTest.php  # NUEVO
├── PlanificacionSinEfectosTest.php    # NUEVO (SC-004)
└── TecnicoAbmTest.php                 # NUEVO
```

**Structure Decision**: monolito Laravel existente. Se sigue la organización por módulo ya usada en
spec 106 (Órdenes de Compra): controlador por entidad, FormRequests en subcarpeta, JS por pantalla,
tests agrupados en `tests/Feature/<Modulo>/`.

## Complexity Tracking

Sin desviaciones de la constitución que requieran justificación.

La única decisión que merece registro es el **muchos-a-muchos** Planificación↔Venta, que agrega una
tabla pivote donde una FK simple habría bastado para el caso mínimo. Está justificada por el caso de
uso real del reparto (US4) confirmado por el usuario; ver `research.md` Decisión 1. El costo es una
tabla y un `belongsToMany`, ambos patrones estándar de Eloquent — no introduce complejidad
estructural nueva al proyecto.

## Ampliación 2026-12-05 — US6: planificar desde la emisión de la Venta

**Resumen**: en Nueva Venta, un botón debajo de "Métodos de Envío" abre el **mismo modal** de
planificación en modo *borrador* (sin Ventas asociadas ni Estado). El modal no graba: retiene los
datos en `ventas.js`. Al guardar la venta, el payload de `POST ventas` lleva un bloque opcional
`planificacion`, y `VentaController::store()` la crea **dentro de la misma `DB::transaction`** que la
venta, asociada a ella. Sin el bloque, el contrato de la venta no cambia (FR-037).

**Constitution Check (ampliación)**: I ✅ (§3.6ter actualizado antes de tasks) · II ✅ · III ✅ no
aplica — la planificación sigue sin efectos fiscales; el alta de la venta mantiene exactamente su
lógica de stock/numeración, el bloque nuevo se ejecuta después y dentro de la misma transacción ·
IV ✅ test de atomicidad (venta inválida ⇒ sin planificación; planificación inválida ⇒ sin venta) y
de ausencia de efectos extra · V ✅. **Gate: PASA.**

**Diseño técnico** (detalle en `research.md` Decisiones 8–11):

| Pieza | Cambio |
|---|---|
| `app/Services/Planificaciones/CrearPlanificacion.php` | **NUEVO**. Extrae de `PlanificacionController::store()` la creación (alta al vuelo de transportista + `create` + `sync` de ventas). Lo usan el controlador de planificaciones y el de ventas — una sola fuente de la regla. |
| `app/Http/Requests/Planificacion/ReglasPlanificacion.php` | **NUEVO** (trait o clase estática). Reglas de alta con prefijo opcional (`''` o `'planificacion.'`) incluyendo `prohibited_if` de FR-008 con el prefijo correcto. `StorePlanificacionRequest` pasa a usarlo sin cambiar su comportamiento. |
| `app/Http/Requests/StoreVentaRequest.php` | + `planificacion` `nullable|array` + reglas prefijadas; `after()`: si viene `planificacion` y el usuario no tiene `planificaciones.crear` → error en `planificacion` (FR-039). Mensajes 422 con claves `planificacion.*`. |
| `app/Http/Controllers/VentaController.php` | `store()`: dentro de la transacción existente, después de etiquetas/stock/presupuesto, `if (! empty($datos['planificacion'])) CrearPlanificacion::ejecutar($datos['planificacion'] + ['venta_ids' => [$venta->id]])`. El atajo de `submit_token` ya corta antes de la transacción ⇒ FR-038 sin código nuevo. `create()`: pasa `usuarios` y las rutas del modal a la vista. |
| `app/Http/Controllers/ClienteController.php` | `opciones()`: + `domicilio` en cada cliente (aditivo) para la precarga FR-035. |
| `resources/views/ventas/form.blade.php` | Sólo si `! $venta` y `@can('planificaciones.crear')`: botón + contenedor del resumen debajo de `#f-metodos-envio`; `@include('planificaciones._modal')`, `window.PlanificacionesConfig` (rutas de catálogos, permisos, usuarios, **sin** `ventaId`) y `@vite('resources/js/planificaciones.js')`. Nada más en la vista. |
| `resources/js/planificaciones.js` | `AppPlanificaciones.abrirBorrador({ datos, direccionSugerida, errores, onConfirmar })`: modo borrador (oculta `#pl-ventas-wrap`/`#pl-estado-wrap`, título y botón "Confirmar"), valida en cliente tipo/fecha/hora, llama `onConfirmar(datos)` sin AJAX. `abrirModal()` normal restaura el modo. |
| `resources/js/ventas.js` | Estado `planificacionBorrador`; botón ⇒ `abrirBorrador` con el domicilio del cliente elegido; resumen + Editar/Quitar; `payload()` agrega `planificacion` sólo si hay borrador; en `fail` 422 con claves `planificacion.*` ⇒ reabre el borrador con los errores (prefijo quitado). |
| `config/dz.php` | Verificar que el pagelevel de `ventas.create` ya registra Select2 (lo usa el formulario) — sin cambio esperado. |
| `tests/Feature/Planificaciones/PlanificacionDesdeVentaTest.php` | **NUEVO** (ver tasks). |

**Correcciones de la validación manual (ya aplicadas, 05/12/2026)**: `tecnicos.js` manda `activo`
como 1/0; `show()` devuelve `tecnico`/`transportista` actuales y `cliente_domicilio` por venta;
`opcionesVentas()` devuelve `cliente_domicilio`; `planificaciones.js` re-aplica FR-007 al cambiar
ventas y conserva el técnico inactivo en edición; hora como texto `HH:MM`; Select2 en castellano y
reapertura tras elegir venta (regla 5); pivote `withTimestamps()`; contraste del Calendario (spec
108, `contagram-custom.css`) con leyenda de colores.
