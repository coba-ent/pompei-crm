# Tasks: Bot ML — respuesta automática fuera de horario

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md),
[contracts/fuera-horario.md](contracts/fuera-horario.md)

**Tests**: obligatorios (constitución IV: es un envío público sin intervención humana).

## Phase 1: Setup

- [X] T001 Bloque `fuera_horario` en `config/bot_mensajeria.php`: `horario` por defecto (`1`–`5` = `[["09:00","19:00"]]`, `6` = `[["09:00","13:00"]]`, `7` = `[]`), `espera_minutos` 10, `tope_por_dia` 30, `ventana_repeticion_horas` 12, `max_caracteres` 2000 y el `texto` por defecto de la spec (con `{horario}`)
- [X] T002 Migración `database/migrations/2026_12_18_000001_respuesta_fuera_horario_ml.php` según [data-model.md](data-model.md): columnas en `ml_bot_configuracion`, `ml_sugerencias` (con `dateTime` e índice `(fuera_horario, fuera_horario_en)`), `ml_mensajes.automatica` y `ml_respuestas_enviadas.usuario_id` nullable con `->change()`; `down()` reversible

## Phase 2: Foundational

- [X] T003 [P] `app/Services/FeriadosNacionales.php`: `delAnio(int)` (lectura de ArgentinaDatos con caché de un día, movida desde `AgendaBloqueoController`) y `esFeriado(CarbonInterface)` (sólo `inamovible` y `trasladable`; si la fuente falla devuelve false y cachea la falla una hora)
- [X] T004 `app/Http/Controllers/AgendaBloqueoController.php` usa `FeriadosNacionales::delAnio` sin cambiar su respuesta; correr `tests/Feature/Agenda` (incluye `FeriadosNacionalesTest`) para confirmar
- [X] T005 [P] Casts y `fillable` nuevos en `app/Models/Integraciones/{MercadoLibreBotConfiguracion,MercadoLibreSugerencia,MercadoLibreMensaje,MercadoLibreRespuestaEnviada}.php`; constantes de estado `fuera_horario` en `MercadoLibreSugerencia`; `MercadoLibreBotConfiguracion::horarioAtencion()` y `textoFueraHorario()` con el fallback a config
- [X] T006 `app/Services/MercadoLibre/Bot/FueraHorario/HorarioAtencion.php`: `franjas()`, `fueraDeHorario(CarbonInterface)` en `config('app.display_timezone')` (franja = desde ≤ hora < hasta) y `enPalabras()` (agrupa días seguidos con las mismas franjas; minutos sólo si no son cero; "sábados" en plural)
- [X] T007 [P] `tests/Unit/HorarioAtencionTest.php`: dentro y fuera de franja, bordes 9:00 y 19:00, domingo sin franjas, feriado inamovible, puente que no cuenta, fuente de feriados caída, hora UTC convertida a Argentina, y `enPalabras()` con el horario por defecto, con franja partida y con minutos
- [X] T008 `app/Services/MercadoLibre/Mensajeria/EnvioRespuestaMercadoLibre.php`: `enviar()` acepta `?int $usuarioId` y `bool $automatica = false`; guarda `ml_mensajes.automatica` y la respuesta sin usuario; el resto del circuito igual
- [X] T009 [P] `tests/Feature/Mensajeria/EnvioAutomaticoTest.php`: enviar sin usuario registra la respuesta con `usuario_id` null y el mensaje con `automatica`; una respuesta manual sigue igual

## Phase 3: User Story 1 — que el comprador no quede sin respuesta de noche (P1) 🎯 MVP

**Goal**: la respuesta fuera de horario sale sola, una vez, a los 10 minutos.

**Independent Test**: pregunta un martes 22:00 con la función encendida, avanzar 10 minutos, una sola llamada a `/answers` con el texto armado.

- [X] T010 [US1] `app/Services/MercadoLibre/Bot/FueraHorario/RespuestaFueraHorario.php`: `programar(MercadoLibreSugerencia)` (si la pregunta entró fuera de horario marca `programada` y despacha el trabajo con la demora configurada) y `resolver(MercadoLibreSugerencia)` con las comprobaciones de FR-001 en este orden: sigue `programada` y vigente → bot encendido (si no, vuelve a null) → el último mensaje sigue siendo del comprador → fuera de horario ahora → tope del día → regla de 12 h → `GET /questions/{id}` con estado `UNANSWERED` → función encendida (si no, `simulada`) → enviar; cada salida anota estado, `fuera_horario_en` y detalle (sin textos del comprador)
- [X] T011 [US1] `app/Jobs/EnviarRespuestaFueraHorario.php`: `tries = 1`, carga la sugerencia y llama a `resolver()`; una excepción anota `fallida` con la clase, nunca el texto
- [X] T012 [US1] `app/Services/MercadoLibre/Bot/SugeridorMercadoLibre.php`: en `evaluarPregunta`, después de guardar una sugerencia en `persona` sin `pedida_por`, llamar a `programar()` dentro de un try que no afecte la sugerencia (FR-008)
- [X] T013 [US1] `app/Http/Controllers/Mensajeria/ConversacionController.php` agrega `automatica` a cada mensaje; `resources/js/mensajeria.js` y `public/css/contagram-custom.css` muestran la etiqueta "Respuesta automática fuera de horario" en esa burbuja (escritorio y celular)
- [X] T014 [P] [US1] `tests/Feature/Bot/FueraHorario/EnvioFueraHorarioTest.php`: escenarios 1 a 6 de US1 (envío con el horario armado, alguien contestó antes, ML dice respondida/cerrada/borrada, en horario no sale, feriado sí sale, la bandeja devuelve `automatica`), que el trabajo se despacha con la demora configurada (SC-003), que corrido dos veces envía una sola, y que no crea gestiones, avisos en la campanita ni notificaciones (FR-011)

## Phase 4: User Story 2 — que nunca gaste la respuesta cuando no corresponde (P1)

**Goal**: ninguna exclusión llama a `/answers`.

**Independent Test**: cada caso excluido con `Http::assertNotSent` sobre `/answers`.

- [X] T015 [P] [US2] `tests/Feature/Bot/FueraHorario/ExclusionesTest.php`: respuesta encontrada, riesgo, cierre, pedida a mano, post-venta, compra, función apagada (`simulada` y sin `/answers`), bot apagado (nada anotado), tope de 30 (`tope`), segunda pregunta del mismo comprador y publicación en 12 h (`repetida`), entró 18:58 (no se programa), entró 8:55 y al enviar son 9:05 (`en_horario`), ML no responde al consultar (`fallida`, sin enviar), ML rechaza el envío (`fallida`, sin reintento), falla la IA del bot (no se programa), dos preguntas en la misma tanda (sólo la última), y que ningún registro técnico lleva el texto del comprador (`Log::spy`, FR-013)
- [X] T016 [US2] Ajustar `RespuestaFueraHorario` hasta que pase T015

## Phase 5: User Story 3 — configurarla y encenderla (P2)

**Goal**: la tarjeta de la configuración del bot guarda por AJAX.

**Independent Test**: guardar horario, espera y texto; vista previa; rechazos 422.

- [X] T017 [US3] `app/Http/Requests/GuardarFueraHorarioBotRequest.php`: `activa` boolean, `espera_minutos` 1–120, `horario` con claves 1–7 y franjas `HH:MM` con desde < hasta y sin superponerse, `texto` requerido ≤ 2000 que no pase `CatalogoCasos::tieneContacto` ni antes ni después de reemplazar `{horario}`
- [X] T018 [US3] `MercadoLibreBotConfiguracionController::guardarFueraHorario` y ruta `PUT bot/fuera-horario` (`bot.fuera-horario`, mismo middleware `admin`) en `routes/web.php`; devuelve `vista_previa` y el `aviso` si el bot está apagado; `index` pasa `fuera_horario` a la vista
- [X] T019 [US3] Tarjeta "Respuesta fuera de horario" en `resources/views/configuracion/mercadolibre/bot.blade.php` (interruptor, franjas por día con el mismo patrón que `configuracion/agenda/_tab.blade.php`, espera, texto, vista previa, aviso del costo: "esa pregunta ya no la puede contestar una persona") y `resources/js/configuracion-bot-fuera-horario.js` (guardar por AJAX, Toastr, errores en el formulario); registrar el JS en Vite
- [X] T020 [P] [US3] `tests/Feature/Bot/FueraHorario/ConfiguracionFueraHorarioTest.php`: guardar y releer, vista previa, aviso con el bot apagado, 422 por franja invertida, superpuesta, espera 0 y texto con teléfono, mail o link, y permiso (no admin = 403)

## Phase 6: User Story 4 — medir antes y después (P2)

**Goal**: la línea "Fuera de horario" en el informe.

**Independent Test**: informe sobre casos de cada estado.

- [X] T021 [US4] `app/Services/MercadoLibre/Bot/InformeSugerencias.php`: clave `fuera_horario` con el conteo por estado en el período y `volvieron` = de las `enviada`, cuántas conversaciones tienen un mensaje nuevo del comprador en los 7 días siguientes; las sugerencias siguen contando como hoy en "no supo contestar"
- [X] T022 [US4] `app/Console/Commands/BotInforme.php`: imprimir la línea del contrato
- [X] T023 [P] [US4] Casos nuevos en `tests/Feature/Bot/BotInformeTest.php`: la línea con cada estado y `volvieron`, y que no entra en los cuadros ni en el criterio

## Phase 7: Polish

- [X] T024 `php artisan test tests/Feature/Bot tests/Feature/Mensajeria tests/Unit/HorarioAtencionTest.php tests/Feature/Agenda` en verde
- [X] T025 Navegador local según [quickstart.md](quickstart.md) (salida a internet cortada), escritorio y celular, modo oscuro; sin errores de consola
- [X] T026 Pasar `documentacion_principal_crm.md` (entrada de la spec 131) y `modelo_datos.md` §15 de "lista para implementar" a implementada, con las decisiones que surjan
- [X] T027 Reporte al usuario: la función llega apagada; encenderla en producción requiere su OK

## Dependencies

- T001–T002 → T003–T009 → US1 (T010–T014) → US2 (T015–T016). US3 (T017–T020) y US4 (T021–T023) dependen de T005–T006 y se pueden hacer en paralelo con US2.
- T004 depende de T003. T012 depende de T010–T011. T016 depende de T015.

## Parallel Example

```text
T003 FeriadosNacionales  ‖  T005 modelos  ‖  T007 test de horario (contra la interfaz del contrato)
T015 exclusiones (tests)  ‖  T020 configuración (tests)  ‖  T023 informe (tests)
```

## Implementation Strategy

MVP = Phases 1–4 (sale bien y nunca cuando no corresponde), con la función apagada por defecto. US3 permite
encenderla sin tocar la base; US4 da los números del modo prueba. Todo se deploya junto y apagado.

## Notas de la implementación (18/12/2026)

- T007: el test del horario quedó en `tests/Feature/Bot/FueraHorario/HorarioAtencionTest.php` (no en Unit) porque
  usa caché y `Http::fake` para los feriados.
- T009, T014 y T015: los casos quedaron juntos en `tests/Feature/Bot/FueraHorario/RespuestaFueraHorarioTest.php`
  (13 tests); el envío manual sin cambios lo cubren los tests existentes de `tests/Feature/Mensajeria`.
- T013: la etiqueta se dibuja en `resources/js/mensajeria.js` y su CSS (con modo oscuro) vive en
  `resources/views/mensajeria/index.blade.php`, junto al resto de la bandeja; `ConversacionController` no cambió
  porque el mensaje ya viaja entero.
- T017: el request quedó en `app/Http/Requests/Mensajeria/GuardarFueraHorarioBotRequest.php`.
- T025: en modo oscuro la tarjeta y la etiqueta no se leían; se agregaron reglas oscuras propias. Las otras tarjetas
  de esa pantalla (anteriores a esta spec) tienen el mismo problema; queda fuera de esta spec.
