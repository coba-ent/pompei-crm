# Research: factura adjunta

## R1 — Cómo viaja la factura

**Decisión**: anexo del mensaje post-venta. `POST /messages/attachments?tag=post_sale&site_id={sitio de la cuenta conectada}` (hoy MLA), `multipart/form-data`
con `file`; devuelve `{id}`, que va en `attachments: [id]` del mensaje. Límites: PDF, 25 MB por archivo, 25 anexos,
nombre de hasta 200 caracteres sin `/` ni `\`. Un anexo sin usar se borra a las 48 h.
Fuente: documentación oficial `mensajeria-post-venta` (actualizada 30/11/2026).

**Alternativa**: `POST /packs/{pack}/fiscal_documents` (`cargar-factura`). Es la vía que recomienda ML y avisa sola
al comprador, pero admite **un solo PDF por pack**, de 1 MB, borra todo junto y no es "el mensaje con la factura
adjunta" que pidió el usuario. Queda fuera.

## R2 — Cuándo se sube

**Decisión**: al enviar, no al sugerir. Evita anexos vencidos (48 h), no sube facturas que nadie manda y permite
revalidar. La sugerencia guarda sólo ids de `comprobantes_fiscales`.

Orden: candado → revalidar → generar los PDF → subir todos → enviar el mensaje → registrar. Si falla una subida,
no se llama al envío. La subida se puede reintentar sin riesgo (no notifica a nadie).

## R3 — La factura correcta

Servicio único `FacturasDeLaCompra::para(conversacion)`, que devuelve las facturas o un motivo:

- Ventas: `ordenesDelPack()` → `venta_id`, sin repetir. Una orden sin venta = falta.
- Aprobada: `Venta::comprobanteFiscal->aprobado()` (estado y CAE; ya elige el vigente).
- Nota de crédito: `notasCreditoDebito` con `tipo = credito`.
- Letra: sobre los mensajes del comprador, normalizados (minúsculas, sin acentos), del más nuevo al más viejo, la
  primera que aparezca. `factura|fac|fc` + `tipo` opcional + `a|b|c` entre comillas o no. La **A** suelta sólo
  no cuenta si le sigue nombre, mi, el, la, un, este, tu, otro… (es preposición). Si nombra dos letras, no coincide. "factura a
  nombre de", "factura a mi mail", "factura a la empresa" no cuentan; "factura A a nombre de" sí.
- CUIT: 11 dígitos con o sin separadores, con dígito verificador válido (`App\Rules\CuitValido`), para no confundir
  números de orden. Coincide si es el documento del cliente o si sus 8 dígitos del medio son su DNI.
- Está mal: palabra de corrección (mal, incorrecta, equivocada, corregir, cambiar, rehacer, modificar, error)
  en una frase con "factura", en **cualquier** mensaje del comprador (al implementar se amplió: con sólo la última
  tanda, un "gracias" posterior volvía a habilitar la factura mala). Sólo vale contra facturas aprobadas **antes** de ese mensaje: la
  corregida sí se puede mandar.

Errar hacia "no coincide" sólo cuesta no adjuntar. Las palabras viven en `config/bot_mensajeria.php`.

**Alternativa**: que la IA extraiga letra y CUIT. Se descarta: cuesta, varía entre corridas y el error posible
es mandar una factura que no es.

## R4 — Dónde se engancha

El motor (`MotorDecision`) no cambia y el examen del laboratorio tampoco. `SugeridorMercadoLibre`, con el caso
`factura` ya decidido y seguro, consulta el servicio y cambia variante y adjuntos. Con `no_interviene` por "ya
atendido" (FR-019) sólo actúa si hay factura correcta sin enviar. Si una persona contestó en las últimas 24 h el
motor corta antes de clasificar: en ese caso cubre la revisión periódica (R5), porque la gestión ya está abierta.

Textos: variantes `con_factura` y `con_facturas` en el caso `factura`. `CatalogoCasos` ya valida largo y que no
tengan datos de contacto.

## R5 — Factura aprobada después

**Decisión**: comando `mensajeria:bot-facturas`, cada 5 minutos y sin superponerse, que recorre las gestiones de
factura abiertas. Cubre todos los caminos con el mismo código: emisión individual o masiva, reconciliación de
ARCA, venta creada o vinculada después, bot recién encendido y gestiones anteriores al deploy.

**Alternativa**: observar `ComprobanteFiscal`. Se descarta: mete al bot en el camino de la emisión fiscal
(constitución III) y no cubre la venta vinculada después ni lo anterior al deploy.

Si el pedido seguía sin contestar, la nueva reemplaza a la de las 48 horas y nace con `origen = mensaje`: es la
primera respuesta, se mide y se envía como tal. Sólo es `factura_posterior` si el negocio ya había contestado.

Lo que el comando no puede sugerir no queda mudo: el motivo se calcula al abrir la conversación y se muestra en la
gestión (FR-024).

Son pocas gestiones abiertas a la vez: sin consultas a ML ni a la IA. La bandeja se entera por `touch()` de la
conversación, como en la spec 126.

## R6 — Vigencia de la sugerencia posterior

`scopeVigentes` oculta una sugerencia cuando el negocio habló después, y la posterior nace justamente en ese
estado. Se agrega `origen` (`mensaje` | `factura_posterior`): para la segunda, vigente = sin reemplazar, descartar
ni enviar, y con la gestión de factura abierta. Su `ml_mensaje_id` es el último mensaje del comprador.

El servidor calcula con R3, al mostrarla, si la factura sigue siendo correcta; si no, la pantalla muestra el
motivo en lugar del botón.

`descartarDe()` sólo cierra la gestión que creó esa sugerencia. Para la posterior cierra la de factura abierta.

## R7 — Un segundo mensaje en la misma conversación

`ml_respuestas_enviadas` tiene un índice único por mensaje del comprador contestado con éxito. Se agrega
`posterior` (boolean) y la columna generada pasa a considerar sólo las no posteriores. `enviar()` saltea el control
de "ya fue respondida" **sólo** si la sugerencia es posterior, vigente y lleva factura.

Contra el doble envío: `Cache::lock` (180 s, más que el peor caso de subidas con reintentos) por conversación alrededor de todo el envío (hoy el índice único recién
actúa después de haber llamado a ML). Dentro del candado se vuelve a comprobar que la sugerencia no tenga respuesta.

Rehacer una columna generada difiere entre MySQL y SQLite: se prueba en los dos.

## R8 — El registro local del mensaje

Se guarda con `LEYENDA_ADJUNTO`, igual que los recibidos, y con el id de ML para que el webhook no lo duplique.
Ojo: `ContextoReal::humanoReciente` compara el texto del mensaje con el enviado; hay que sacar la leyenda antes
de comparar, o mandar la factura desde la sugerencia contaría como "una persona contestó" y callaría al bot 24 h.

## R10 — Ver los adjuntos

Comprobado contra la cuenta real el 15/12/2026 (sólo lectura, sin marcar como leído): cada mensaje trae
`message_attachments: [{filename, original_filename, type, size, potential_security_threat, …}]`; `filename` es el id.
`GET /messages/attachments/{filename}?tag=post_sale&site_id=…` devuelve el archivo con su `Content-Type`, también para
los que mandó el negocio y para uno de hace 27 días.

**Decisión**: guardar los datos en `ml_mensajes.adjuntos` y pedir el archivo al verlo, a través del CRM (el token no
puede ir al navegador), con caché privada del navegador de 1 día. No se guarda: son datos de clientes y se consultan
poco. El tipo se toma de una lista permitida, nunca del nombre: sólo JPG, PNG, GIF y PDF van `inline`; el resto, como
descarga, con `nosniff`.

La leyenda "[Adjunto: ver en Mercado Libre]" se sigue guardando en el texto (la usan las tandas del bot y la lista);
la pantalla la oculta cuando puede mostrar el adjunto.

## R9 — Subir archivos por `ClienteMercadoLibre`

Es el punto único de salida (token, sólo lectura, reintentos, historial). Se agrega `subirArchivo()` que reutiliza
el mismo circuito con cuerpo multipart. El historial guarda operación, endpoint y resultado, nunca el contenido.

**Riesgo conocido, ya existente**: si se corta la conexión al enviar el mensaje, el cliente reintenta y podría
duplicarlo. No lo agrega esta spec y no se cambia acá.
