# Research — Spec 123: Agenda, horario de trabajo y bloqueos

## D1 — Tablas propias, no settings sueltos
- **Decision**: `agenda_franjas` (dia_semana 1=lunes…7=domingo, hora_desde, hora_hasta) y
  `agenda_bloqueos` (fecha_desde, fecha_hasta, hora_desde/hora_hasta nullable = todo el día, motivo,
  origen `manual|feriado_nacional`, creado_por_id). La migración siembra lun–sáb 08:00–13:30.
- **Rationale**: varias franjas por día (FR-001) no entran cómodas en una tabla de settings clave/valor;
  los bloqueos tienen rango y franja como las planificaciones (spec 120), y se filtran por solapamiento
  con el mismo criterio.
- **Alternatives**: JSON en `configuracion` (más difícil de validar y consultar); bloqueos como
  planificaciones de tipo "bloqueo" (mezclaría estados, ventas y trabajos con algo que no los tiene).

## D2 — La regla vive en un servicio único
- **Decision**: `App\Services\Planificaciones\DisponibilidadAgenda::problemas(fecha, fechaHasta, hora,
  horaHasta): array` devuelve la lista de mensajes (vacía = disponible). Lo llama una closure en
  `ReglasPlanificacion::alta($prefijo)` → así lo usan el alta (POST planificaciones), la edición (PUT,
  incluido el arrastre del Calendario) y el bloque `planificacion[...]` de `POST ventas` sin código extra.
  El error se asocia al campo `fecha` (o `hora` si el problema es de horario) para que el modal lo
  muestre en el lugar.
- **FR-013 (no revalidar si no se movió)**: `UpdatePlanificacionRequest` pasa la planificación actual a la
  regla; si fecha, fecha_hasta, hora y hora_hasta normalizados coinciden con los guardados, no se valida
  disponibilidad. `PATCH estado` no pasa por la regla (ya era así).
- **Normalización**: se usa `CrearPlanificacion::normalizar()` (spec 120) antes de evaluar, para que
  "Todo el día" (`hora` null) y fecha hasta vacía se interpreten igual que al guardar.

## D3 — Algoritmo
Para cada día `d` del rango [fecha, fechaHasta] (máx. 31, spec 120):
1. `franjas(d)` = franjas de su día de la semana. Si la semana entera no tiene franjas → se saltea la
   regla de horario (FR-014).
2. Sin franjas ese día → "El {domingo} no se trabaja".
3. Con hora: intervalo = [hora, hora_hasta ?? hora]. Tiene que existir una franja con
   `desde <= inicio` y `fin <= hasta` (para el punto, `desde <= hora < hasta`). Si no → "{Martes 23/12}:
   fuera del horario de trabajo (de 08:00 a 13:30[ y de …])".
4. Bloqueos que cubren `d` (`fecha_desde <= d <= fecha_hasta`): uno de día entero → rechazo; uno con
   franja → se superpone con el intervalo de la planificación (o con cualquier franja de la jornada, si
   es "Todo el día") → rechazo "El 24/12/2026 está bloqueado de 10:00 a 13:30: Víspera de Navidad".
5. Se devuelve el **primer** problema por día y como máximo 3 en total (mensaje corto).
- Superposición de intervalos `[a1,a2)` y `[b1,b2)`: `a1 < b2 && b1 < a2`; un punto `[h,h]` se trata como
  `[h, h+1min)`.

## D4 — Calendario
- **Horario**: `businessHours` de FullCalendar (acepta un array de `{daysOfWeek, startTime, endTime}`, uno
  por franja) + `eventConstraint: 'businessHours'` sólo para el arrastre a franjas horarias; además el PUT
  vuelve a validar en el servidor y, si rechaza, `info.revert()` (ya existe).
  `businessHours` se entrega en la página (variable de config) — cambia poco; si se edita el horario hay
  que recargar el Calendario (aceptable).
- **Bloqueos**: segunda fuente de eventos `GET calendario/bloqueos?start&end` con `display: 'background'`,
  color rojo (`#dc2626`) y el motivo como título (FullCalendar 5 escribe el título de los eventos de fondo
  dentro de la celda). Si en la vista Mes el título no se ve, se agrega con `eventContent` para los de
  `extendedProps.tipo === 'bloqueo'` (a verificar en el recorrido). Click sobre el fondo de un bloqueo no
  dispara `eventClick` en FullCalendar: el bloqueo se abre desde un listado "Bloqueos" (botón) o con
  `dateClick` sobre un día bloqueado, que ofrece "Ver bloqueo" en vez de dar de alta.
- **Botones**: "Bloquear días" y "Cargar feriados" junto a "Nueva Planificación", visibles con
  `planificaciones.crear`.

## D5 — Feriados nacionales
- **Decision**: `GET calendario/feriados?anio=2027` hace de proxy a
  `https://api.argentinadatos.com/v1/feriados/{anio}` (timeout 10 s, cache 1 día) y devuelve
  `[{fecha, nombre, tipo, ya_bloqueado}]`; el front muestra la lista con checkboxes (puentes
  desmarcados) y `POST calendario/bloqueos/feriados` crea los elegidos con `origen=feriado_nacional`,
  salteando fechas con bloqueo de día entero existente. Respuesta verificada el 10/12/2026:
  `[{fecha:"2026-01-01", tipo:"inamovible", nombre:"Año nuevo"}, …]`, tipos `inamovible|trasladable|puente`.
- **Rationale**: proxy por el servidor (sin CORS, cacheable, se puede testear con `Http::fake`).
- Falla (timeout/HTTP≠200/JSON inválido) → 502 con mensaje "No se pudo obtener la lista de feriados".

## D6 — Configuración → Agenda
- Pestaña nueva `data-tab-clave="agenda"` en `configuracion/index.blade.php` (gate `admin`, como el resto
  de la pantalla). Una fila por día con sus franjas (inputs de texto HH:MM con el mismo `normalizarHora`
  que Planificaciones, regla del proyecto: nada de `type="time"`), "＋ Agregar franja", quitar franja, y un
  único "Guardar" que manda la semana entera (`PUT configuracion/agenda`) — reemplaza todas las franjas en
  una transacción. Respuesta con `fuera_de_horario` (cantidad de planificaciones pendientes futuras que
  quedaron fuera) para el aviso de FR-004.

## Riesgos
- **Datos productivos**: la regla sólo actúa al crear o mover; las 9 planificaciones pendientes de
  producción no se tocan. Al deployar se verifica cuántas quedan fuera del horario por defecto (sólo
  lectura) para avisarle al usuario.
- **MySQL vs SQLite**: comparaciones de fechas y horas como texto `HH:MM` normalizado; sin funciones de
  fecha específicas de motor.
