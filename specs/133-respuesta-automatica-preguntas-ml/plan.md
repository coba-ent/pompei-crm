# Implementation Plan: Bot ML — respuesta automática de preguntas

**Branch**: `133-respuesta-automatica-preguntas-ml` | **Date**: 2026-12-18 | **Spec**: [spec.md](spec.md)

## Summary

Interruptor propio "Responder solas las preguntas" en la configuración del bot. Prendido (y con el bot
encendido), cada pregunta en la que el bot encontró la respuesta se manda sola apenas está lista, después de
volver a comprobar todo y de que Mercado Libre la informe sin responder. La 131 queda igual. Pantalla con modal de
confirmación que muestra el último informe guardado; informe diario con juez. Ver [research.md](research.md).
Reutiliza el diseño de la spec 132 descartada (commit 91a71d87), acotado a preguntas.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JS con jQuery (Vite).

**Primary Dependencies**: `SugeridorMercadoLibre::evaluarPregunta`, `EnvioRespuestaMercadoLibre`,
`ClienteMercadoLibre`, `InformeSugerencias`, `JuezSugerencias`, `BotInforme`, cola de Laravel.

**Storage**: MariaDB / SQLite (tests). Columnas nuevas en `ml_bot_configuracion` y `ml_sugerencias`
([data-model.md](data-model.md)).

**Testing**: PHPUnit con `IaFalsa`, `Http::fake`, `preventStrayRequests`, `Carbon::setTestNow` (avanzar el reloj
entre mensajes del mismo hilo).

**Target Platform**: VPS (cola `contagram-queue`, scheduler).

**Project Type**: web (Laravel + Blade NexaDash).

**Performance Goals**: SC-003 — sale en segundos después de la sugerencia.

**Constraints**: nunca con el interruptor apagado; una sola respuesta por pregunta; textos de compradores fuera de
los logs; tope 100/día.

**Scale/Scope**: decenas de preguntas por día.

## Constitution Check

- **I. Documentación**: entrada de la spec 133 en `documentacion_principal_crm.md` (y nota de que la 132 se
  descartó), `modelo_datos.md` §15, en este cambio. ✅
- **II. Spec-driven**: cadena completa; implementar es aparte. ✅
- **III. Fiscal**: no toca comprobantes. ✅
- **IV. Testing**: envío público sin intervención humana → un test por cada exclusión de FR-003/US3, de una sola
  vez por sugerencia, y de convivencia con la 131. ✅
- **V. Laravel + español**. ✅
- **Diseño (CLAUDE.md)**: switch + modal de Bootstrap + AJAX + Toastr, sin recargar; nada de campanita/toasts
  por lo que el bot manda solo. ✅
- **Fidelidad a Contagram**: sin informe relevado; diseño propio. ✅

Revisado después del diseño: sin violaciones.

## Project Structure

### Documentation (this feature)

```text
specs/133-respuesta-automatica-preguntas-ml/
├── spec.md, plan.md, research.md, data-model.md, quickstart.md
├── contracts/preguntas-automaticas.md
├── checklists/requirements.md, checklists/automatico.md
└── tasks.md
```

### Source Code (repository root)

```text
database/migrations/2026_12_19_000001_respuesta_automatica_preguntas_ml.php   (nueva)
config/bot_mensajeria.php                                     (preguntas.automaticas.tope_por_dia = 100)
app/Models/Integraciones/MercadoLibreBotConfiguracion.php     (preguntasAutomaticas(), ultimo_informe)
app/Models/Integraciones/MercadoLibreSugerencia.php           (columnas automatica*, constantes AUTO_*)
app/Services/MercadoLibre/Bot/Automatico/RespuestaAutomaticaPreguntas.php  (nueva)
app/Jobs/EnviarRespuestaAutomatica.php                        (nuevo)
app/Services/MercadoLibre/Bot/SugeridorMercadoLibre.php       (programar en evaluarPregunta)
app/Services/MercadoLibre/Bot/InformeSugerencias.php          (automaticas + resumenPreguntas)
app/Console/Commands/BotInforme.php                           (línea + guardar resultado)
bootstrap/app.php                                             (informe diario 06:30)
app/Http/Requests/Mensajeria/GuardarPreguntasAutomaticasRequest.php (nueva)
app/Http/Controllers/Integraciones/MercadoLibreBotConfiguracionController.php (index + guardarPreguntasAutomaticas)
routes/web.php                                                (PUT bot/preguntas-automaticas)
resources/views/configuracion/mercadolibre/bot.blade.php      (switch, modal, alerta de arriba)
resources/js/mensajeria.js                                    (etiqueta "Respuesta automática del bot")
tests/Feature/Bot/Automatico/*.php                            (nuevos)
tests/Feature/MercadoLibreBotConfiguracionTest.php, tests/Feature/Bot/BotInformeTest.php
```

**Structure Decision**: módulo `Bot/Automatico` junto a `Bot/FueraHorario`, patrón programar/resolver.

## Complexity Tracking

Sin violaciones que justificar.
