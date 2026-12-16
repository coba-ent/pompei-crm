# Research: respuesta encontrada para preguntas

## R1 — Qué entrega Mercado Libre (probado en producción, sólo lectura, 15/12/2026)

`GET /items/{id}` trae título, precio, `available_quantity`, estado, garantía, variantes y ficha (alto, ancho,
profundidad, cajones, material). `GET /items/{id}/description` trae texto libre con medidas internas y preguntas
frecuentes (factura A, retiro, horario: lunes a viernes 9 a 18:30, sábados 9 a 13:30).
`GET /questions/search?item={id}&api_version=4` trae las preguntas anteriores. Las cuatro publicaciones probadas
respondieron todo. Las 105 preguntas cargadas están vinculadas a un producto.

**Decisión**: consultar en el momento, sin guardar copia: 3 lecturas por pregunta, 3 preguntas por día.
**Descartado**: sincronizar las descripciones (otro dato para mantener al día).

Las claves de ficha de embalaje, SKU, IVA y GTIN no se pasan: no contestan nada y las medidas del paquete confunden.

## R2 — Una respuesta por pregunta

La pregunta tiene un único objeto `answer`; `POST /answers` recibe el `question_id`. La documentación no describe
una segunda respuesta. Máximo 2.000 caracteres. Se limita a 500: la mediana de las respuestas reales es 63 y la
más larga 485.

## R3 — Productos parecidos

**Decisión**: búsqueda propia sobre los productos activos y visibles en ventas (el CRM tiene unos 9.800): palabras
del título, del producto vinculado y de la pregunta, con más peso a las poco frecuentes y un plus por igual tipo de
producto; los 30 mejores. Una consulta de nombres en memoria. El precio de un parecido es el último publicado que
registró el CRM (`precio_publicado`); si falta o está pendiente de subir, no se informa.
**Descartado**: que la IA consulte la base con herramientas (más vueltas, costo y riesgo) y pasarle el catálogo
entero.

"Negro" puede no figurar así en el nombre ("NG", "wengue"): las equivalencias de color van en la configuración y se
ajustan con el examen. Wengue no es negro: la equivalencia sirve para encontrar, no para afirmar.

## R4 — Que no invente

**Decisión**: dos barreras. (1) La instrucción: sólo con las fuentes numeradas, citando textual. (2) Una
comprobación por código, que no depende de la IA: citas literales, números presentes en las fuentes citadas,
contacto, promesas, cantidades, largo (FR-008). **Descartado**: una segunda IA que revise; cuesta más y no garantiza
nada.

La cita se compara normalizada (minúsculas, sin tildes ni signos, espacios simples). Los números se comparan como
valores: `80`, `80,0` y `80 cm` son iguales.

Límite conocido: no detecta una conclusión equivocada con datos correctos ("te sirve para esa grifería"). Para eso
están el examen y la revisión de la persona.

## R5 — Reglas que no se comparten con post-venta

"Una persona contestó en las últimas 24 h", "caso ya atendido" y "derivada" no aplican: cada pregunta nueva
necesita su propia respuesta. Sí aplican riesgo y cierre.

## R6 — Respuestas anteriores

Sólo las de personas: se descartan las firmadas "Pompei sanitarios griferias y muebleria de baño" (72 de 448, el
contestador automático) y las bloqueadas. Las últimas 20, con su fecha. El código rechaza una respuesta sobre stock,
precio o ingresos cuya única cita sea de este tipo.

## R7 — Modelo y costo

Mismo proveedor y clave. Modelo propio en la configuración, por defecto el actual. Pedido estimado: 4.000 a 6.000
tokens de entrada y 300 de salida, dentro de SC-005. El examen mide el costo real y confirma el modelo.

## R8 — Examen

Datos en la carpeta privada, fuera de git: `historial.jsonl` (ya está) y `publicaciones.jsonl` (101 publicaciones,
una bajada de sólo lectura). Cada pregunta se arma sólo con respuestas anteriores a ella. Las de stock y precio se
apartan del puntaje. El reporte pone lado a lado pregunta, respuesta real, propuesta y fuentes; lo reviso yo y marco
correcta, incorrecta o inventada.

La publicación de hoy puede ser distinta de la de entonces: una diferencia por ese motivo se anota aparte.
