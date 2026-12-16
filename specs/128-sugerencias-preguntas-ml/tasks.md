# Tasks: Bot ML — respuesta encontrada para preguntas

**Input**: spec.md, plan.md, research.md, data-model.md, contracts/

**Tests**: incluidos (texto público con precio y stock; plan, principio IV).

## Phase 1: Setup

- [X] T001 Migración de `fuentes` con `down()`, probada en MySQL y SQLite, en database/migrations/2026_12_16_000001_fuentes_en_ml_sugerencias.php; `fillable` y cast en app/Models/Integraciones/MercadoLibreSugerencia.php
- [X] T002 [P] Bloque `preguntas`: modelo, umbral, largo, saludo y cierre, firma del contestador, frases prohibidas, equivalencias de color, claves de ficha excluidas, en config/bot_mensajeria.php
- [X] T003 [P] Bajar una vez, de sólo lectura y en una sola conexión, las 101 publicaciones a `publicaciones.jsonl` en la carpeta privada (fuera de git)

## Phase 2: Foundational

- [X] T004 [P] Tests de `LectorPublicacion` (ficha sin embalaje/SKU/IVA, variantes, pausada, falla, contestador y bloqueadas fuera) en tests/Feature/Bot/Preguntas/FuentesTest.php
- [X] T005 `Fuente` y `LectorPublicacion` en app/Services/MercadoLibre/Bot/Preguntas/
- [X] T006 [P] Tests de `ProductosParecidos` (color y equivalencias, la palabra rara pesa más, inactivos fuera, publicado o no, stock, precio publicado pendiente no se informa, excluye el propio) en tests/Feature/Bot/Preguntas/FuentesTest.php
- [X] T007 `ProductosParecidos` en app/Services/MercadoLibre/Bot/Preguntas/ProductosParecidos.php
- [X] T008 `FuentesDeLaPregunta` (lista numerada, charla previa, preguntas sin contestar), con test de que el pedido no lleva costo, proveedor, precio interno, cliente ni apodo (FR-004), en app/Services/MercadoLibre/Bot/Preguntas/FuentesDeLaPregunta.php y tests/Feature/Bot/Preguntas/FuentesTest.php

## Phase 3: User Story 2 — Que nunca invente (P1)

**Goal**: ningún texto sin respaldo llega a la pantalla. Va antes que US1 porque la condiciona.

**Independent Test**: escenarios 1 a 4 de US2.

- [X] T009 [P] [US2] Tests de `ComprobadorRespuesta`: cita inexistente, número inventado, formatos de número, contacto, promesas, cantidad de stock, largo, stock/precio/ingreso sólo con respuesta anterior, producto sin publicar, confianza baja, acuse de recibo (FR-013), en tests/Feature/Bot/Preguntas/ComprobadorRespuestaTest.php
- [X] T010 [US2] `ComprobadorRespuesta` (orden del contrato) en app/Services/MercadoLibre/Bot/Preguntas/ComprobadorRespuesta.php

## Phase 4: User Story 1 — La respuesta lista (P1) 🎯 MVP

**Goal**: la pregunta se abre con la respuesta y su fuente.

**Independent Test**: escenarios 1 a 6 de US1.

- [X] T011 [US1] `RedactorRespuestas` con la instrucción del contrato (incluye fuentes que se contradicen → dato útil) y tests de JSON inválido, HTTP con error y costo, en app/Services/MercadoLibre/Bot/Preguntas/RedactorRespuestas.php y tests/Feature/Bot/Preguntas/SugeridorPreguntasTest.php
- [X] T012 [US1] Tests del recorrido: respuesta, dato útil, nada, riesgo, cierre, ya contestada, falla de ML, tope diario, dos preguntas seguidas, una respuesta previa no la calla, reemplazo, sin gestión ni campanita, logs sin textos, ningún envío, en tests/Feature/Bot/Preguntas/SugeridorPreguntasTest.php
- [X] T013 [US1] `SugeridorPreguntas` y derivación desde app/Services/MercadoLibre/Bot/SugeridorMercadoLibre.php
- [X] T014 [US1] Encolar preguntas en app/Services/MercadoLibre/Bot/EncoladorEvaluaciones.php; actualizar tests/Feature/Mensajeria/SugerenciasWebhookTest.php y tests/Feature/Bot/SugeridorMercadoLibreTest.php
- [X] T015 [US1] `fuentes`, `consultada_en` y `caso_nombre` en `paraPantalla()` de app/Models/Integraciones/MercadoLibreSugerencia.php; fuentes bajo el texto en resources/js/mensajeria.js y resources/views/mensajeria/index.blade.php (estilos de la bandeja)

## Phase 5: User Story 3 — Dato útil o nada (P2)

**Goal**: se entiende qué encontró y por qué no hay texto.

**Independent Test**: escenarios 1 a 3 de US3.

- [X] T016 [US3] Presentación sin alarma de "Dato útil" y "Sin respuesta" en resources/js/mensajeria.js y resources/views/mensajeria/index.blade.php (estilos de la bandeja)

## Phase 6: User Story 4 — Pedir, descartar y medir (P2)

**Goal**: se usa en preguntas anteriores y se mide.

**Independent Test**: escenarios 1 y 2 de US4.

- [X] T017 [US4] Permitir preguntas en app/Http/Controllers/Mensajeria/SugerenciaController.php y en el botón de resources/js/mensajeria.js; actualizar tests/Feature/Mensajeria/SugerenciasManualesTest.php
- [X] T018 [US4] Fila de preguntas, nunca "lista", y `--caso=pregunta`, en app/Services/MercadoLibre/Bot/InformeSugerencias.php y app/Console/Commands/BotInforme.php, con test en tests/Feature/Bot/BotInformeTest.php
- [X] T019 [US4] Comando `mensajeria:bot-preguntas` (suelta y examen, sin respuestas posteriores, tope de gasto) en app/Console/Commands/BotPreguntas.php, con test en tests/Feature/Bot/Preguntas/BotPreguntasTest.php

## Phase 7: Examen y cierre

- [X] T020 Correr el examen, revisar al menos 60 preguntas, ajustar y repetir hasta SC-002 con una tanda que no se haya usado para ajustar; anotar resultados sin datos personales, costo y tiempos en docs/bot_mensajeria_ml/laboratorio.md
- [X] T021 [P] Texto de la pantalla en resources/views/configuracion/mercadolibre/bot.blade.php
- [X] T022 Navegador con MySQL local y Mercado Libre simulado: quickstart 6, escritorio y celular, post-venta sin cambios (FR-020)
- [X] T023 Suite de Bot y Mensajería en verde; estado final en docs/documentacion_principal_crm.md, docs/modelo_datos.md y docs/bot_mensajeria_ml/README.md

## Dependencies

T001–T002 → Phase 2 → US2 → US1 → US3 y US4 → Phase 7. T003 sólo lo necesita T020. Paralelas: T004 con T006; T021
con T020.

## Implementation Strategy

Primero US2 y US1 con tests. El examen (T020) decide si se sube: si no cumple SC-002, no se publica.
