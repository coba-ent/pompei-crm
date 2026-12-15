# Estudio del historial de mensajes de Mercado Libre (paso 2 del plan del bot)

**Fecha**: 14/12/2026 · **Fuente**: cuenta real de Pompei, leída en modo sólo lectura (sin marcar nada
como leído) · **Plan**: ver `decisiones-pendientes.md` §"Plan del bot — 14/12/2026".

> Los datos crudos (con nombres, CUIT, direcciones y teléfonos de compradores) quedan **sólo en la
> máquina local**, fuera de git, en `Desktop/contagram/datos_privados_bot_ml/`. Este informe está
> anonimizado: los ejemplos están parafraseados y sin datos personales.

## 1. Qué se leyó

| Fuente | Período | Volumen |
|---|---|---|
| Preguntas (pre-venta) | 30/04/2026 → 14/12/2026 | 448 preguntas (447 respondidas, 1 pendiente) |
| Mensajes post-venta | órdenes del 17/06/2026 → 09/12/2026 | 1.402 packs consultados, **132 con mensajes**, 675 mensajes (409 del comprador, 266 de Pompei) |

Sólo ~9 % de las ventas termina con una conversación. El volumen real es bajo (≈ 3–4 conversaciones
post-venta por semana), así que el valor del bot no está en ahorrar horas sino en **contestar al
instante cuando no hay nadie**.

Archivos locales (fuera de git): `extraer.php` (extracción), `historial.jsonl` (datos),
`post_venta_legible.txt` / `preguntas_legible.txt` (lectura humana) y `clasificacion_manual.py` (la
etiqueta de cada una de las 132 conversaciones; es la base del **examen** del paso 3).

## 2. Mensajes post-venta: los casos

Las 132 conversaciones se leyeron **una por una** y se les asignó un motivo principal (y secundarios
cuando una conversación tiene dos temas, p. ej. factura y después un faltante).

| Caso | Conversaciones (principal / total) | % del total | Cómo contesta Pompei hoy | 1ª respuesta (mediana · p75) |
|---|---|---|---|---|
| **Pide factura** | 49 / 52 | 39 % | "Buenas, te dejamos por acá" + PDF adjunto | 13 h · 44 h (hasta el PDF: 17 h · 68 h) |
| **Indicaciones de entrega** (horario, timbre, "no estoy el lunes") | 20 / 20 | 15 % | "Perfecto, damos aviso a cadetería" | 12 h · 19 h |
| **¿Cuándo llega? / no llegó** | 16 / 16 | 12 % | Estado del envío: "en camino", "llega hoy 17 a 21 h", "figura entregado" | 1 h · 12 h |
| **Producto dañado** (vidrio roto, pintura saltada, bisagra doblada) | 13 / 15 | 11 % | "Lamentamos… confirmanos en qué dirección lo recibiste" → ver §2.1 | 5 h · 15 h |
| **Instalación** (cómo se cuelga el botiquín, qué tornillos) | 7 / 8 | 6 % | "Tornillos N° 8 y tarugos, no vienen incluidos" (hay un instructivo largo) | 19 h · 118 h |
| Producto equivocado / falta una unidad o pieza | 5 / 6 | 5 % | Caso a caso | — |
| Cambio de modelo / medida / arrepentimiento | 4 / 5 | 4 % | Caso a caso | — |
| Consultas de producto después de comprar | 5 / 5 | 4 % | Caso a caso | — |
| Pide embalaje extra | 3 / 3 | 2 % | "Despachamos con tergopor / embalaje extra" | — |
| Iniciadas por Pompei (reseña, retiro en sucursal, falta de stock) | 6 / 6 | 5 % | — | — |
| Compra duplicada | 2 / 2 | 2 % | Caso a caso | — |
| Garantía de fábrica | 1 / 1 | 1 % | "Llamá al service de la marca, te paso la factura" | — |
| Reclamo conflictivo (amenaza de denuncia) | 1 / 1 | 1 % | Caso a caso | — |

**Los tres casos que nombró el usuario (factura, entrega, dañado) son el 62 % de las conversaciones**
(82 de 132 por motivo principal). Con "¿cuándo llega?" se llega al 74 %.

**Horario**: el 47 % de los primeros mensajes del comprador (60 de 129) llega fuera de lunes a
viernes de 9 a 18 h, y las respuestas de Pompei se concentran entre las 9 y las 11 h. Es la ventana
que el bot cubre.

### 2.1 Cómo resuelve Pompei un producto dañado (el flujo real)

1. Pide disculpas y **pide la dirección donde lo recibió** (casi siempre es lo primero que contesta).
2. Si es **CABA / GBA**: cambio por **cadetería privada** en el día (franja 17–21 h); el comprador
   entrega el dañado en la caja y recibe uno nuevo.
3. Si es **interior**: le pide que inicie desde la compra "Necesito ayuda" indicando **producto y
   embalaje dañados**, para que Mercado Libre gestione el cambio.
4. Excepcionalmente, si el comprador prefiere arreglarlo, se le reintegra el repuesto (p. ej. el vidrio).

El texto propuesto por el usuario ("indicanos en qué dirección… dentro de las 24 h nos comunicamos")
**coincide con el paso 1**, que es justamente lo único que no depende de la zona. Por eso conviene que
el bot **no prometa un cambio**: sólo pide la dirección y avisa que vuelve una persona.

### 2.2 Factura: lo que hay que saber

- Es el caso más repetido y el más lento: mediana de 17 h hasta el PDF, p75 de **68 h**, y 6 pedidos
  sin PDF dentro de la conversación. Hay compradores que lo piden **dos o tres veces**.
- Muchos ya traen los datos en el mensaje: Factura A + razón social + CUIT + condición de IVA.
- 4 de 52 terminaron con una corrección (condición de IVA distinta a la de los datos de facturación de
  ML, otro titular, un CUIT con un dígito de menos, "necesito la factura con CAE").
- El texto del usuario promete "en menos de 48 h": **hoy uno de cada cuatro pedidos tarda más que eso**.
  Antes de activarlo, administración tiene que poder cumplirlo.

### 2.3 Indicaciones de entrega: ojo con el tipo de envío

"Ya fue comunicado a cadetería" es cierto cuando el envío es por **cadetería propia (Flex)**. Cuando
es **Mercado Envíos**, Pompei no puede cambiar el día y contesta otra cosa ("si no te encuentran,
vuelven a pasar al día siguiente"). El bot necesita **dos textos** según el tipo de envío de la venta,
que el CRM ya conoce. Los cambios de dirección van siempre a una persona.

## 3. Reglas que salen de los datos (para el diseño del bot)

1. **Mercado Libre borra teléfonos, mails y links** de los mensajes (pasó varias veces: Pompei tuvo que
   escribir números con símbolos en el medio). El texto del bot no puede incluir datos de contacto.
2. **Los compradores escriben en ráfagas** (foto + 3 o 4 mensajes seguidos). El bot tiene que esperar a
   que termine la ráfaga y contestar **una sola vez** por caso y conversación, no una vez por mensaje.
3. **Mensajes que son sólo una foto** no se pueden clasificar: se espera el texto.
4. **Si una persona ya contestó** en esa conversación hace poco, el bot no interviene.
5. **Mensajes de cierre** ("gracias", "llegó perfecto", "ok"): no se contestan.
6. **Enojo, amenazas, "denuncia", "estafa", "devolución rechazada"**: siempre a una persona, sin
   respuesta automática.
7. Una conversación puede cambiar de tema días después (factura → "falta una unidad"): el bot evalúa
   cada mensaje nuevo, pero nunca repite el mismo caso dos veces.

## 4. Preguntas (pre-venta)

- **Respuestas humanas**: 369, mediana **30 minutos**, p75 3 h. La mitad de las preguntas (224 de 448)
  llega fuera de horario.
- **Ya hay un contestador automático**: 72 respuestas firmadas *"Pompei sanitarios griferias y
  muebleria de baño."*, contestadas en menos de un minuto, **10 por mes exactas** desde mayo (parece una
  herramienta con un cupo mensual, probablemente la de respuestas con IA de Mercado Libre — a confirmar
  con Pompei). Su calidad es despareja: varias repiten la pregunta, alguna no contesta lo que se
  preguntó ("¿es pesado?" → "es de la marca Pompei") y en un caso una persona tuvo que corregirla.
- **Temas** (aproximado por palabras clave, se superponen): medidas 102, stock/color/variantes 105,
  compatibilidad con griferías y repuestos FV/Ferrum 62, instalación y uso 42, material 26, precio y
  forma de pago 16, envío 15, factura 2.
- **Conclusión**: las preguntas dependen del catálogo (medidas exactas, compatibilidades, qué hay en
  stock), no se resuelven con un texto fijo de "derivar", y hoy ya se contestan rápido. **Quedan fuera
  del primer alcance del bot.** Lo que sí hay que resolver antes del modo automático (paso 5) es qué es
  ese contestador y apagarlo o coordinarlo, para que no contesten dos.

## 5. Catálogo de casos propuesto (v1, para que Pompei apruebe)

| # | Caso | Ejemplos de cómo llega | Texto propuesto | Acción en el CRM | ¿Quién? |
|---|---|---|---|---|---|
| 1 | Pide factura | "necesito factura A, CUIT …", "me pasás la factura?", "no encuentro la factura" | "Hola, ¿cómo estás? Ya solicitamos tu factura. En menos de 48 horas te la dejamos por este medio. ¡Gracias!" | Marca "factura pedida por el comprador" en la venta, con los datos fiscales que escribió (para que una persona los verifique) | **Bot** |
| 2a | Indicaciones de entrega — cadetería propia | "estoy hasta las 17", "no anda el timbre", "entregar después de las 14" | "¡Genial! Tomamos tus indicaciones, ya fueron comunicadas a cadetería. ¡Gracias!" | Guarda la indicación en la venta, visible para quien despacha | **Bot** |
| 2b | Indicaciones de entrega — Mercado Envíos | ídem | "¡Gracias por avisarnos! El envío lo gestiona Mercado Envíos: si no pueden entregarlo, vuelven a pasar al día siguiente." | Ídem | **Bot** (texto a aprobar) |
| 3 | Producto dañado | "llegó roto el vidrio", "vino con la pintura saltada" (+ foto) | "Lamentamos mucho que el producto haya llegado así. Para avanzar, indicanos en qué dirección y localidad lo recibiste, y dentro de las 24 horas nos comunicamos nuevamente." Si no mandó foto, se agrega: "Si podés, envianos también una foto del producto y del embalaje." | Marca "pendiente de cambio" en la venta | **Bot** + sigue persona |
| 4 | ¿Cuándo llega? | "a qué hora llega?", "no llegó" | Estado real del envío (en camino / llega hoy / entregado) | — | **Sugerencia** primero; "figura entregado y no llegó" → persona |
| 5 | Instalación de botiquín | "¿cómo se cuelga?", "¿qué tornillos lleva?" | "Va amurado con tornillos N° 8 y tarugos (no vienen incluidos)…" | — | **Sugerencia** (depende del producto) |
| 6 | Embalaje extra | "por favor embálenlo bien" | "¡Sí! Lo despachamos con embalaje extra." | Nota en la venta para despacho | Sugerencia (bajo volumen) |
| — | Todo lo demás (equivocado, faltante, cambio de modelo, garantía, reclamo, duplicada, consultas) | — | Sin respuesta automática | Queda pendiente para una persona | **Persona** |

## 6. Preguntas para Pompei — respuestas (14/12/2026)

Contestó el usuario por Pompei las preguntas 1, 3 y 6. Para las demás se toma un **valor provisorio**
(sirve para el modo sugerencia, donde una persona revisa antes de enviar); las preguntas siguen
**abiertas** y el usuario las va a hacer a Pompei. Ninguna provisoria se usa en modo automático sin
confirmar.

| # | Pregunta | Respuesta | Estado |
|---|---|---|---|
| 1 | **Factura**: ¿administración puede cumplir siempre "menos de 48 h"? (hoy el p75 es 68 h) | **Sí.** Se mantiene el texto "en menos de 48 horas". | ✅ Confirmada |
| 2 | **Entrega**: ¿aprueban el texto 2b para Mercado Envíos? ¿Hay otras formas de envío además de cadetería propia y Mercado Envíos? | Provisorio: se usa el texto 2b tal cual; se asume que sólo existen cadetería propia (Flex) y Mercado Envíos. Si la venta tiene otro tipo de envío, el bot no contesta (va a una persona). | ⏳ Abierta |
| 3 | **Dañado**: ¿el bot pide también una foto si el comprador no la mandó? | **Sí.** Si la conversación no tiene foto, el texto agrega el pedido de foto (ver catálogo, caso 3). | ✅ Confirmada |
| 4 | **Instalación**: ¿aprueban el texto de tornillos N° 8 para todos los botiquines? | Provisorio: se usa sólo como **sugerencia** y sólo para botiquines; otros productos van a una persona. | ⏳ Abierta |
| 5 | **Contestador de preguntas**: ¿qué herramienta firma "Pompei sanitarios griferias y muebleria de baño."? | Sin respuesta. No bloquea los pasos 3 y 4 (el bot no toca preguntas pre-venta); **sí bloquea el paso 5**. | ⏳ Abierta |
| 6 | **Horario del bot**: ¿24 h o sólo fuera del horario de atención? | **Las 24 horas.** | ✅ Confirmada |
