# Research — Envío masivo de Ventas a ARCA (spec 109)

**Fase 0** | **Fecha**: 2026-09-20

Decisiones técnicas tomadas antes del diseño. Las cuatro decisiones de producto (concurrencia,
recuperación, filtro, persistencia del lote) ya fueron resueltas por el usuario en `spec.md` §
Clarifications; acá se resuelve **cómo** implementarlas.

---

## Decisión 1 — Extraer el envío individual a un servicio compartido

**Decisión**: crear `App\Services\Arca\EnvioArcaVenta` con un método `enviar(Venta $venta): Resultado`
que contenga el armado del payload fiscal y el manejo de excepciones hoy embebidos en
`VentaController::enviarArca()`. Tanto el endpoint individual como el masivo lo consumen.

**Rationale**: FR-028 exige que el envío masivo produzca, para cada Venta, **exactamente** el mismo
resultado fiscal que el individual. Con dos implementaciones esa garantía es una promesa; con una
sola es un hecho estructural. El proyecto ya tiene evidencia de lo que pasa cuando la lógica fiscal
se duplica: la corrección del DocTipo (14/08/2026) tuvo que centralizarse en
`Cliente::datosFiscalesArca()` justamente porque Ventas y NC/ND la duplicaban.

**Alternativas consideradas**:
- *Que el lote llame internamente al método del controlador*: acoplar un servicio a un controlador
  invierte la dependencia y arrastra el `Request`/`JsonResponse` a una capa que no los necesita.
- *Duplicar el armado del payload en el servicio masivo*: rechazado — es exactamente el error que el
  proyecto ya pagó una vez.

**Riesgo asumido**: es una refactorización sobre código fiscal en producción. Se mitiga con: cambio
puramente mecánico (mover, no reescribir), y los tests existentes de spec 040 deben seguir verdes sin
modificarse. Si algún test de 040 necesita cambiar, es señal de que la extracción alteró el
comportamiento y hay que revisarla.

---

## Decisión 2 — Resolución del conjunto: IDs explícitos vs. filtro

**Decisión**: el front manda **o** `ids[]` (selección individual) **o** `todos_del_filtro: true` con
los mismos parámetros de filtro que usa la tabla. El backend, en el caso `todos_del_filtro`, resuelve
la lista con `queryFiltrada($request)` reutilizando `aplicarFiltros()`, y devuelve los IDs ordenados.

**Rationale**: `aplicarFiltros()` ya es la única fuente de verdad de qué significa cada filtro del
listado (la comparten `data()` y `kpis()`). Reimplementar esa traducción en el servicio masivo haría
que "las 237 ventas" del contador y "las 237 ventas" del envío puedan diferir — inaceptable cuando la
diferencia se mide en comprobantes emitidos.

**Consecuencia de diseño**: la **primera** llamada (previsualización) resuelve el conjunto completo y
devuelve al front la lista definitiva de IDs a procesar. Las tandas siguientes trabajan siempre sobre
IDs explícitos. Así el conjunto queda congelado al momento de confirmar y no puede mutar entre tandas
aunque cambien los datos de fondo.

**Alternativas consideradas**:
- *Re-resolver el filtro en cada tanda con paginación*: rechazado. Si una Venta obtiene CAE en la
  tanda 1 y el filtro es "sin facturar", el conjunto se desplaza entre tandas y se saltean Ventas
  silenciosamente. Es el clásico bug de paginación sobre un conjunto que se modifica a sí mismo.

---

## Decisión 3 — Tandas: estado en el cliente, no en el servidor

**Decisión**: el front mantiene la lista de IDs pendientes y va llamando al endpoint de tanda con los
siguientes 10. El servidor es **stateless**: recibe hasta 10 IDs, procesa, devuelve resultados. No
hay sesión de lote ni tabla de progreso.

**Rationale**: coherente con Q4 (el lote no se persiste). Un lote con estado en servidor exigiría
tabla o cache con TTL, limpieza de lotes abandonados y política de expiración — infraestructura que
no responde ninguna pregunta de negocio que los comprobantes no respondan ya.

**Consecuencia aceptada**: si el usuario cierra el navegador a mitad del lote, las tandas restantes no
se envían. Esto es **deseable**, no un defecto: ante la duda, que no se emita. Lo ya emitido está
registrado en `comprobantes_fiscales` y las Ventas que faltan siguen apareciendo como no facturadas.

**Alternativas consideradas**:
- *Job en cola con polling de progreso*: la opción "correcta" para lotes enormes, pero el usuario pidió
  explícitamente ver el avance en un modal y decidió procesamiento por request. Además introduce
  emisión fiscal ejecutándose sin nadie mirando, que es precisamente la clase de comportamiento que el
  incidente del 04/08/2026 dejó vedada. Descartado.

---

## Decisión 4 — Tamaño de tanda y el trade-off con SC-006

**Decisión**: tanda de **10** Ventas, definida como constante en el servicio
(`EnvioMasivoVentas::TAMANO_TANDA`), con el límite validado en el FormRequest (`max:10`).

**Rationale**: a ~1-3s por solicitud a ARCA, 10 Ventas cierran en ~10-30s. Es el punto donde el
avance sigue siendo perceptible sin multiplicar round-trips HTTP. Con 25 el usuario quedaría hasta
75s sin señal, incumpliendo SC-006.

**Honestidad sobre SC-006**: dentro de una tanda no hay forma de reportar avance parcial con una
respuesta HTTP atómica. En el peor caso (10 Ventas lentas) el usuario puede pasar ~30s sin que el
contador cambie. Se mitiga mostrando la tanda en curso como "procesando" con las Ventas concretas
que la componen, de modo que la interfaz nunca se ve congelada aunque el contador no avance. Si en
uso real resultara insuficiente, bajar la constante a 5 es un cambio de una línea.

---

## Decisión 5 — Corte por indisponibilidad de ARCA

**Decisión**: `ArcaNoDisponibleException` **corta la tanda** en el punto donde ocurre. El servicio
devuelve los resultados obtenidos hasta ahí más un flag `arca_no_disponible: true`; el front detiene
el encadenado y ofrece "Reintentar las no enviadas". Un `ArcaRechazoException`, en cambio, es un
resultado **individual** y el bucle continúa.

**Rationale**: la distinción ya existe en el dominio (`ArcaRechazoException` vs.
`ArcaNoDisponibleException`, spec 034) y es exactamente la que separa "esta Venta tiene un problema"
de "el servicio está caído". Seguir intentando contra un servicio caído no agrega información y
retrasa el corte.

---

## Decisión 6 — Concurrencia: impedir el doble disparo del mismo lote

**Decisión**: doble barrera.
1. **Front**: el botón de confirmación se deshabilita al arrancar y el modal de progreso bloquea la
   acción mientras hay tandas en vuelo (cubre FR-024 en el caso realista: doble clic).
2. **Servidor**: la barrera real es FR-027 — cada Venta se reevalúa con `puedeEnviarseAArca()`
   inmediatamente antes de emitir. Si dos lotes solapados incluyen la misma Venta, el segundo la
   descarta porque ya tiene CAE aprobado.

**Rationale**: una guarda de UI sola es insuficiente (dos pestañas, dos usuarios). Un lock distribuido
sería infraestructura nueva para un caso que la reevaluación ya cubre de forma más fuerte: la
verificación se hace contra el estado real, que es la única fuente confiable.

**Ventana residual reconocida**: entre el `puedeEnviarseAArca()` y la respuesta de ARCA hay
milisegundos donde dos procesos podrían colarse. Cerrarla del todo exigiría bloqueo pesimista sobre
la fila (`lockForUpdate`) sostenido durante una llamada SOAP de segundos — un lock de fila abierto
durante una operación de red, que es peor remedio que enfermedad. Se acepta la ventana: requiere dos
envíos simultáneos sobre la **misma** Venta, iniciados manualmente, en el mismo instante.

---

## Decisión 7 — Reutilizar el patrón de selección de Productos, sin generalizarlo aún

**Decisión**: portar la mecánica de selección de `productos.js` a `ventas.js` como código propio del
módulo, **sin** extraer todavía un componente compartido.

**Rationale**: con dos usos no hay evidencia suficiente sobre qué es realmente común. Productos tiene
acciones masivas múltiples con un modal genérico de acciones; Ventas tiene una sola acción con un
modal de progreso propio. Una abstracción prematura acá se pagaría con un componente parametrizado
para dos casos que sólo comparten la mitad del comportamiento. FR-008 pide **equivalencia de
comportamiento para el usuario**, no unificación de código.

**Deuda declarada**: si aparece un tercer listado con selección múltiple, extraer
`resources/js/seleccion-tabla.js` con los tres casos a la vista. Queda anotado como pendiente en el
doc principal.

---

## Decisión 8 — Permisos

**Decisión**: reutilizar el permiso `ventas.ver` que ya gobierna el listado y el envío individual
(spec 040). Sin permiso nuevo.

**Rationale**: la acción masiva no habilita nada que el usuario no pudiera hacer de a una. Un permiso
separado sugeriría que el envío masivo es una capacidad distinta, cuando es la misma capacidad con
otra ergonomía. Si el negocio quisiera restringir el envío masivo sin restringir el individual, sería
una decisión de producto propia y una spec propia.
