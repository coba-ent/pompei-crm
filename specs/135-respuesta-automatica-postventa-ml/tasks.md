# Tasks: Bot ML — respuesta automática de post-venta (spec 135)

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md),
[contracts/postventa-automatica.md](contracts/postventa-automatica.md)

## Phase 1: Setup

- [X] T001 Migración `database/migrations/2026_12_29_000001_respuesta_automatica_postventa_ml.php` con las columnas de data-model.md
- [X] T002 `config/bot_mensajeria.php`: `postventa.automaticas.tope_por_dia = 50`

## Phase 2: Foundational

- [X] T003 `app/Models/Integraciones/MercadoLibreBotConfiguracion.php`: fillable/casts, `postventaAutomatica()`, `casoAutomatico($codigo)`, `casoAutomaticoDesde($codigo)`, `cambiarPostventaAutomatica()`, `cambiarCasoAutomatico()`, relación `postventaAutomaticaPor`
- [X] T004 `app/Services/MercadoLibre/Bot/GestionesMercadoLibre.php`: `facturaEnviada(?int $usuarioId)`
- [X] T005 `app/Services/MercadoLibre/Mensajeria/RelectorConversaciones.php`: `releerUna(MercadoLibreConversacion): bool`
- [X] T006 `app/Services/MercadoLibre/Bot/Automatico/RespuestaAutomaticaPreguntas.php`: `enviadasHoy()` sólo `caso = pregunta`

## Phase 3: US1 — interruptores (P1)

- [X] T007 [US1] `app/Http/Requests/Mensajeria/GuardarPostventaAutomaticaRequest.php` (admin, `activa` boolean)
- [X] T008 [US1] `MercadoLibreBotConfiguracionController`: `guardarPostventaAutomatica` y `guardarCasoAutomatico` según el contrato; rutas en `routes/web.php`
- [X] T009 [US1] `app/Services/MercadoLibre/Bot/DatosConfiguracionBot.php`: datos `postventaAuto` (general, casos prendidos con quién/cuándo, informe por caso, criterio)
- [X] T010 [US1] `resources/views/configuracion/mercadolibre/_tab_bot.blade.php`: switch general + modal en la tarjeta de casos, switch por caso atendible con el informe al lado, alerta de arriba actualizada; `configuracion/index.blade.php` rutas nuevas en `BotMercadoLibreConfig`
- [X] T011 [US1] `resources/js/configuracion-bot.js`: guardar general (con modal) y casos por AJAX con toasts
- [X] T012 [US1] Tests en `tests/Feature/MercadoLibreBotConfiguracionTest.php`: prender/apagar, quién/cuándo, 403 no admin, 404 caso de persona, aviso con bot apagado

## Phase 4: US2 + US3 — envío y exclusiones (P1)

- [X] T013 [US2] `app/Services/MercadoLibre/Bot/Automatico/RespuestaAutomaticaPostventa.php`: `saleSola`, `programar`, `resolver`, `enviadasHoy`
- [X] T014 [US2] `app/Jobs/EnviarRespuestaAutomaticaPostventa.php` (1 intento, error → fallida sin texto en el log)
- [X] T015 [US2] `SugeridorMercadoLibre::guardar`: programar después de la transacción (una falla no toca la sugerencia)
- [X] T016 [US2] `SugerenciasDeFactura::ofrecer`: devolver la sugerencia y programarla
- [X] T017 [US2] Tests `tests/Feature/Bot/Automatico/EnvioPostventaAutomaticaTest.php`: sale sola una vez sin usuario y marcada; factura con PDF resuelve la gestión; texto de 48 h y luego factura posterior sola; de noche sale
- [X] T018 [US3] Tests `tests/Feature/Bot/Automatico/ExclusionesPostventaAutomaticaTest.php`: cada exclusión de US3 (apagados, corte temporal, persona/confianza/a mano, contestó desde ML, volvió a escribir, resuelta, bloqueada, falla la lectura, tope, preguntas no afectadas)

## Phase 5: US4 — informe (P2)

- [X] T019 [US4] `InformeSugerencias`: `automaticas` por área + `automaticas_postventa` por caso; excluir enviadas solas de la tabla; `resumenPostventa()`
- [X] T020 [US4] `BotInforme`: línea "Post-venta automática" y guardar `ultimo_informe.postventa`
- [X] T021 [US4] Tests en `tests/Feature/Bot/BotInformeTest.php`

## Phase 6: Polish

- [X] T022 `docs/documentacion_principal_crm.md` (entrada spec 135, aclarar la 133 "post-venta tendrá su spec") y `docs/modelo_datos.md` §15
- [X] T023 Suites del bot, mensajería y configuración en verde; prueba en navegador local (ML en sólo lectura)

## Dependencies

T001–T006 antes de todo. US1 (T007–T012) y US2/US3 (T013–T018) independientes entre sí. US4 después de T013.
