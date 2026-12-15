# Implementation Plan: Bot ML — sugerencias en producción

**Branch**: `126-bot-ml-sugerencias` | **Date**: 2026-12-15 | **Spec**: [spec.md](spec.md)

## Summary

Conectar el motor de la spec 125 a la bandeja de la spec 124: cuando un comprador termina de escribir, un
trabajo en cola arma el contexto real, decide y guarda la sugerencia; la bandeja la muestra y una persona la
envía. Los pedidos que obligan a hacer algo quedan como gestiones visibles en la bandeja y en la venta. Se
registra el resultado de cada sugerencia y un comando lo resume. Reemplaza la IA de texto libre de la spec
033.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JavaScript con jQuery y DataTables

**Primary Dependencies**: motor `App\Services\MercadoLibre\Bot` (spec 125), bandeja (spec 124), cola de
Laravel. Se quita `openai-php/client`.

**Storage**: MySQL. Amplía `ml_sugerencias`, agrega `ml_gestiones`.

**Testing**: PHPUnit sobre SQLite con `Http::fake`; validación en navegador contra MySQL local.

**Target Platform**: VPS con worker de cola activo

**Project Type**: web (monolito Laravel)

**Performance Goals**: sugerencia visible en menos de 2 min (60 s de espera + IA + polling de 5 s); el webhook
no espera al bot.

**Constraints**: cero envíos automáticos; 350 caracteres; tope de USD 0,50 por día; sin datos de compradores en
logs ni en el repo.

**Scale/Scope**: unas 5 conversaciones post-venta por día.

## Constitution Check

- **I. Documentación de dominio**: `documentacion_principal_crm.md` §6.5, `modelo_datos.md` §15 y
  `docs/bot_mensajeria_ml/` se actualizan en este mismo cambio. ✅
- **II. Spec-driven**: cadena completa; implementar es un paso aparte. ✅
- **III. Fiscal (ARCA)**: la gestión "Factura pedida" es un aviso: no emite ni modifica comprobantes. ✅
- **IV. Testing**: no hay dinero, pero hay mensajes a clientes reales: tests de no-envío, contexto, gestiones,
  asociación y medición. ✅
- **V. Laravel + español**: FormRequests, permisos existentes, nombres en español, sin `empresa_id`. ✅
- **Reglas de diseño (CLAUDE.md)**: AJAX sin recarga, Toastr, sin selects de datos dinámicos. La lista de la
  bandeja es un chat, excepción ya documentada a las reglas de tablas; el filtro nuevo es un interruptor. ✅
- **Fidelidad a Contagram**: sin informe relevado para este módulo; diseño propio (regla vigente desde
  19/09/2026). ✅

Revisado después del diseño: sin violaciones.

## Project Structure

### Documentation (this feature)

```text
specs/126-bot-ml-sugerencias/
├── spec.md · plan.md · research.md · data-model.md · quickstart.md · tasks.md
├── contracts/  bandeja-bot.md · informe.md
└── checklists/ requirements.md · sugerencias.md
```

### Source Code (repository root)

```text
database/migrations/2026_12_15_00000{1,2}_*.php        # amplía ml_sugerencias · crea ml_gestiones
config/bot_mensajeria.php                              # espera, tope diario, criterio, gestiones
app/Services/MercadoLibre/Bot/
├── ArmadorDeTandas.php            # se muda desde Laboratorio/
├── CatalogoCasos.php              # valida gestion y largo máximo
├── ContextoReal.php               # conversación → Tanda + ContextoTanda + estado del envío (R3)
├── SugeridorMercadoLibre.php      # motor → guardar, completar {estado_envio}, reemplazar, gestión
├── GestionesMercadoLibre.php      # abrir/agregar, resolver, reabrir, descartar, cruce con ventas
└── InformeSugerencias.php         # resultado por sugerencia y criterio (R10)
app/Jobs/EvaluarTandaMercadoLibre.php                  # reemplaza GenerarSugerenciaMercadoLibre
app/Console/Commands/BotInforme.php
app/Models/Integraciones/MercadoLibreGestion.php       # + MercadoLibreSugerencia, MercadoLibreConversacion
app/Http/Controllers/Integraciones/MercadoLibre{MensajeriaWebhook,BotConfiguracion}Controller.php
app/Http/Controllers/Mensajeria/{Conversacion,Sugerencia,Gestion}Controller.php
app/Http/Controllers/VentaController.php               # ícono en el listado, aviso en el detalle
app/Services/MercadoLibre/Mensajeria/{ContextoConversacion,EnvioRespuestaMercadoLibre}.php
resources/views/{mensajeria/index,configuracion/mercadolibre/bot,ventas/detalle}.blade.php
resources/js/mensajeria.js
routes/web.php
tests/Feature/Bot/ · tests/Feature/Mensajeria/
```

**Structure Decision**: el módulo del bot sigue aislado en `App\Services\MercadoLibre\Bot`; controladores y
trabajo sólo llaman a esos servicios. El motor no cambia: el paso 5 va a reutilizar `SugeridorMercadoLibre`
agregando el envío.

## Complexity Tracking

Sin violaciones de la constitución.
