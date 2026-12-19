# Tasks: Bot ML — respuesta automática de preguntas

**Input**: Design documents from `specs/133-respuesta-automatica-preguntas-ml/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/preguntas-automaticas.md, quickstart.md

**Tests**: obligatorios (constitución IV: envío público sin intervención humana). Base reutilizable: diff del
commit 91a71d87 (spec 132 descartada), acotado a preguntas.

## Phase 1: Setup

- [X] T001 Crear la migración reversible `database/migrations/2026_12_19_000001_respuesta_automatica_preguntas_ml.php` con las columnas de [data-model.md](data-model.md) (`dateTime`, no `timestamp`), sin tocar `fuera_horario_activa`
- [X] T002 [P] Agregar `'automaticas' => ['tope_por_dia' => 100]` dentro del bloque `preguntas` de `config/bot_mensajeria.php`

## Phase 2: Foundational

- [X] T003 [P] En `app/Models/Integraciones/MercadoLibreBotConfiguracion.php`: fillable y casts (`preguntas_automaticas` bool, `preguntas_automaticas_en`/`ultimo_informe_en` datetime, `ultimo_informe` array), método `preguntasAutomaticas()` = `activo && preguntas_automaticas`, y `cambiarPreguntasAutomaticas(bool $activa, ?int $usuarioId)` que escribe las tres columnas
- [X] T004 [P] En `app/Models/Integraciones/MercadoLibreSugerencia.php`: constantes `AUTO_PROGRAMADA/AUTO_ENVIADA/AUTO_NO_HIZO_FALTA/AUTO_TOPE/AUTO_FALLIDA`, fillable `automatica`, `automatica_en`, `automatica_detalle` y cast de `automatica_en`
- [X] T005 Crear `app/Services/MercadoLibre/Bot/Automatico/RespuestaAutomaticaPreguntas.php` con `saleSola`, `programar`, `resolver` (orden y motivos de research D4), `enviadasHoy` (desde 00:00 de Argentina) y `marcar` (sólo `where automatica = programada`); logs sin textos
- [X] T006 Crear `app/Jobs/EnviarRespuestaAutomatica.php` (tries 1, timeout 80; ante excepción marca `fallida` "Error interno (Clase).")

## Phase 3: User Story 2 + 3 — salir sola y nunca lo que no corresponde (P1) 🎯 MVP

**Goal**: con el interruptor prendido sale sola la respuesta encontrada; ninguna exclusión sale.

**Independent Test**: `php artisan test tests/Feature/Bot/Automatico`

- [X] T007 [P] [US2] Tests en `tests/Feature/Bot/Automatico/EnvioPreguntasAutomaticasTest.php`: respuesta encontrada + UNANSWERED → un solo POST de respuesta, `automatica = enviada`, mensaje con `automatica = true` y `usuario_id` nulo; fuera de horario con respuesta encontrada → sale la respuesta y `fuera_horario` queda nulo; ninguna notificación de campanita creada (FR-012)
- [X] T008 [P] [US3] Tests en `tests/Feature/Bot/Automatico/ExclusionesPreguntasAutomaticasTest.php`: interruptor apagado; bot apagado; sin respuesta encontrada; pedida a mano; sugerencia anterior al prendido; apagado entre programar y resolver; ya respondida en ML; consulta de la pregunta falla (`fallida`); conversación resuelta; descartada; tope alcanzado (`tope`); ML rechaza el envío (`fallida`, sin reintento); un caso post-venta automático no se programa; fuera de horario sin respuesta encontrada → la 131 programa y la automática no (FR-006); dos resolver seguidos → un solo envío
- [X] T009 [US2] En `app/Services/MercadoLibre/Bot/SugeridorMercadoLibre.php::evaluarPregunta`, después de programar la 131, llamar a `RespuestaAutomaticaPreguntas::programar($guardada)` en un try/catch con `Log::warning` (sin texto)
- [X] T010 [US2] En `resources/js/mensajeria.js`, la etiqueta pasa a "Respuesta automática del bot" (comentario "Specs 131/133"); `npm run build`

**Checkpoint**: envío automático probado sin pantalla (se prende por tinker/test).

## Phase 4: User Story 1 — interruptor en la pantalla (P1)

**Independent Test**: `php artisan test tests/Feature/MercadoLibreBotConfiguracionTest.php` + navegador local

- [X] T011 [P] [US1] Tests en `tests/Feature/MercadoLibreBotConfiguracionTest.php`: la pantalla muestra el interruptor, la advertencia sin informe y "Cambiado por"; PUT prende y apaga (registra por/en, mensaje del contrato, `aviso` con bot apagado); una configuración nueva arranca apagada (FR-015); 403 para no administrador; 422 sin `activa`
- [X] T012 [US1] Crear `app/Http/Requests/Mensajeria/GuardarPreguntasAutomaticasRequest.php` (`activa` required|boolean)
- [X] T013 [US1] En `app/Http/Controllers/Integraciones/MercadoLibreBotConfiguracionController.php`: `index` pasa `$preguntasAuto` (contrato) y nuevo `guardarPreguntasAutomaticas`; ruta `PUT bot/preguntas-automaticas` (`configuracion.mercadolibre.bot.preguntas-automaticas`) en `routes/web.php` dentro del grupo admin existente
- [X] T014 [US1] En `resources/views/configuracion/mercadolibre/bot.blade.php`: switch `#preguntas-automaticas` en la tarjeta de preguntas con texto, "Cambiado por…" y aviso con bot apagado; modal `#modal-preguntas-automaticas` (qué sale solo, única respuesta, informe frente al criterio o advertencia); JS inline: prender abre el modal y revierte el switch hasta confirmar, apagar guarda directo, Toastr; alerta de arriba nombrando las dos excepciones; texto de la tarjeta de preguntas actualizado; CSS de modo oscuro

## Phase 5: User Story 4 — medir (P2)

**Independent Test**: `php artisan test tests/Feature/Bot/BotInformeTest.php`

- [X] T015 [P] [US4] Tests en `tests/Feature/Bot/BotInformeTest.php`: línea "Preguntas automáticas" con los conteos y "volvieron a escribir"; guarda `ultimo_informe` sólo completo con juez (no con `--sin-ia` ni `--caso`)
- [X] T016 [US4] En `app/Services/MercadoLibre/Bot/InformeSugerencias.php`: clave `automaticas` (conteos con `array_merge`, `volvieron` 24 h) y `resumenPreguntas(array $informe)` (medidas, buenas, proporción, cumple)
- [X] T017 [US4] En `app/Console/Commands/BotInforme.php`: imprimir la línea y guardar `ultimo_informe`/`ultimo_informe_en` cuando corre completo con juez ("Resultado guardado para la pantalla del bot.")
- [X] T018 [US4] En `bootstrap/app.php`: `mensajeria:bot-informe` diario 06:30 en la zona horaria de pantalla, `withoutOverlapping`

## Phase 6: Polish

- [X] T019 Correr `php artisan migrate` local y la suite completa; corregir lo que falle
- [X] T020 Revisión en navegador local según [quickstart.md](quickstart.md) §4 (escritorio, 390×844, oscuro; consola limpia); dejar el interruptor apagado y cerrar todo
- [X] T021 Docs: spec 133 → implementada en `docs/documentacion_principal_crm.md` y `docs/modelo_datos.md`, con desvíos si los hay; marcar tareas

## Dependencies & Execution Order

- T001–T002 → T003–T006 → Phase 3 → Phase 4 → Phase 5 → Phase 6.
- Phase 4 y 5 pueden ir en paralelo después de Phase 3 (archivos distintos salvo el controlador, que es sólo de Phase 4).
- Tests [P] de cada fase antes de su implementación.

## Parallel Example

```text
T003 + T004 (modelos distintos); T007 + T008 (tests distintos); T011 + T015.
```

## Implementation Strategy

MVP = Phase 1–3 (envío automático con todas sus exclusiones). Después la pantalla (sin ella no hay forma de
prenderlo en producción) y el informe. Deploy con el interruptor apagado; prenderlo es decisión de Pompei.

## Analyze (18/12/2026) — fixes aplicados

- C1 (cobertura FR-006): faltaba probar que sin respuesta encontrada fuera de horario sigue saliendo la 131 y no
  la automática → agregado a T008.
- C2 (cobertura FR-012): faltaba comprobar que no se crea aviso en la campanita → agregado a T007.
- C3 (cobertura FR-015): faltaba comprobar que nace apagado → agregado a T011.
- I1 (consistencia): research D4 nombraba `ml_respuestas`; la tabla es `ml_respuestas_enviadas` → corregido.
- Sin problemas críticos; 15/15 FR y 5/5 SC con tarea.
