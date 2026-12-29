# Tasks: Reclamos que avanzan solos y bandeja simple

**Input**: `specs/136-reclamos-bot-bandeja-simple/` (spec, plan, research, data-model, contracts, quickstart)
**Tests**: sí — la constitución (IV) los exige donde hay plata, y los mensajes en ML son irreversibles.

## Phase 1: Setup

- [X] T001 Crear la migración `database/migrations/2026_12_29_000002_reclamos_bot_bandeja_simple.php` con todas las columnas y la tabla `ml_reclamo_acciones` de data-model.md (`dateTime()`, no `timestamp()`), más el permiso `mensajeria.reclamos.resolver` (updateOrInsert, módulo `mensajeria`); `down()` simétrico
- [X] T002 [P] Agregar el permiso a `database/seeders/PermisoSeeder.php` (grupo `mensajeria`) con su descripción
- [X] T003 [P] Agregar a `config/bot_mensajeria.php` la clave `reclamos` (`grupos`: reason_id/prefijos y palabras por grupo según research R4; `textos` por grupo y zona de FR-020; `tope_por_dia` 30) y los textos por zona del caso `danado` (FR-050: `flex`, `mercado_envios`, `default` sin pedir dirección; `agregado_sin_foto` se mantiene)

## Phase 2: Foundational

- [X] T004 Crear `app/Models/Integraciones/MercadoLibreReclamoAccion.php` (tabla `ml_reclamo_acciones`, casts `detalle` array, relaciones `reclamo()` y `usuario()`) y en `MercadoLibreReclamo.php` agregar fillable/casts nuevos, `accionesHechas()` (HasMany), `tieneAccion(string ...$acciones): bool` sobre `acciones`
- [X] T005 [P] En `app/Models/Integraciones/MercadoLibreOrden.php`: fillable/casts de `envio_*` y `zona(): string` (`flex` si `envio_logistica = self_service`, `mercado_envios` si hay otra logística, `desconocida` si no); en `MercadoLibreConversacion.php`: `resuelta_por_bot` en fillable/casts y que `recalcularEstado()` lo limpie cuando deja de estar resuelta
- [X] T006 [P] En `app/Models/Integraciones/MercadoLibreBotConfiguracion.php`: fillable/casts del primer contacto, `primerContactoReclamos(): bool` (activo && interruptor), `cambiarPrimerContactoReclamos(bool, ?int)` (fecha de corte al prender), `textoReclamo(string $grupo, string $zona): ?string` (guardado > config; `cualquiera` como respaldo salvo `danado`)
- [X] T007 Crear `app/Services/MercadoLibre/ZonaEnvio.php`: `de(MercadoLibreOrden): array{clave, texto}` que lee `GET /shipments/{id}` (operación `logistica_envio`) si falta, guarda `envio_*`, cache de 1 h por orden ante falla; `deConversacion(MercadoLibreConversacion)` (pack con zonas distintas → desconocida)
- [X] T008 [P] Test `tests/Feature/MercadoLibre/ZonaEnvioTest.php`: Flex, Mercado Envíos, falla de ML (desconocida, no guarda, no reintenta dentro de la hora), pack con zonas mezcladas, ya guardada (no llama a ML)
- [X] T009 Crear `app/Services/MercadoLibre/Reclamos/GruposReclamo.php`: `de(MercadoLibreReclamo): ?string` por `motivo_id` y respaldo por palabras de `motivo_texto` y `problema`; el sincronizador guarda `grupo` al procesar (en `SincronizadorReclamos::procesar`)
- [X] T010 [P] Test `tests/Feature/Reclamos/GruposReclamoTest.php` con los motivos reales de research R4 (PDD9939, PDD9947, PDD9942/43/44, PNR9567, PDD9946 con y sin palabras en `problema`, desconocido)

## Phase 3: User Story 1 — Bandeja con tres pestañas (P1) 🎯 MVP

**Goal**: tres botones Preguntas / Post-venta / Reclamos con contadores, "Para responder" primero, sin "Filtros".
**Independent Test**: `BandejaPestanasTest` + revisión en navegador (quickstart §3).

- [X] T011 [US1] Crear `app/Services/MercadoLibre/Mensajeria/EstadoBandeja.php`: `paraResponderSql()` (expresión `CASE`/`EXISTS` de research R5), `scopeParaResponder` reutilizable, `de(MercadoLibreConversacion): array{clave, etiqueta, motivo}` con los motivos de FR-007 (persona con caso, confianza baja, caso/área sin automática, bot apagado, automática fallida/tope, sin sugerencia)
- [X] T012 [US1] Reescribir `app/Services/MercadoLibre/Mensajeria/FiltrosBandeja.php`: `pestana` (`preguntas` → tipo pregunta; `post_venta` → post_venta + compra), sin `estado/tipo/gestion`; orden `para_responder DESC, ultimo_mensaje_en DESC`; `contadores()` (preguntas, post_venta con `EstadoBandeja`, reclamos con `visiblesPorDefecto()->esperanAPompei()`); `elegida()` (Reclamos → Post-venta → Preguntas); el buscador sin cambios
- [X] T013 [US1] En `app/Http/Controllers/Mensajeria/ConversacionController.php` (`datatable`): usar la pestaña, agregar `estado_bandeja`, `gestiones` y `contadores` y `pestana_elegida` a la respuesta (contracts/bandeja.md); `show` agrega `estado_bandeja` y `zona` (`ZonaEnvio::deConversacion`, sólo post-venta)
- [X] T014 [US1] En `app/Http/Controllers/Mensajeria/ReclamoController.php`: acción `bandeja` (DataTables server-side de reclamos visibles: abiertos + cerrados 90 días, búsqueda de contracts/bandeja.md, estado por fila con los motivos de FR-008 —vencimiento de la acción obligatoria, revisar devolución, te toca responder—, `contadores`) y ruta `GET mensajeria/reclamos/bandeja` (`mensajeria.reclamos.bandeja`) en `routes/web.php`
- [X] T015 [US1] `resources/views/mensajeria/index.blade.php`: reemplazar Todas/Pendientes/Respondidas por tres botones `.js-pestana` (`data-pestana`, contador) con las mismas clases visuales; borrar el dropdown "Filtros" y su CSS; cambiar el texto del encabezado ("Preguntas, post-venta y reclamos de Mercado Libre"); agregar `rutas.reclamosBandeja` a `MensajeriaConfig`; estilos de las etiquetas nuevas (Para responder, El bot está respondiendo, Respondió el bot, Resuelta por el bot) con contraste ≥ 4,5:1 y tema oscuro
- [X] T016 [US1] `resources/js/mensajeria.js`: estado `pestanaActual`; al cargar pide la tabla sin pestaña y toma `pestana_elegida`; cambiar de pestaña cambia `ajax.url` (conversaciones o reclamos) y recarga; pinta los tres contadores desde `contadores`; fila con la etiqueta única y el motivo; en Reclamos, el clic abre la ficha en el panel (`ReclamoFicha.enPanel`); borrar el código de filtros (tipo/gestión/limpiar/estado) y cambiar el botón de "sin resultados" a "Borrar la búsqueda"; la campanita y `?reclamo=` eligen la pestaña que corresponde antes de abrir
- [X] T017 [US1] `resources/js/reclamo-ficha.js` + `resources/views/mensajeria/partials/reclamo-ficha.blade.php`: `enPanel(id, $contenedor)` que pinta la misma ficha del modal dentro del panel derecho (con el botón volver en el celular)
- [X] T018 [US1] Reescribir `tests/Feature/Mensajeria/FiltrosBandejaTest.php` (spec 129: `estado/tipo/gestion`) para la pestaña y revisar `NotificacionesMensajesTest`/`ActualizacionesTiempoRealTest` si usan esos parámetros, y crear `tests/Feature/Mensajeria/BandejaPestanasTest.php`: qué entra en cada pestaña (compras en post-venta), orden con para-responder primero, contadores, bloqueada por reclamo no cuenta, pestaña elegida, buscador dentro de la pestaña, reclamos sin cancelaciones y con cerrados de 90 días

## Phase 4: User Story 2 — Una sola cosa para hacer en cada conversación (P1)

**Goal**: sin bloques del bot si ya está respondida; un único recuadro si está para responder.
**Independent Test**: test de `show` + navegador.

- [X] T019 [US2] En `ConversacionController::show`: devolver sólo la sugerencia vigente más reciente cuando `estado_bandeja.clave = para_responder` y ninguna en los demás estados (las "contestadas" dejan de mandarse)
- [X] T020 [US2] `resources/js/mensajeria.js` + vista: el recuadro del bot muestra el motivo como título, la propuesta con "Usar esta respuesta" o el botón "Pedir sugerencia"; se quita "Lo que había encontrado el bot"; las gestiones se ven como una línea de etiquetas con `<details>` para el detalle y sus acciones; el subtítulo agrega la zona
- [X] T021 [P] [US2] Test en `tests/Feature/Mensajeria/BandejaPestanasTest.php` (o `ConversacionShowTest.php`): respondida por el bot sin sugerencias en la respuesta; derivada con una sola; zona en el subtítulo

## Phase 5: User Story 4 — Primer contacto del bot en el reclamo (P1)

**Goal**: el bot escribe solo el primer mensaje del reclamo según motivo y zona.
**Independent Test**: `PrimerContactoReclamoTest` con `Http::fake`.

- [X] T022 [US4] En `app/Services/MercadoLibre/Reclamos/RespuestaReclamo.php`: `enviarComoBot(MercadoLibreReclamo, string $texto): array` (mismo candado, relectura, `receiver_role = complainant` obligatorio, sin adjuntos, registra el mensaje con `del_bot = true` y sin usuario); refactor mínimo para compartir el envío con `enviar`
- [X] T023 [US4] Crear `app/Services/MercadoLibre/Reclamos/PrimerContactoReclamo.php` con las reglas 1–9 de contracts/primer-contacto.md (guarda `primer_contacto_*`, log `reclamo_primer_contacto`, tope de 30 por día en hora AR)
- [X] T024 [US4] Crear `app/Jobs/EvaluarPrimerContactoReclamo.php` (tries=1, errores → `fallido`) y despacharlo afterCommit desde `SincronizadorReclamos::procesar` cuando está abierto y sin evaluar
- [X] T025 [US4] Test `tests/Feature/Reclamos/PrimerContactoReclamoTest.php`: sale por cada grupo y zona con el texto correcto y una sola vez; no sale (y motivo) con interruptor/bot apagado, reclamo anterior al corte, cancelación/Full, mediación, sin `send_message_to_complainant`, Pompei ya escribió, sin grupo, dañado con zona desconocida, tope; relectura que cambia a mediación; ML rechaza → fallido sin reintento; doble disparo → un envío
- [X] T026 [US4] En `FichaReclamo::armar` agregar `grupo`, `zona`, `primer_contacto` y marcar los mensajes `del_bot`; en el partial/JS mostrar "Primer contacto del bot" con fecha o por qué no salió, y la etiqueta "del bot" en el mensaje

## Phase 6: User Story 5 — Propuesta del bot y acciones de plata con aprobación (P1)

**Goal**: aceptar devolución, reembolso parcial y devolver dinero con un clic, con permiso.
**Independent Test**: `AccionesReclamoTest` con `Http::fake`.

- [X] T027 [US5] Crear `app/Services/MercadoLibre/Reclamos/AccionesReclamo.php`: `propuestas(MercadoLibreReclamo)` (texto y acciones según grupo, filtradas por `acciones` del vendedor), `ofertasReembolso()`, `ejecutar(reclamo, accion, datos, User)` con candado, relectura, verificación, llamada (contracts/reclamo-acciones.md), registro en `ml_reclamo_acciones`, relectura final y errores de ML en español
- [X] T028 [US5] Crear `app/Http/Requests/Mensajeria/EjecutarAccionReclamoRequest.php` (por acción: `porcentaje` numérico; `confirmo` aceptado para devolver dinero) y en `ReclamoController` las acciones `accion` y `ofertasReembolso`, con rutas en `routes/web.php` bajo `permiso:mensajeria.reclamos.resolver`
- [X] T029 [US5] `FichaReclamo::armar`: `propuesta`, `puede_resolver` (permiso), `acciones_hechas`
- [X] T030 [US5] Partial + `resources/js/reclamo-ficha.js`: bloque "Lo que propone el bot" con los botones; modal de confirmación por acción con la consecuencia (FR-031); el de reembolso parcial carga las ofertas y muestra porcentajes e importes como opciones; botón deshabilitado mientras se envía; toast con el resultado real; la ficha se repinta con lo que devuelve el servidor
- [X] T031 [US5] Test `tests/Feature/Reclamos/AccionesReclamoTest.php`: cada acción llama al endpoint correcto una vez y registra; sin permiso 403 (y un vendedor con `mensajeria.responder` tampoco puede); acción que ya no ofrece ML → 409 sin llamar; porcentaje fuera de la lista o 100 → 422; falla de ML → registro `error` y 502 con texto; concurrencia (candado) → 409; propuestas por grupo filtradas por acciones disponibles

## Phase 7: User Story 3 — Los "gracias" se resuelven solos (P2)

- [X] T032 [US3] En `app/Services/MercadoLibre/Bot/SugeridorMercadoLibre.php`: cuando termina en `SIN_ACCION` por mensaje de cierre (regla `esCierre` o decisión `NO_CONTESTA`; no por "ya la contestaron" ni `ESPERAR`) y el área tiene la automática prendida (preguntas: `preguntas_automaticas`; post-venta: `postventaAutomatica()`), resolver la conversación con `resuelta_por_bot = true`, sin usuario, sin tocar gestiones, y log `bot_resolvio_conversacion`
- [X] T033 [US3] Bandeja/ficha: "Resuelta por el bot" en la etiqueta y en el detalle de resuelta ("La resolvió el bot el …"); "Volver a pendiente" funciona igual
- [X] T034 [US3] Test `tests/Feature/Mensajeria/ResolverGraciasTest.php`: se resuelve sola con el área prendida; no con el área apagada; gestiones siguen abiertas; vuelve a pendiente si escribe; "sólo adjuntos" queda para responder; no escribe en ML

## Phase 8: User Story 6 — Revisar la devolución (P2)

- [X] T035 [US6] En `AccionesReclamo`: `motivosRevision()` y las acciones `revision_ok` / `revision_falla` (busca `return_id`, sube fotos, exige foto para SRF2/SRF4, no manda nada si falla una foto); `RevisarDevolucionRequest` (motivo, mensaje 1–2000, fotos ≤5 jpg/png ≤5 MB); rutas `motivos-revision` y las dos acciones
- [X] T036 [US6] Partial + JS: "Llegó bien" / "Llegó con un problema" (modal con select de motivos —lista corta fija de ML, no dinámica—, mensaje y fotos); el estado del reclamo en la bandeja dice "Revisá la devolución" cuando están disponibles
- [X] T037 [US6] Test `tests/Feature/Reclamos/RevisionDevolucionTest.php`: OK manda `{}`; falla con fotos sube y manda; SRF2 sin foto → 422; falla de una foto → no manda la revisión; sin acción disponible → 409

## Phase 9: User Story 7 — Avisos de Mercado Libre al instante (P2)

- [X] T038 [US7] `app/Services/MercadoLibre/Reclamos/SincronizadorReclamos.php`: `releerPorId(int $claimId): bool` (GET del reclamo + `procesar`); `app/Jobs/ReleerReclamoMercadoLibre.php` (`ShouldBeUnique` por claimId 30 s)
- [X] T039 [US7] `app/Http/Controllers/Integraciones/MercadoLibreMensajeriaWebhookController.php`: aceptar `claims` y `claims_actions` (auditar, validar `user_id` contra la cuenta conectada, extraer el id del `resource`, encolar), sin cambiar lo de `questions`/`messages`
- [X] T040 [US7] Test `tests/Feature/Reclamos/WebhookReclamosTest.php`: encola con topic claims y claims_actions; otra cuenta o sin id → 200 sin encolar; application_id inválido → 401; el job crea un reclamo nuevo y dispara el primer contacto

## Phase 10: User Story 8 — "Dañado" por zona en post-venta (P2)

- [X] T041 [US8] `app/Services/MercadoLibre/Bot/ContextoTanda.php` (+ quien lo arma, `ContextoReal.php`) suma `zona` con `ZonaEnvio::deConversacion`; `app/Services/MercadoLibre/Bot/CatalogoCasos.php`: `texto()` elige `flex` / `mercado_envios` / `default` para `danado` y agrega `agregado_sin_foto` sólo si no es `mercado_envios`; `validar()` acepta esas variantes y controla los 350 caracteres de cada una
- [X] T042 [US8] Test `tests/Feature/Bot/DanadoPorZonaTest.php`: texto por zona, zona desconocida usa el general, ningún texto pide la dirección; los tests existentes del caso dañado se actualizan al texto nuevo

## Phase 11: Configuración del primer contacto

- [X] T043 `app/Http/Controllers/Integraciones/MercadoLibreBotConfiguracionController.php`: `guardarPrimerContactoReclamos` y `guardarTextosReclamos` (admin; `GuardarPrimerContactoReclamosRequest`, validación 1–2000 sin teléfonos/mails/links como la spec 131); rutas `configuracion.mercadolibre.bot.reclamos-primer-contacto` y `.reclamos-textos`
- [X] T044 `app/Services/MercadoLibre/Bot/DatosConfiguracionBot.php` + `_tab_bot.blade.php` + `resources/js/configuracion-bot.js`: tarjeta "Reclamos" con el interruptor (modal de confirmación, "Prendido por X el …", aviso si el bot está apagado) y los textos por grupo/zona en un formulario AJAX con toast; tema oscuro
- [X] T045 Test en `tests/Feature/MercadoLibreBotConfiguracionTest.php`: sólo admin, corte al prender, textos con link/teléfono rechazados, vacíos vuelven al de config

## Phase 12: Polish & Cross-Cutting

- [X] T046 [P] Actualizar `docs/documentacion_principal_crm.md` (entrada Spec 136: "implementada" y cualquier ajuste surgido) y `docs/modelo_datos.md` si cambió algo en la implementación
- [X] T047 Correr la suite de `tests/Feature/Mensajeria`, `Reclamos`, `Bot`, `Configuracion`, `MercadoLibre` y arreglar regresiones; recordar que SQLite no detecta ONLY_FULL_GROUP_BY: probar la bandeja contra MySQL local
- [X] T048 Validación en navegador (quickstart §3) con Chrome DevTools: escritorio y 390 px, tema claro y oscuro, consola sin errores; capturas
- [X] T049 Verificar el rendimiento de la bandeja (contadores + página) en MySQL local con datos copiados: < 300 ms
- [X] T050 Actualizar `CREDENCIALES_ACCESO.txt` sólo si se tocó algún acceso (no se espera)

## Dependencies & Execution Order

- Setup (T001–T003) → Foundational (T004–T010) → historias.
- US1 (T011–T018) es el MVP de la bandeja; US2 depende de US1 (mismo `show`/JS).
- US4 (T022–T026) depende de T006, T007, T009; US5 (T027–T031) de T004 y T009; US6 de US5 (mismo servicio).
- US7 depende de US4 (dispara el primer contacto). US3 y US8 son independientes de los reclamos.
- Configuración (T043–T045) habilita prender US4; puede ir en paralelo con US5.

## Parallel Opportunities

- T002/T003; T005/T006; T008/T010 (tests de fundamentos).
- Con Foundational listo: US1 (bandeja), US4 (primer contacto), US3 y US8 en paralelo (archivos distintos; US3 y US8
  comparten `SugeridorMercadoLibre.php` → en secuencia entre ellas).

## Implementation Strategy

1. MVP = Setup + Foundational + US1 + US2 (la bandeja que pidió el cliente), validable sola.
2. Después US4 + configuración (primer contacto, llega apagado) y US5 (acciones con aprobación).
3. Luego US3, US8, US6, US7. Deploy apagado; el usuario tilda los avisos de ML, aprueba los textos y prende.

## Notas de la implementación (29/12/2026)

- Algunos tests quedaron en archivos distintos de los nombrados arriba: zona de envío y textos por zona en
  `tests/Feature/Reclamos/PrimerContactoReclamoTest.php` y `tests/Feature/Bot/MotorDecisionTest.php`
  (`test_danado_segun_el_envio`); grupos en `tests/Unit/GruposReclamoTest.php`; revisión de la devolución en
  `tests/Feature/Reclamos/AccionesReclamoTest.php`; avisos `claims`/`claims_actions` en
  `tests/Feature/Reclamos/BandejaReclamosTest.php`; pestañas y estados en `FiltrosBandejaTest.php`.
- T049: contadores y página de las tres pestañas, 210–235 ms en MySQL local (copia de referencia).
- T050: no se tocó ningún acceso.
