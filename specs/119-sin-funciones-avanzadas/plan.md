# Implementation Plan: Quitar "Funciones Avanzadas"

**Branch**: `119-sin-funciones-avanzadas` | **Date**: 2026-12-09 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `specs/119-sin-funciones-avanzadas/spec.md`

## Summary

Se elimina el mecanismo `funciones_avanzadas` (tabla, modelo `FuncionAvanzada`, seeder, controlador,
rutas, vistas, JS, middleware `funcion:*`, permiso `configuracion.funciones`) y cada uno de sus usos se
reemplaza por la condición real que corresponde:

| Uso actual | Reemplazo |
|---|---|
| `facturacion_electronica` (Venta, NC/ND modelo y controlador, Compra) | `FacturacionElectronica::habilitada()` = hay certificado fiscal activo (memo por request). En Compra: se quita la condición. |
| `mercadolibre` (ClienteMercadoLibre, 5 sincronizadores, ConversorOrdenAVenta, sidebar, pestaña) | Se quita el guard: ya existen después los chequeos de cuenta conectada y modo sólo lectura. Sidebar/pestaña siempre visibles. |
| `tiendanube` (ClienteTiendanubeRest, 3 sincronizadores, ConversorOrdenAVenta, sidebar, pestaña) | Ídem: ya existen `estaCompleta()`/no caída y modo sólo lectura. |
| `whatsapp` (layout, sidebar, vistas de venta/presupuesto, `WhatsappEnvioController`, `ProcesarSeguimientos`, middleware de rutas) | `WhatsappConfiguracion::configuradaEnRequest()` (credenciales cargadas, memo por request) y middleware nuevo `whatsapp.configurada` (404 si no). |
| `depositos` (sólo pestaña) | Pestaña siempre visible. |
| `mercadolibre_bot` (código comentado del webhook + 2 tests) | Columna nueva `ml_bot_configuracion.activo` (default false) editable en la pantalla del bot. |
| `abonos`, `retenciones` | Nada que reemplazar (ningún código las consulta). |
| `ia`, `reportes_email`, `lector_codigo_barras` | Nada que reemplazar; desaparecen con la tabla. |

Una sola migración nueva: agrega `ml_bot_configuracion.activo` copiando el valor de la fila
`mercadolibre_bot`, informa las funciones construidas que estaban apagadas, borra el permiso
`configuracion.funciones` (los pivotes caen por `cascadeOnDelete`) y elimina la tabla. `down()` la
recrea con las funciones construidas activas.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12

**Primary Dependencies**: Eloquent, Blade (NexaDash), jQuery/Bootstrap 5, Vite

**Storage**: MySQL (producción), SQLite en memoria (tests)

**Testing**: PHPUnit (`php artisan test`)

**Target Platform**: VPS Linux (producción) + XAMPP local

**Project Type**: aplicación web monolítica (Laravel + Blade)

**Performance Goals**: no agregar consultas por fila: las dos condiciones nuevas (certificado activo,
WhatsApp configurada) se memorizan por request, igual que hacía `FuncionAvanzada::activaEnRequest()`.

**Constraints**: cero cambio de comportamiento en producción (todo lo construido está activo allí);
migración reversible; no tocar el webhook de ML (sigue desconectado).

**Scale/Scope**: ~30 archivos de `app/`/`resources/`/`routes/`/`config/`, 1 migración, ~89 archivos de
test que hoy activan funciones en su `setUp` (limpieza mecánica).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principio | Evaluación |
|---|---|
| I. Documentación como fuente de verdad | ✅ Se reescribe §5.1 de `documentacion_principal_crm.md`, se corrigen §3.4 (Abonos), §5, §5.2/§5.3/§5.4/§5.5/§6.5 donde mencionan el switch, y `modelo_datos.md` (tabla eliminada, columna nueva del bot). Antes de `tasks`. |
| II. Spec-driven | ✅ Esta spec. |
| III. Corrección fiscal (ARCA) | ✅ El envío a ARCA sigue exigiendo certificado; la condición pasa de un switch a "certificado activo", que es más estricta respecto de lo que realmente hace falta para emitir. No cambia CAE, numeración ni tipos. |
| IV. Testing donde hay dinero/impacto fiscal | ✅ Tests de "Enviar a ARCA" con/sin certificado (venta y NC) y del registro de CAE del proveedor en Compra. |
| V. Convenciones Laravel + español | ✅ Nombres en español (`FacturacionElectronica::habilitada`, `configuradaEnRequest`, `whatsapp.configurada`). |
| Reglas de UI (CLAUDE.md) | ✅ El interruptor del bot se guarda por AJAX con toast, sin recarga (mismo formulario existente). |

**Divergencia de Contagram**: eliminar una pantalla relevada contradice el principio rector de
fidelidad estructural; queda justificada por decisión explícita del usuario y documentada en §5.1
(Complexity Tracking).

## Project Structure

### Documentation (this feature)

```text
specs/119-sin-funciones-avanzadas/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   └── condiciones-y-rutas.md
├── checklists/
│   ├── requirements.md
│   └── remocion.md
└── tasks.md
```

### Source Code (repository root)

```text
app/
├── Support/FacturacionElectronica.php                 # NUEVO: habilitada() memo por request
├── Http/Middleware/RequiereWhatsappConfigurada.php    # NUEVO (reemplaza RequiereFuncionAvanzada)
├── Models/Integraciones/WhatsappConfiguracion.php     # + configuradaEnRequest()
├── Models/Integraciones/MercadoLibreBotConfiguracion.php  # + activo
├── Models/{Venta,NotaCreditoDebito}.php               # condición ARCA
├── Http/Controllers/{CompraController,NotaCreditoDebitoController}.php
├── Http/Controllers/Configuracion/ConfiguracionController.php
├── Http/Controllers/Integraciones/{WhatsappEnvioController,MercadoLibreBotConfiguracionController,MercadoLibreMensajeriaWebhookController}.php
├── Http/Requests/Mensajeria/GuardarConfiguracionBotMercadoLibreRequest.php
├── Console/Commands/{ProcesarSeguimientos,Sincronizar*}.php   # condición / comentarios
├── Services/MercadoLibre/{ClienteMercadoLibre,Sincronizador*,ConversorOrdenAVenta}.php
└── Services/Tiendanube/{ClienteTiendanubeRest,Sincronizador*,ConversorOrdenAVenta}.php
ELIMINADOS: Models/FuncionAvanzada.php, Controllers/Configuracion/FuncionAvanzadaController.php,
            Middleware/RequiereFuncionAvanzada.php, database/seeders/FuncionAvanzadaSeeder.php
bootstrap/app.php                      # alias funcion → whatsapp.configurada
routes/web.php                         # sin configuracion.funciones.*; seguimientos con whatsapp.configurada
config/dz.php                          # sin pagelevel configuracion-funciones-avanzadas
database/migrations/2026_12_09_000001_eliminar_funciones_avanzadas.php   # NUEVA
database/seeders/{DatabaseSeeder,PermisoSeeder}.php
resources/views/configuracion/index.blade.php           # sin pestaña ni d-none
resources/views/configuracion/mercadolibre/bot.blade.php  # interruptor "Bot activo"
resources/views/elements/sidebar.blade.php, layouts/default.blade.php,
resources/views/{ventas,presupuestos}/…                 # condición WhatsApp
resources/js/configuracion-tabs.js                      # sin lógica de mostrar/ocultar
resources/js/configuracion-roles.js                     # texto del módulo Configuración
ELIMINADOS: resources/views/configuracion/funciones.blade.php, configuracion/funciones/_tab.blade.php,
            configuracion/_modal_confirmar_desactivar_ml.blade.php, resources/js/funciones-avanzadas.js
tests/ …                                               # limpieza + tests nuevos
```

**Structure Decision**: monolito Laravel existente; no se crean módulos nuevos, sólo dos helpers
pequeños (`FacturacionElectronica`, middleware de WhatsApp).

## Complexity Tracking

| Violation | Why Needed | Simpler Alternative Rejected Because |
|---|---|---|
| Se elimina una pantalla calcada de Contagram (principio rector) | Decisión explícita del usuario (09/12/2026): sistema a medida, todo habilitado siempre | Dejar la pantalla con los switches bloqueados en "Sí" mantiene un front inútil, que es justo lo que el usuario pidió quitar |
