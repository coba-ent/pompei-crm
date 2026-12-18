# Implementation Plan: Bot ML — modo automático general

**Branch**: `132-modo-automatico-bot-ml` | **Date**: 2026-12-18 | **Spec**: [spec.md](spec.md)

## Summary

El encendido del bot pasa a ser un modo único (Apagado / Sugerencias / Automático). Con Automático, las
sugerencias de "lo que sale solo" (casos post-venta automáticos, preguntas con respuesta encontrada, factura
aprobada después) se mandan solas apenas el bot las tiene listas, después de revisar todo de nuevo; la respuesta
fuera de horario (131) pierde su interruptor y sale sólo con este modo. La pantalla muestra la lista de lo que sale
solo y pide confirmación con el último informe guardado. Ver [research.md](research.md).

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JS con jQuery (Vite).

**Primary Dependencies**: las del bot (specs 125–131): `SugeridorMercadoLibre`, `SugerenciasDeFactura`,
`EnvioRespuestaMercadoLibre`, `RespuestaFueraHorario`, `InformeSugerencias`, `JuezSugerencias`, cola de Laravel.

**Storage**: MariaDB (producción) / SQLite (tests). Columnas nuevas en `ml_bot_configuracion` y `ml_sugerencias`
([data-model.md](data-model.md)).

**Testing**: PHPUnit con Mercado Libre y la IA simulados (`IaFalsa`, `Http::fake`, `preventStrayRequests`).

**Target Platform**: VPS de producción (cola `contagram-queue`, scheduler).

**Project Type**: web (Laravel + Blade NexaDash).

**Performance Goals**: SC-003 — el envío sale en segundos después de la sugerencia (sin demora extra).

**Constraints**: nunca enviar en modo Sugerencias/Apagado; textos de compradores fuera de los logs; tope 100/día.

**Scale/Scope**: ~40 conversaciones por día.

## Constitution Check

- **I. Documentación**: `documentacion_principal_crm.md` (entrada de la spec 132, cambio del plan "caso por caso"
  de la 126 y de la 131) y `modelo_datos.md` §15 en este mismo cambio. ✅
- **II. Spec-driven**: cadena completa; implementar es un paso aparte. ✅
- **III. Fiscal**: manda facturas ya emitidas como adjunto (spec 127); no emite ni modifica comprobantes. ✅
- **IV. Testing**: envío público sin intervención humana: un test por cada exclusión de FR-003 y US3, de una sola
  vez por sugerencia y de que con Sugerencias/Apagado no sale nada. ✅
- **V. Laravel + español**. ✅
- **Diseño (CLAUDE.md)**: modal de Bootstrap para confirmar, AJAX con Toastr, sin recargar; nada de toasts ni
  campanita por lo que el bot manda solo. ✅
- **Fidelidad a Contagram**: sin informe relevado; diseño propio. ✅

Revisado después del diseño: sin violaciones. Reemplazar el plan "caso por caso" lo pidió el usuario.

## Project Structure

### Documentation (this feature)

```text
specs/132-modo-automatico-bot-ml/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/modo-automatico.md
├── checklists/requirements.md
├── checklists/automatico.md
└── tasks.md
```

### Source Code (repository root)

```text
database/migrations/2026_12_19_000001_modo_automatico_bot_ml.php     (nueva)
config/bot_mensajeria.php                                            (bloque automatico: tope_por_dia 100)
app/Models/Integraciones/MercadoLibreBotConfiguracion.php            (modo(), automatico(), ultimo_informe)
app/Models/Integraciones/MercadoLibreSugerencia.php                  (columnas automatica*, constantes)
app/Services/MercadoLibre/Bot/Automatico/RespuestaAutomatica.php     (nueva: saleSola, programar, resolver, lista)
app/Jobs/EnviarRespuestaAutomatica.php                               (nuevo)
app/Services/MercadoLibre/Bot/SugeridorMercadoLibre.php              (programar en guardar y evaluarPregunta)
app/Services/MercadoLibre/Bot/SugerenciasDeFactura.php               (programar la factura posterior)
app/Services/MercadoLibre/Bot/FueraHorario/RespuestaFueraHorario.php (automatico() en vez de fuera_horario_activa)
app/Services/MercadoLibre/Bot/InformeSugerencias.php                 (clave automaticas, resumen del criterio)
app/Console/Commands/BotInforme.php                                  (línea por caso + guardar el resumen)
bootstrap/app.php                                                    (informe diario 6:30)
app/Http/Requests/... GuardarConfiguracionBotMercadoLibreRequest     (modo en vez de activo)
app/Http/Requests/Mensajeria/GuardarFueraHorarioBotRequest.php       (sin activa)
app/Http/Controllers/Integraciones/MercadoLibreBotConfiguracionController.php
resources/views/configuracion/mercadolibre/bot.blade.php             (selector, lista, modal, tarjeta 131 sin switch)
resources/js/configuracion-bot-fuera-horario.js                      (sin activa)
resources/js/mensajeria.js                                           (etiqueta "Respuesta automática del bot")
tests/Feature/Bot/Automatico/*.php                                   (nuevos)
tests/Feature/Bot/FueraHorario/*.php, tests/Feature/MercadoLibreBotConfiguracionTest.php, BotInformeTest.php
```

**Structure Decision**: módulo `Bot/Automatico` junto a `Bot/FueraHorario`, mismo patrón programar/resolver.

## Complexity Tracking

Sin violaciones que justificar.
