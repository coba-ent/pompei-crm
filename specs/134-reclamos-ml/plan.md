# Implementation Plan: Reclamos de Mercado Libre

**Branch**: `134-reclamos-ml` | **Date**: 2026-12-28 | **Spec**: [spec.md](spec.md)

## Summary

Los reclamos de Mercado Libre pasan a ser una entidad propia (`ml_reclamos` + `ml_reclamo_mensajes`), sincronizada
por una consulta periódica cada 10 minutos (más relectura al abrir la ficha). Un ícono propio en la barra superior
cuenta los reclamos que esperan a Pompei, ordenados por urgencia. Una ficha reutilizable (bandeja, `?reclamo=`, modal de
la pantalla Reclamos) muestra el reclamo, sus mensajes y adjuntos, y permite contestar al comprador o al mediador con
adjuntos o la factura. Pantalla Reclamos con DataTable y marca en la venta. Sin acciones que muevan plata; el bot
afuera. Detalle técnico en [research.md](research.md), [data-model.md](data-model.md) y [contracts/](contracts/).

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JS (jQuery) sobre NexaDash, Vite.

**Primary Dependencies**: `ClienteMercadoLibre` (token, reintentos, log, kill-switch), `GeneradorPdf` +
`FacturasDeLaCompra` (spec 127), `AuditoriaService`, DataTables server-side (yajra), Select2, Toastr, `AppFecha`.

**Storage**: MySQL/MariaDB — 2 tablas nuevas; claves `reclamo:` en `notificaciones_leidas`.

**Testing**: PHPUnit Feature con `Http::fake` (un solo fake por test, propiedades mutables) y SQLite en memoria.

**Target Platform**: VPS de producción (cron `schedule:run` cada minuto, cola `database`).

**Project Type**: web (monolito Laravel + Blade).

**Performance Goals**: alerta en ≤ 10 min (SC-001); abrir la ficha sin esperar a Mercado Libre (relectura aparte).

**Constraints**: nunca enviar sin acción de una persona; respetar `modo_solo_lectura`; nada de pruebas contra reclamos
reales; toasts sólo para acciones propias; fechas en hora argentina.

**Scale/Scope**: ~25 reclamos/mes (2 abiertos al 28/12/2026; ~75 cerrados en 90 días).

## Constitution Check

| Principio | Estado |
|---|---|
| I. Docs como fuente de verdad | ✅ Análisis previo en doc §7.aa; antes de `tasks` se actualizan `documentacion_principal_crm.md` (sección de la spec 134) y `modelo_datos.md` (2 tablas). |
| II. Spec-driven | ✅ Cadena completa. |
| III. Fiscal (ARCA) | ✅ No emite ni modifica comprobantes: sólo adjunta el PDF de una factura ya aprobada. |
| IV. Testing donde hay dinero | ✅ No mueve dinero ni stock (FR-024). Igual se testean: regla "espera a Pompei", sincronización (alta, cambio, cierre, error de ML), respuesta (destinatario, adjuntos, rechazos, modo sólo lectura, doble envío) y alerta. |
| V. Laravel + español | ✅ Tablas/modelos/rutas en español; servicios bajo `App\Services\MercadoLibre\Reclamos`. |

Post-diseño: sin violaciones; no hace falta Complexity Tracking.

## Project Structure

### Documentation (this feature)

```text
specs/134-reclamos-ml/
├── spec.md · plan.md · research.md · data-model.md · quickstart.md
├── contracts/endpoints-crm.md · contracts/mercadolibre-claims-api.md
├── checklists/requirements.md · checklists/reclamos.md
└── tasks.md
```

### Source Code

```text
database/migrations/2026_12_28_000002_reclamos_ml.php
app/Models/Integraciones/MercadoLibreReclamo.php
app/Models/Integraciones/MercadoLibreReclamoMensaje.php
app/Services/MercadoLibre/Reclamos/
├── SincronizadorReclamos.php      # buscar, guardar, detalles, mensajes, cierre, vínculos (R1–R4)
├── ReglaEsperaAPompei.php         # R4: espera_a_pompei + orden de urgencia
├── RespuestaReclamo.php           # R5/R6: validar, candado, subir adjuntos, enviar, releer, auditar
├── AlertaReclamos.php             # R7: cantidad, items, vistos, limpieza de claves reclamo:
└── FichaReclamo.php               # arma el JSON de la ficha (textos legibles, adjuntos, factura)
app/Console/Commands/SincronizarReclamosMercadoLibre.php   # mercadolibre:sincronizar-reclamos [--inicial]
app/Http/Controllers/Mensajeria/ReclamoController.php
app/Http/Requests/Mensajeria/ResponderReclamoRequest.php
bootstrap/app.php                  # schedule cada 10 min
routes/web.php                     # rutas de contracts/endpoints-crm.md
app/Support/Monitoreo/Alertas.php  # excluir prefijo reclamo: de la limpieza
app/Services/MercadoLibre/Bot/FacturasDeLaCompra.php       # paraVenta()
app/Models/Integraciones/MercadoLibreOrden.php · MercadoLibreConversacion.php  # relaciones inversas
app/Http/Controllers/Mensajeria/ConversacionController.php # show: reclamo_id
resources/js/reclamo-ficha.js      # componente de la ficha (R8)
resources/js/reclamos-topbar.js    # ícono de la barra (R7)
resources/js/reclamos.js           # pantalla Reclamos
resources/js/mensajeria.js         # monta la ficha en la conversación y con ?reclamo=
resources/views/mensajeria/reclamos.blade.php · resources/views/mensajeria/partials/reclamo-ficha.blade.php
resources/views/elements/header.blade.php · sidebar.blade.php · layouts/default.blade.php
resources/views/ventas/detalle.blade.php
config/dz.php · vite.config.js
tests/Feature/Reclamos/{SincronizarReclamosTest, EsperaAPompeiTest, AlertaReclamosTest, FichaReclamoTest, ResponderReclamoTest, PantallaReclamosTest}.php
```

**Structure Decision**: monolito Laravel existente; servicios agrupados en `Services/MercadoLibre/Reclamos` como los de
`Mensajeria`.

## Fases de implementación

1. **Base**: migración, modelos, relaciones, `ReglaEsperaAPompei`.
2. **US4 Sincronización**: `SincronizadorReclamos`, comando, schedule, carga inicial.
3. **US1 Alerta**: `AlertaReclamos`, endpoints, ícono y JS de la barra, ajuste de `Alertas`.
4. **US2 Ficha y respuesta**: `FichaReclamo`, `RespuestaReclamo`, controller, `reclamo-ficha.js`, integración en la
   bandeja (`reclamo_id`, `?reclamo=`), descarga de adjuntos, factura.
5. **US3 Pantalla y venta**: DataTable, menú, insignia en la venta.
6. **Cierre**: docs, prueba en navegador local con datos sembrados, deploy con `--inicial`.

## Riesgos

- **Permiso de escritura no confirmado del todo** (R6): se maneja el 403 con un mensaje claro.
- **Formato de `available_actions` / `action_responsible`** puede variar (`seller` vs `respondent`): la regla acepta
  ambos y hay test.
- **Limpieza de marcas de Monitoreo** borraría los "vistos" de reclamos si no se excluye el prefijo (test específico).
- **Ruta `reclamos` vs `{conversacion}`**: declarar antes y con `whereNumber` en `{conversacion}` donde haga falta.
