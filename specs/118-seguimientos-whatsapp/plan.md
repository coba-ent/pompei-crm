# Implementation Plan: Seguimientos por WhatsApp (presupuestos pendientes y recordatorio de recambio)

**Branch**: `118-seguimientos-whatsapp` | **Date**: 2026-12-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `specs/118-seguimientos-whatsapp/spec.md`

## Summary

Segundo consumidor de la integración de WhatsApp (spec 117): un **motor de envíos programados** con dos
usos.

1. **Seguimiento de presupuestos**: botón "Programar seguimiento" en el menú de fila y el detalle del
   presupuesto (modal con cuándo, teléfono `+54 9` y nombre del saludo) y una **regla** opcional
   "a los N días, si sigue pendiente y sin venta" que sólo aplica hacia adelante. Envía el PDF vigente
   del presupuesto con la plantilla del uso `seguimiento_presupuesto`.
2. **Recordatorio de recambio**: productos marcados con un intervalo en meses; cada compra programa el
   recordatorio del cliente; lista editable a mano; recurrente mientras el cliente siga en la lista.
   Plantilla del uso `recordatorio_recambio`, sin PDF.
3. **Comando `seguimientos:procesar`** cada minuto: reconcilia regla y recambio, cancela lo que dejó de
   valer y envía lo vencido dentro de la ventana horaria y del tope diario, con reclamo atómico (nunca
   dos veces) y sin reintento automático.
4. **Pantalla Seguimientos** (Mensajería → Seguimientos): tabla server-side con estado visible combinado
   (Programado → Enviado → Entregado → Leído → Respondido / Fallido / Cancelado / Omitido), KPIs,
   acciones en modales; pestañas Recambio y Configuración sólo Admin.
5. **Webhook**: 131050 (baja de marketing) marca al cliente "No enviar seguimientos"; 131049 (tope de
   marketing de Meta) motivo propio; entrantes marcan *Respondido*.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JS ES2015+ (jQuery) con Vite

**Primary Dependencies**: servicios de la spec 117 (`EnviadorDocumentos`, `RenderizadorPlantilla`,
`TelefonosCliente`, `NormalizadorTelefono`, `NombreCliente`, `ProcesadorWebhook`,
`PlantillasSugeridas`, `GeneradorPdf`), scheduler de Laravel, Yajra DataTables, Select2, Toastr,
`AppFecha`

**Storage**: MySQL. Tablas nuevas `seguimientos`, `seguimientos_configuracion`, `productos_recambio`,
`recambio_clientes`; 3 columnas en `clientes`; 2 permisos. Ver [data-model.md](data-model.md)

**Testing**: PHPUnit Feature/Unit (SQLite en memoria) con `Http::fake()` y `Carbon::setTestNow()`;
validación manual local enviando sólo al número del usuario. Los tests en SQLite **no** garantizan
MySQL estricto (memoria del proyecto): la pantalla se valida en navegador contra MySQL

**Target Platform**: VPS Linux (cron `schedule:run` cada minuto ya configurado), XAMPP local

**Project Type**: Web app monolítica Laravel + Blade

**Performance Goals**: corrida del comando < 5 s sin envíos; cada envío < 10 s (como spec 117); salida
dentro de los 15 min de la hora (SC-002) — el comando corre cada minuto

**Constraints**: a lo sumo un envío por seguimiento (reclamo atómico + índice único); sin reintento
automático; ventana horaria y tope diario en hora de Argentina; no barrer el histórico (regla y
recambio sólo hacia adelante salvo acción explícita); **no probar contra clientes reales** (la línea
de producción hoy es de prueba de BL Studio); sin `logs_auditoria` para este módulo

**Scale/Scope**: 4 tablas, ~8 clases nuevas en `app/Services/Seguimientos`, 1 comando, 3
controladores, 1 pantalla con 3 pestañas, 1 modal compartido de programación, cambios chicos en
`EnviadorDocumentos`, `ProcesadorWebhook`, `UsoPlantilla`, `DatoPlantilla`, vistas de presupuesto y
sidebar

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principio | Cumple | Nota |
|---|---|---|
| I. Docs de dominio como fuente de verdad | ✅ | Leídos §3.1 (Presupuestos: estados, "Crear Venta", menú de fila), §5.4 (WhatsApp), §7 (requerimiento del 08/12/2026) y `modelo_datos.md` §5 (`presupuestos`, `ventas`) y §8.ter (`wa_*`). Antes de `tasks` se agrega §5.5 (Seguimientos) a la doc principal, se actualiza §5.4 (las dos decisiones revisadas) y §7, y se agrega §8.quater al modelo. |
| II. Spec-driven | ✅ | Cadena completa specify→analyze. |
| III. Corrección fiscal | ✅ N/A | No toca comprobantes, CAE ni numeración. Usa el PDF de presupuesto existente (no fiscal). |
| IV. Testing donde hay dinero | ✅ | Cada mensaje cuesta (Marketing) y es irreversible: tests obligatorios de no-duplicación, cancelación previa al envío, ventana/tope, "sólo hacia adelante" y payload exacto. |
| V. Convenciones Laravel + español | ✅ | Tablas y clases en español; modelos en `App\Models\Seguimientos`, servicios en `App\Services\Seguimientos`, enums en `App\Enums\Seguimientos`. |

Reglas de diseño de `CLAUDE.md`: tablas DataTables server-side con stateSave, colvis y colReorder
(`fixedColumnsLeft` para acciones; sin referencias por índice); modales + AJAX sin recargar; Toastr;
Select2 para cliente/producto con `ajax` y `dropdownParent`; fechas con `data-fecha-ar` y `AppFecha`
(la fecha-hora del botón: fecha `data-fecha-ar` + hora `type="time"`); el PDF de vista previa, si se
ofrece, con `window.AppPdf.abrir`.

**Divergencia deliberada**: Contagram no tiene seguimientos por WhatsApp; diseño propio documentado en
§5.5. Revisa dos decisiones de la spec 117 (masivo automático y categoría Marketing), documentadas en
§5.4.

**Resultado**: PASA.

## Project Structure

### Documentation (this feature)

```text
specs/118-seguimientos-whatsapp/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/endpoints-crm.md
├── checklists/
└── tasks.md
```

### Source Code (repository root)

```text
app/
├── Console/Commands/ProcesarSeguimientos.php            # seguimientos:procesar
├── Enums/Seguimientos/{TipoSeguimiento,EstadoSeguimiento,OrigenSeguimiento,MotivoSeguimiento}.php
├── Enums/Whatsapp/{UsoPlantilla,DatoPlantilla}.php       # + 2 usos, + 3 datos, categoriaSugerida()
├── Http/Controllers/Seguimientos/
│   ├── SeguimientoController.php                        # index, data, kpis, acciones
│   ├── SeguimientoPresupuestoController.php             # contexto + programar
│   ├── RecambioController.php                           # productos e integrantes (Admin)
│   └── SeguimientoConfiguracionController.php           # configuración (Admin)
├── Models/Seguimientos/{Seguimiento,SeguimientoConfiguracion,ProductoRecambio,RecambioCliente}.php
├── Observers/PresupuestoSeguimientoObserver.php         # cancelación inmediata (R1)
└── Services/Seguimientos/
    ├── ProgramadorSeguimientos.php                      # programar/reprogramar/cancelar/reintentar (clave_programado)
    ├── ReconciliadorRegla.php                           # R7
    ├── ReconciliadorRecambio.php                        # R8 (+ incluir anteriores)
    ├── VerificadorVigencia.php                          # FR-003: motivo sigue vigente
    ├── VentanaEnvio.php                                 # ventana horaria + tope diario (R6)
    ├── EnviadorSeguimientos.php                         # reclamo atómico + EnviadorDocumentos
    ├── RespuestasSeguimiento.php                        # R9 (llamado desde ProcesadorWebhook)
    └── Enviables/{SeguimientoPresupuestoEnviable,RecordatorioRecambioEnviable}.php
app/Services/Whatsapp/{EnviadorDocumentos,ProcesadorWebhook,PlantillasSugeridas}.php   # cambios chicos
database/migrations/2026_12_08_*                         # 4 tablas + columnas clientes
database/seeders/PermisoSeeder.php                       # seguimientos.ver/gestionar
bootstrap/app.php                                        # schedule everyMinute withoutOverlapping
resources/views/seguimientos/{index,_tab_seguimientos,_tab_recambio,_tab_configuracion,_modal_programar,_modales}.blade.php
resources/views/presupuestos/{_row_actions,documento}.blade.php
resources/views/elements/sidebar.blade.php
resources/js/{seguimientos.js,seguimiento-programar.js}  # + entradas en vite.config.js / config/dz.php
routes/web.php
tests/Unit/Seguimientos/{VentanaEnvioTest,VerificadorVigenciaTest}.php
tests/Feature/Seguimientos/{ProgramarPresupuestoTest,ProcesarSeguimientosTest,ReglaPresupuestosTest,RecambioTest,PantallaSeguimientosTest,WebhookSeguimientosTest}.php
```

**Structure Decision**: módulo propio `Seguimientos` (modelos, servicios, enums, controladores) que
depende de `App\Services\Whatsapp` sólo a través de `EnviadorDocumentos` y los adaptadores
`DocumentoEnviable`, igual que Venta/Presupuesto en la spec 117. La integración de WhatsApp no conoce
a Seguimientos salvo por el gancho de `ProcesadorWebhook` hacia `RespuestasSeguimiento` y el manejo de
131050/131049.

## Complexity Tracking

| Decisión | Why Needed | Simpler Alternative Rejected Because |
|---|---|---|
| Reconciliación periódica en vez de observers por documento | Las ventas nacen por 4 caminos y los ítems se guardan después del `created`; bajas por soft delete | Observers por camino: frágiles y sin red de seguridad si un camino se olvida |
| `clave_programado` única nullable | Garantizar "uno programado" con botón y regla concurrentes | Chequeo sólo en código: carrera real entre el comando y el usuario |
| Estado `enviando` + reclamo atómico | A lo sumo un envío con comando + "Enviar ahora" en paralelo | Sólo `withoutOverlapping`: no cubre la acción manual |
