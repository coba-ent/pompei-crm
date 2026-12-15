# Tasks: Bandeja de Mercado Libre con venta asociada

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md), [contracts/bandeja-api.md](contracts/bandeja-api.md)

**Tests**: sí (integración externa con ML; constitución IV y quickstart).

## Phase 1: Setup

- [X] T001 Crear rama `124-bandeja-ml-venta-asociada` y carpeta de spec (hecho en la cadena)

## Phase 2: Foundational

- [X] T002 Migración `database/migrations/2026_12_14_000001_add_ml_pack_id_to_ml_ordenes_table.php`: columna `ml_pack_id` string(40) nullable indexada + backfill por bloques desde `payload.pack_id` (R5)
- [X] T003 [P] Migración `database/migrations/2026_12_14_000002_add_indices_novedades_mensajeria.php`: índices en `ml_mensajes.created_at` y `ml_conversaciones.updated_at` (R2)
- [X] T004 Agregar `ml_pack_id` a `$fillable` de `app/Models/Integraciones/MercadoLibreOrden.php` y completarlo en `app/Services/MercadoLibre/TraductorOrdenes.php` desde `pack_id` (R5)
- [X] T005 Agregar a `app/Models/Integraciones/MercadoLibreConversacion.php` el método `ordenesDelPack()` (consulta `ml_order_id = pack OR ml_pack_id = pack`) y `recalcularEstado()` con las reglas de FR-004

## Phase 3: User Story 1 — Ver lo que llega, en tiempo real (P1) 🎯 MVP

**Independent test**: notificación simulada → aparece sola en ≤ 5 s; respuesta desde ML → Respondida.

- [X] T006 [US1] Test `tests/Feature/Mensajeria/RecepcionRespuestasTest.php`: pregunta nueva; misma pregunta re-notificada con `answer` → mensaje `{id}-r` una sola vez y estado Respondida; pregunta `DELETED` → Cerrada; post-venta con mensaje del vendedor → Respondida; pack de carrito vinculado por `ml_pack_id`; nickname de pregunta vía `/users/{id}` y de post-venta desde la orden
- [X] T007 [US1] `app/Services/MercadoLibre/Mensajeria/RecepcionMensajeMercadoLibre.php`: extraer `registrarPregunta(array $datos)` y `registrarMensajesPost(array $mensajes)` públicos (los usa también el importador); pregunta repetida ya no se descarta: registra respuesta y recalcula estado; vincular orden por `ordenesDelPack()`; completar `comprador_nickname` (R3, R5, R7); agregar " [Adjunto: ver en Mercado Libre]" al texto si el mensaje trae adjuntos (Edge Cases); estado `respondida` cuando el último mensaje es del negocio
- [X] T008 [US1] `app/Services/MercadoLibre/Mensajeria/EnvioRespuestaMercadoLibre.php`: respuesta a pregunta guardada con `ml_id = "{question_id}-r"` (data-model)
- [X] T009 [US1] Reactivar el cuerpo de `app/Http/Controllers/Integraciones/MercadoLibreMensajeriaWebhookController.php` y actualizar su docblock
- [X] T010 [US1] Test `tests/Feature/Mensajeria/ActualizacionesTiempoRealTest.php`: mensaje con `enviado_en` viejo guardado después del cursor aparece; cambio de estado sin mensaje nuevo aparece; `pendientes` correcto; sin `desde` no lista
- [X] T011 [US1] `app/Http/Controllers/Mensajeria/ConversacionController.php::actualizaciones()`: cursor por `created_at`/`updated_at` con 2 s de solapamiento, `pendientes` y `comprador` (contrato); `datatable` muestra `comprador_nickname` o el nombre de la orden
- [X] T012 [US1] `resources/views/elements/sidebar.blade.php`: `$bandejaMlVisible` real (sin `false &&`), ítem "Mensajes de Mercado Libre"; actualizar comentario
- [X] T013 [US1] `resources/js/mensajeria.js`: `POLL_MS = 5000`; dedupe por id; append de mensajes nuevos al chat abierto sin re-render completo ni tocar el textarea; recarga de la tabla manteniendo página/selección; resaltado de la fila nueva; toast "Nuevo mensaje de {comprador}" sólo para mensajes del comprador; título `(N) Mensajería` con `pendientes`; primera carga sin listas
- [X] T014 [US1] Test de acceso `tests/Feature/Mensajeria/AccesoBandejaTest.php`: sin `mensajeria.ver` → 403 en `/mensajeria`, `contexto` y `envio`; con permiso, el sidebar muestra el ítem

## Phase 4: User Story 2 — Venta asociada (P1)

**Independent test**: "Ver venta" en una post-venta con venta → panel completo y "Abrir venta".

- [X] T015 [US2] Test `tests/Feature/Mensajeria/ContextoConversacionTest.php`: con venta (cliente, items, cobrado/saldo/estado, comprobante fiscal, remitos, url); orden sin venta; pack no sincronizado (`sincronizada=false`); carrito con dos órdenes; vincula `ml_orden_id` si faltaba
- [X] T016 [US2] `app/Services/MercadoLibre/Mensajeria/ContextoConversacion.php` (nuevo): `paraPostVenta()` según contrato, usando `Venta::cobrado()`, `aCobrar()`, `estadoCobro()`, `estadoArca()`, `comprobanteFiscal`, `remitos.transportista`, `cliente`, `vendedor`
- [X] T017 [US2] Test `tests/Feature/Mensajeria/ContextoConversacionTest.php`: estado traducido, seguimiento, falla de ML → `error` en el ítem con 200
- [X] T018 [US2] `ContextoConversacion::envios()` + rutas `mensajeria.contexto` y `mensajeria.envio` en `routes/web.php` (grupo `mensajeria.ver`) + métodos `contexto()` y `envio()` en `ConversacionController`
- [X] T019 [US2] `resources/views/mensajeria/index.blade.php`: botón "Ver venta"/"Ver producto" en la cabecera + `offcanvas-end` `#mensajeria-contexto`; estilos acotados
- [X] T020 [US2] `resources/js/mensajeria.js`: abrir panel, pintar post-venta (secciones por orden, `escapeHtml`, montos `$ 1.234,56`), luego pedir `envio` y completar la sección con "Consultando a Mercado Libre…" / aviso de error

## Phase 5: User Story 3 — Producto de una pregunta (P2)

- [X] T021 [US3] Test `tests/Feature/Mensajeria/ContextoConversacionTest.php`: vinculada (producto, stock, precio publicado, tipo, logística, url), sin vincular, compras anteriores (máx 10, desc, con/sin venta)
- [X] T022 [US3] `ContextoConversacion::paraPregunta()` según contrato
- [X] T023 [US3] `resources/js/mensajeria.js`: pintar panel de pregunta

## Phase 6: User Story 4 — Historial de 30 días (P2)

- [X] T024 [US4] Test `tests/Feature/Mensajeria/ImportarHistorialTest.php`: preguntas paginadas hasta la fecha de corte con respuestas; packs de órdenes recientes con `mark_as_read=false` (assert sobre la URL); segunda corrida sin altas; fallas contadas; sin cuenta → código 1
- [X] T025 [US4] `app/Services/MercadoLibre/Mensajeria/ImportadorHistorialMensajeria.php` (nuevo) reutilizando `registrarPregunta`/`registrarMensajesPost`
- [X] T026 [US4] `app/Console/Commands/ImportarHistorialMensajeria.php` (`mensajeria:importar-historial {--dias=30}`) con el resumen del contrato

## Phase 7: Respuesta manual e IA

- [X] T027 Test en `tests/Feature/Mensajeria/RespuestaAgenteTest.php`: pack con `conversation_status.path` `/conversations/{type}` → POST a esa ruta con `to` = agente MLA; sin ese segmento → ruta estándar; la lectura previa lleva `mark_as_read=false`
- [X] T028 `EnvioRespuestaMercadoLibre::enviarPostVenta()`: lectura previa del pack y elección de ruta/destinatario (R8)
- [X] T029 [P] `ConversacionController::index()` pasa `$botActivo`; `index.blade.php` renderiza el bloque de sugerencias sólo si está activo y el JS no lo usa si no existe (R11); test en `AccesoBandejaTest`

## Phase 8: Polish

- [X] T030 Correr `php artisan test --filter=Mensajeria` y la suite de MercadoLibre; comparar fallas contra la línea de base (21 preexistentes, 5 por el webhook apagado que ahora deben pasar o ajustarse)
- [X] T031 `npm run build` y validación en navegador local según quickstart (sin escribir a ML real)
- [X] T032 Revisar que `docs/documentacion_principal_crm.md` §6.5 y `docs/modelo_datos.md` reflejen lo implementado

## Dependencies

- Phase 2 → todas. US1 (T007) antes de US4 (reutiliza sus métodos). US2 y US3 comparten `ContextoConversacion` y el offcanvas (T019): US2 primero.
- Paralelizables: T003; T029 con US3.

## Implementation Strategy

MVP = Phase 2 + US1 (bandeja prendida y en tiempo real) + US2 (venta asociada), que es exactamente el pedido
de Pompei. US3 y US4 completan el arranque.

## Resultado de la implementación (14/12/2026)

- Tests del módulo: 59 pasan (26 nuevos en `tests/Feature/Mensajeria/` + los de specs 032/033). Los 5 de
  specs 032/033 que fallaban por el webhook apagado ahora pasan.
- Suite de Mercado Libre: 25 fallas, **las mismas** que en la línea de base (`b71fa7cb`, comparado en un
  worktree aparte) — ninguna nueva.
- Navegador local (base `contagram_vps_clon`, con conversaciones de demostración que después se borraron):
  la lista y el chat abierto se actualizan solos sin recargar y sin perder el borrador; la conversación
  nueva queda resaltada; título "(3) Mensajería"; panel "Ver venta" y "Ver producto" completos; la
  consulta del envío falló en local (sin acceso a ML) y mostró el aviso previsto.
- Ajustes surgidos al probar: el panel lista los productos como renglones (la tabla del template no
  entraba), traduce el estado de la orden de ML (`paid` → Pagada), no muestra "(APODO)" sin nombre, el
  unitario mostrado es el final (subtotal ÷ cantidad, cierra contra el subtotal) y el panel no oscurece
  la pantalla (el chat sigue usable al lado).
- Webhook: los topics ajenos (órdenes, ítems) se ignoran sin auditar — la callback URL de ML es una sola.
- Pendiente para producción (con OK del usuario): deploy + `php artisan mensajeria:importar-historial --dias=30`.
