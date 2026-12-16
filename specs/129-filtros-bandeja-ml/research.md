# Research

- **R1 — Espera (retirado el 16/12/2026: ahora va por el último mensaje)**: se calcula con una subconsulta (primer mensaje del comprador sin mensaje posterior del negocio).
  Alternativa descartada: guardar la fecha en una columna; suma una migración y otro dato para mantener al día.
- **R2 — Orden**: lo decide el servidor antes que el que manda DataTables, que queda como desempate.
- **R3 — Total del pie**: "filtrado de N en total" contaba lo ya filtrado. Se fija el total real de conversaciones.
- **R4 — Varias palabras**: DataTables ya separa la búsqueda en palabras y exige todas; cada una se busca en todos los
  datos.
- **R5 — Carritos**: el pack del mensaje no es un número de orden; la orden se busca también por `ml_pack_id`.
- **R6 — Acentos**: MySQL encuentra "botiquín" al buscar "botiquin". SQLite no, así que se verifica contra MySQL.
