# Research — Spec 132: modo automático general del bot

## D1. Cómo se guarda el modo

- **Decision**: se conserva `ml_bot_configuracion.activo` (bot encendido) y se agrega `automatico` (boolean,
  default false). El modo se deriva: `activo = false` → Apagado; `activo = true, automatico = false` →
  Sugerencias; ambos true → Automático. El modelo expone `modo()` y `automatico()` (= `activo && automatico`), y
  al guardar Apagado se ponen los dos en false, así nunca queda un Automático "dormido". Se borra
  `fuera_horario_activa` (spec 131).
- **Rationale**: `activo` se lee en el encolador, el sugeridor, las facturas posteriores, la 131 y en una veintena
  de tests de apoyo (`PreparaBot`, `PreparaFactura`, `PreparaPregunta`). Una columna `modo` obligaría a tocarlos
  todos sin ganar nada; el estado inválido (`activo = false, automatico = true`) lo evita el guardado y, por las
  dudas, `automatico()` exige los dos. Al desplegar, `automatico` nace en false: se cumple FR-017 sin migrar datos.
- **Alternatives**: columna `modo` string (más limpia pero más cambios, y un `down()` con conversión);
  enum de PHP sobre `activo` (no alcanza para tres estados).

## D2. Dónde se dispara el envío automático

- **Decision**: servicio nuevo `App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomatica` con
  `programar(Sugerencia)` y `resolver(Sugerencia)`, y trabajo `EnviarRespuestaAutomatica` (tries 1). `programar`
  se llama en los tres lugares donde nace una sugerencia con texto listo: `SugeridorMercadoLibre::guardar`
  (post-venta), `SugeridorMercadoLibre::evaluarPregunta` (pregunta con respuesta encontrada) y
  `SugerenciasDeFactura` (factura aprobada después, spec 127), siempre en un try que no afecta la sugerencia.
  `programar` marca `automatica = 'programada'` y despacha el trabajo **después del commit** sin demora.
- **Rationale**: la sugerencia ya nace un minuto después del último mensaje (espera de la tanda); una demora extra
  sólo retrasa. Despachar después del commit evita que el trabajo lea una sugerencia sin guardar. Separar
  `programar`/`resolver` repite el patrón de la 131, que ya está probado, y deja que `resolver` revise todo justo
  antes de enviar (FR-003).
- **Alternatives**: enviar dentro del mismo trabajo que genera la sugerencia (mezcla la IA con el envío y una
  falla de ML podría marcar error la sugerencia); un cron que barra sugerencias listas (más lento, SC-003).

## D3. Qué sale solo (FR-002)

- **Decision**: `RespuestaAutomatica::saleSola(S)` es la única regla, y la misma función arma la lista de la
  pantalla:
  - post-venta: `estado = lista`, `texto_sugerido` no vacío y `modo = automatico` (el sugeridor ya pone
    `automatico` en los casos del catálogo con ese modo y en las facturas adjuntas);
  - pregunta: `caso = 'pregunta'` y `estado = lista`;
  - nunca: `pedida_por` no nulo, `reemplazada_en` no nulo, conversación de compra.
  La respuesta fuera de horario sigue en `RespuestaFueraHorario` (131); sólo cambia su condición de envío.
- **Rationale**: el catálogo ya es la fuente de verdad del modo de cada caso; la lista de la pantalla sale del
  mismo catálogo (casos `automatico` → "sale solo"; `sugerencia` → "sigue siendo sugerencia"; `persona` →
  "siempre una persona"), así no se desincronizan.

## D4. Comprobaciones antes de enviar (FR-003)

En este orden, cada una con su motivo anotado:
1. sigue `programada` (no la resolvió otro trabajo);
2. modo Automático (si no: `no_hizo_falta`, detalle "modo cambiado");
3. sugerencia vigente: misma fila no reemplazada ni descartada y sin respuesta enviada asociada;
4. el último mensaje de la conversación es el `ml_mensaje_id` de la sugerencia y es del comprador; en la factura
   aprobada después (`origen = factura_posterior`, nace cuando el negocio ya contestó) se pide en cambio que esas
   facturas no figuren enviadas (`FacturasDeLaCompra::enviadas`) y que no haya mensajes del comprador posteriores
   a la creación de la sugerencia;
5. conversación no resuelta (spec 130) y no de compra;
6. tope del día (cuenta `enviada` desde las 00:00 de Argentina, más las `enviada` de fuera de horario);
7. sólo preguntas: `GET /questions/{id}` con `status = UNANSWERED` (si falla la consulta: `fallida`);
8. enviar con `EnvioRespuestaMercadoLibre::enviar($conv, texto_sugerido, null, $s->id, adjuntar = trae adjuntos,
   automatica = true)`; resultado `enviada` o `fallida` con el mensaje recortado a 255.

## D5. Respuesta fuera de horario (131) sin interruptor

- **Decision**: en `RespuestaFueraHorario::resolver`, la condición "función encendida" pasa a ser
  `config->automatico()`; si el bot está en Sugerencias anota `simulada` (como hoy con la función apagada).
  `programar` sigue igual (se anota aunque el modo sea Sugerencias, para el estudio). La request y el controlador
  de la tarjeta dejan de recibir `activa`.

## D6. Etiqueta en la bandeja

- **Decision**: la etiqueta pasa a "Respuesta automática del bot" para todo `ml_mensajes.automatica = true`. No
  hace falta columna nueva: el texto de fuera de horario ya se explica solo.

## D7. Último informe guardado (FR-007, FR-015)

- **Decision**: `ml_bot_configuracion.ultimo_informe` (json) y `ultimo_informe_en` (dateTime). Lo escribe
  `mensajeria:bot-informe` cuando corre **completo** (sin `--caso`, con el juez disponible y sin `--sin-ia`): por
  cada caso de "lo que sale solo" (los post-venta automáticos y `pregunta`) guarda medidas, buenas y si cumple el
  criterio. El scheduler lo corre todos los días a las 6:30 con los últimos 30 días (costo del juez: centavos).
- **Rationale**: calcular el informe al abrir la pantalla costaría IA en cada visita y tardaría.

## D8. Informe de lo que salió solo

- **Decision**: clave `automaticas` en `InformeSugerencias::armar`: por caso, conteo de `enviada`, `no_hizo_falta`,
  `tope`, `fallida` y `volvieron` (de las enviadas, conversaciones con un mensaje nuevo del comprador dentro de las
  24 horas siguientes). Una línea por caso en el comando. Las enviadas solas cuentan como "mandada tal cual" en
  los cuadros de siempre (ya pasa: tienen respuesta enviada asociada sin cambios).

## D9. Permisos y pantalla

- **Decision**: el selector reemplaza el switch de `PUT bot` (`bot.guardar`), que pasa a recibir `modo`
  (`apagado|sugerencias|automatico`) en vez de `activo`. Mismo middleware `admin`. Selector como grupo de botones
  (radio) con la lista al lado; confirmación en un modal de Bootstrap con la lista y el estado del informe; Toastr
  con el resultado. Se muestra "Modo cambiado por X el dd/mm hh:mm" con `actualizada_por`/`actualizada_en`.
