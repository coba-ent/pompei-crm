# Implementation Plan: Bot ML — respuesta encontrada para preguntas

**Branch**: `128-sugerencias-preguntas-ml` | **Date**: 2026-12-15 | **Spec**: [spec.md](spec.md)

## Summary

Una pregunta nueva sigue el mismo camino que un mensaje post-venta (cola, un minuto, sugerencia en la bandeja), pero
la decide otra pieza: junta fuentes reales, la IA redacta citándolas y el código comprueba antes de mostrar.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JavaScript con jQuery

**Primary Dependencies**: `App\Services\MercadoLibre\Bot`, `ClienteMercadoLibre`, cola de Laravel, OpenRouter. Sin
paquetes nuevos.

**Storage**: MySQL; una columna nueva.

**Testing**: PHPUnit con SQLite y `Http::fake`; examen con preguntas reales; navegador contra MySQL local.

**Target Platform**: VPS con cola activa

**Project Type**: web (monolito Laravel)

**Performance Goals**: menos de 2 minutos. El trabajo tiene 80 s: 3 lecturas más la IA (30 s). Si no alcanza, queda
en error con Reintentar, como hoy.

**Constraints**: cero envíos; sin datos internos ni personales hacia la IA; tope diario compartido.

**Scale/Scope**: unas 3 preguntas por día.

## Constitution Check

- **I. Documentación**: documento principal, modelo de datos §15 y `docs/bot_mensajeria_ml/` en el mismo cambio. ✅
- **II. Spec-driven**: cadena completa; implementar es un paso aparte. ✅
- **III. Fiscal**: no toca comprobantes. ✅
- **IV. Testing**: texto público con precio y stock: tests de la comprobación, de privacidad y de no-envío. ✅
- **V. Laravel + español**. ✅
- **Diseño (CLAUDE.md)**: AJAX sin recarga, Toastr sólo para acciones propias, sin tablas ni selects nuevos. ✅
- **Fidelidad a Contagram**: módulo sin informe relevado; diseño propio. ✅

Revisado después del diseño: sin violaciones.

## Project Structure

```text
database/migrations/2026_12_16_000001_fuentes_en_ml_sugerencias.php
config/bot_mensajeria.php                         # bloque `preguntas`
app/Services/MercadoLibre/Bot/Preguntas/
├── Fuente.php                                    # tipo, título, contenido
├── LectorPublicacion.php                         # ítem, descripción y respuestas anteriores (R1, R6)
├── ProductosParecidos.php                        # búsqueda en el CRM (R3)
├── FuentesDeLaPregunta.php                       # arma la lista numerada
├── RedactorRespuestas.php                        # pedido a la IA
├── ComprobadorRespuesta.php                      # FR-008, sin red
└── SugeridorPreguntas.php                        # orquesta y guarda
app/Services/MercadoLibre/Bot/{SugeridorMercadoLibre,EncoladorEvaluaciones,InformeSugerencias}.php
app/Console/Commands/{BotPreguntas,BotInforme}.php
app/Models/Integraciones/MercadoLibreSugerencia.php
app/Http/Controllers/Mensajeria/SugerenciaController.php
resources/js/mensajeria.js · public/css/contagram-custom.css
resources/views/configuracion/mercadolibre/bot.blade.php
tests/Feature/Bot/Preguntas/ · tests/Feature/Bot/ · tests/Feature/Mensajeria/
```

**Structure Decision**: carpeta propia; `SugeridorMercadoLibre` deriva a `SugeridorPreguntas` según el tipo de
conversación, y comparten el tope diario y el manejo de fallas. El motor post-venta no cambia.

## Complexity Tracking

Sin violaciones.
