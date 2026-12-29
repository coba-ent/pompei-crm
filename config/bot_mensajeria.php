<?php

/*
|--------------------------------------------------------------------------
| Bot de mensajería de Mercado Libre — cerebro y laboratorio (spec 125)
|--------------------------------------------------------------------------
|
| El bot reconoce el caso de una tanda de mensajes del comprador y decide:
| contestar solo con un texto fijo aprobado por Pompei, sugerirlo, pasarlo a
| una persona o no hacer nada. La IA sólo CLASIFICA: el texto sale siempre de
| este catálogo. Textos aprobados en docs/bot_mensajeria_ml/estudio-historial.md
| §5–6 (las preguntas 2 y 4 de Pompei siguen abiertas: valor provisorio).
|
| Regla del estudio §3.1: Mercado Libre borra teléfonos, mails y links, así
| que ningún texto puede tenerlos (CatalogoCasos lo valida al cargar).
*/

return [

    'ia' => [
        // API compatible con OpenAI (OpenRouter por defecto). Cambiar de proveedor
        // = cambiar dirección, clave y modelo, o implementar otra ClasificadorIa.
        'base_uri' => env('BOT_IA_BASE_URI', 'https://openrouter.ai/api/v1'),
        'api_key' => env('OPENROUTER_API_KEY'),
        'modelo' => env('BOT_IA_MODELO', 'anthropic/claude-haiku-5.5'),
        'umbral_confianza' => (float) env('BOT_IA_UMBRAL', 0.8),
        // Los casos en modo sugerencia los revisa una persona antes de enviar: aceptan menos confianza.
        'umbral_sugerencia' => (float) env('BOT_IA_UMBRAL_SUGERENCIA', 0.7),
        'tope_usd_por_corrida' => (float) env('BOT_IA_TOPE_USD', 2),
        // Spec 126: gasto máximo por día en producción (protección contra bucles).
        'tope_usd_por_dia' => (float) env('BOT_IA_TOPE_USD_DIA', 0.5),
        'timeout_segundos' => 30,
        // Mensajes previos de la conversación que se le pasan a la IA como contexto.
        'mensajes_previos' => 12,
    ],

    // Mensajes del comprador separados por menos de esto forman una sola tanda.
    'tanda_minutos' => 10,

    // Si una persona contestó en la conversación dentro de esta ventana, el bot no interviene.
    'ventana_humano_horas' => 24,

    // Spec 126: segundos sin mensajes nuevos antes de decidir (que termine de escribir).
    'espera_segundos' => 60,

    // Largo máximo que acepta Mercado Libre en la mensajería post-venta.
    'max_caracteres' => 350,

    // Una sugerencia que sigue "generando" después de esto se muestra como error.
    'sugerencia_vencida_segundos' => 120,

    // Cuándo un caso se considera listo para contestarse solo (recomendación del informe). Desde el
    // 17/12/2026 cuenta lo que llegó y se contestó por cualquier lado (CRM o Mercado Libre), juzgado
    // contra lo que dijo la persona: min_medidas respuestas juzgadas, min_buenas de ellas buenas.
    'criterio_automatico' => ['min_medidas' => 15, 'min_buenas' => 0.95],

    // Spec 135: con el interruptor de post-venta automática, tope de seguridad por día (aparte del de preguntas).
    'postventa' => ['automaticas' => ['tope_por_dia' => 50]],

    // Casos con texto provisorio, sin confirmar por Pompei (estudio §6, preguntas 2 y 4).
    'textos_provisorios' => ['entrega', 'instalacion'],

    // Spec 127: el comprador dice que la factura está mal (comienzo de palabra, en una frase con "factura").
    'factura' => [
        'correccion' => ['mal ', 'incorrect', 'equivoc', 'erronea', 'error', 'correg', 'corrig', 'corrij', 'cambi', 'rehac', 'rehag', 'modific', 'otro nombre', 'otro cuit', 'no es correcta', 'no es la mia', 'anul'],
    ],

    // Pendientes que deja un caso detectado (cada caso los referencia con `gestion`).
    'gestiones' => [
        'factura' => ['etiqueta' => 'Factura pedida', 'resuelta' => 'Factura resuelta', 'reabrir' => 'Reabrir la factura', 'icono' => 'fa-file-invoice'],
        'cambio' => ['etiqueta' => 'Cambio pendiente', 'resuelta' => 'Cambio resuelto', 'reabrir' => 'Reabrir el cambio', 'icono' => 'fa-rotate'],
        'entrega' => ['etiqueta' => 'Indicación de entrega', 'resuelta' => 'Entrega resuelta', 'reabrir' => 'Reabrir la entrega', 'icono' => 'fa-truck'],
        'embalaje' => ['etiqueta' => 'Embalaje extra', 'resuelta' => 'Embalaje resuelto', 'reabrir' => 'Reabrir el embalaje', 'icono' => 'fa-box'],
    ],

    // Spec 128: preguntas de publicaciones. La IA redacta con las fuentes y ComprobadorRespuesta revisa.
    // Spec 131: respuesta automática a las preguntas que el bot no supo contestar, fuera del horario
    // de atención. Llega apagada (modo prueba); el horario, la espera y el texto se editan en la
    // configuración del bot y esto es sólo el valor por defecto. Horas de Argentina.
    'fuera_horario' => [
        'horario' => [
            1 => [['09:00', '19:00']], 2 => [['09:00', '19:00']], 3 => [['09:00', '19:00']],
            4 => [['09:00', '19:00']], 5 => [['09:00', '19:00']], 6 => [['09:00', '13:00']], 7 => [],
        ],
        'espera_minutos' => 10,
        'tope_por_dia' => 30,
        'ventana_repeticion_horas' => 12,
        'max_caracteres' => 2000,
        'texto' => '¡Hola! Gracias por tu consulta. En este momento estamos fuera del horario de atención ({horario}). Volvé a escribirnos en ese horario y un asesor te responde en el momento.',
    ],

    'preguntas' => [
        'modelo' => env('BOT_IA_MODELO_PREGUNTAS', env('BOT_IA_MODELO', 'anthropic/claude-haiku-5.5')),
        'umbral' => 0.7,
        // Spec 133: con el interruptor de preguntas automáticas, tope de seguridad de respuestas por día.
        'automaticas' => ['tope_por_dia' => 100],
        'max_caracteres' => 500, // con saludo y cierre; Mercado Libre acepta 2000
        'saludo' => 'Hola, ¿cómo estás? ',
        'cierre' => ' ¡Saludos!',
        'parecidos' => 30,
        // De los parecidos publicados que más coinciden se lee también la descripción: sólo como pista para el vendedor.
        'descripciones' => [
            'cuantas' => 5,
            'max_caracteres' => 600,
            'segundos_max' => 8,
            // Donde empieza el texto institucional que se repite en todas las publicaciones.
            'cortes' => ['(-\\.){5}', '¨{5}', '\\bpompei sanitarios\\b', 'formas de env[ií]o', 'preguntas frecuentes', 'estamos en el mercado', 'grifer[ií]as, sanitarios, accesorios', '\\d\\.\\s*¿hacen factura'],
        ],
        'anteriores' => 20,
        // El contestador automático que ya tiene la cuenta: sus respuestas no son de fiar.
        'firmas_ignoradas' => ['griferias y muebleria de bano'],
        // Claves de la ficha que no contestan nada o confunden (medidas del paquete).
        'ficha_excluida' => ['/PACKAGE/', '/^SELLER_/', '/GTIN/', '/VALUE_ADDED_TAX|IMPORT_DUTY/', '/SHIPMENT_PACKING/', '/^PRODUCT_FEATURES$/'],
        // Para ENCONTRAR productos, no para afirmar que un color es el otro.
        'equivalencias' => [
            'negro' => ['negra', 'ne', 'wengue', 'we'], 'negra' => ['negro', 'ne', 'wengue', 'we'],
            'wengue' => ['we', 'negro'], 'oscuro' => ['wengue', 'we', 'negro'], 'oscura' => ['wengue', 'we', 'negro'],
            'blanco' => ['blanca', 'bl'], 'blanca' => ['blanco', 'bl'],
            'cromo' => ['cromado', 'cr'], 'cromado' => ['cromo', 'cr'], 'cromada' => ['cromo', 'cromado', 'cr'],
            'mueble' => ['vanitory', 'cajonera'], 'espejo' => ['botiquin'],
        ],
        // Un texto con cualquiera de estas frases no se propone: promete algo o es un acuse de recibo.
        'frases_prohibidas' => [
            'manana', 'proxima semana', 'semana proxima', 'semana que viene', 'proximos dias', 'en unos dias', 'en breve', 'hoy mismo',
            'reserv', 'descuento', 'rebaja', 'te avisamos', 'te confirmamos', 'te contestamos', 'te respondemos', 'a la brevedad',
            'recibimos tu', 'volve a consultar', 'consultanos', 'contactanos', 'whatsapp', 'por privado', 'estamos ingresando',
            'envio gratis', 'envio sin cargo', 'envio es gratis', 'envio incluido', 'pagar el envio', 'costo de envio',
        ],
    ],

    'laboratorio' => [
        // Carpeta local FUERA del repo con historial.jsonl, etiquetas.json, contexto.json y reportes/.
        'ruta_datos' => env('BOT_LABORATORIO_DATOS'),
    ],

    'reglas' => [
        // Cualquiera de estas expresiones (sin distinguir mayúsculas ni tildes) pasa la tanda a una persona.
        'riesgo' => [
            'denuncia', 'denunciar', 'estafa', 'estafador', 'fraude', 'abogad', 'defensa del consumidor',
            'judicial', 'enriquecimiento', 'devolucion rechazada', 'rechazaron la devolucion', 'rechazo la devolucion',
            'chorro', 'ladron', 'una verguenza', 'vergonzoso', 'reclamo formal', 'mediacion', 'demanda',
        ],
        // Una tanda es "cierre" si, sacando estas frases, saludos y signos, no queda nada (y no hay "?").
        'cierre' => [
            'muchisimas gracias', 'muchas gracias', 'mil gracias', 'gracias a vos', 'gracias a ustedes', 'gracias',
            'graciass', 'graciaas', 'ok genial', 'okey', 'ok', 'dale', 'genial', 'perfecto', 'buenisimo', 'bueno',
            'listo', 'excelente', 'barbaro', 'joya', 'golazo', 'recibido', 'de nada', 'igualmente', 'saludos',
            'llego perfecto', 'llego bien', 'llego todo bien', 'ya lo recibi', 'lo recibi', 'todo bien', 'ya esta',
            'buen dia', 'buenos dias', 'buenas tardes', 'buenas noches', 'buenas', 'buen finde', 'buen fin de semana',
            'que tengas buen dia', 'hasta manana', 'abrazo', 'un abrazo', 'sisi', 'si', 'ah', 'ahh', 'bien', 'entonces',
        ],
    ],

    /*
    | Catálogo de casos. modo: automatico | sugerencia | persona.
    | textos: 'default' y variantes; para 'entrega' sólo existen 'cadeteria' y
    | 'mercado_envios' (envío desconocido → persona); 'danado' agrega 'agregado_sin_foto'.
    | requiere: 'envio_conocido' | 'botiquin' | null.
    */
    /*
    | Spec 136 — reclamos: grupo de motivo (research R4) y textos del primer contacto del bot (FR-020). Los
    | textos se pueden editar en Configuración → Bot de Mercado Libre (`ml_bot_configuracion.reclamos_textos`).
    | Zonas: 'flex' (cadetería de Pompei), 'mercado_envios' y 'cualquiera' (vale con zona desconocida, salvo
    | en "dañado", que necesita saber la zona).
    */
    'reclamos' => [
        'tope_por_dia' => 30,
        'grupos' => [
            'arrepentimiento' => ['motivos' => ['PDD9939'], 'palabras' => ['no lo quiero', 'arrepent', 'ya no lo necesito', 'cambie de opinion']],
            'danado' => ['motivos' => ['PDD9947'], 'palabras' => ['danad', 'roto', 'rota', 'golpead', 'rayad', 'embalaje']],
            'diferente' => ['motivos' => ['PDD9942', 'PDD9943', 'PDD9944'], 'palabras' => ['otro tipo', 'no cumple', 'no es de la marca', 'distinto', 'diferente', 'no es original', 'otro producto', 'incompleto', 'falta']],
            'no_recibido' => ['prefijos' => ['PNR'], 'palabras' => ['no llego', 'no lo recibi', 'no recibi']],
        ],
        'nombres' => [
            'arrepentimiento' => 'Arrepentimiento',
            'danado' => 'Dañado o embalaje dañado',
            'diferente' => 'Diferente o no cumple',
            'no_recibido' => 'No recibido',
        ],
        'textos' => [
            'arrepentimiento' => [
                'cualquiera' => 'Hola, ¿cómo estás? Recibimos tu pedido de devolución y ya lo estamos gestionando. Cuando el producto nos llegue, Mercado Libre te devuelve el dinero. Cualquier duda, escribinos por acá.',
            ],
            'danado' => [
                'flex' => 'Hola, lamentamos que haya llegado así. Te lo cambiamos sin que tengas que despacharlo: coordinamos con nuestra cadetería el retiro y la entrega del nuevo. ¿Nos mandás una foto del producto y del embalaje, y qué día y horario te queda bien?',
                'mercado_envios' => 'Hola, lamentamos que haya llegado así. ¿Nos mandás una foto del producto y del embalaje? Con eso te damos la solución dentro de las 24 horas.',
            ],
            'diferente' => [
                'cualquiera' => 'Hola, lamentamos el inconveniente. ¿Nos mandás una foto del producto que recibiste y de la etiqueta de la caja? Lo revisamos y te damos una solución dentro de las 24 horas.',
            ],
            'no_recibido' => [
                'cualquiera' => 'Hola, estamos revisando el envío con el correo. Te escribimos por acá dentro de las 24 horas con la novedad.',
            ],
        ],
    ],

    'casos' => [
        'factura' => [
            'nombre' => 'Pide factura',
            'descripcion' => 'El comprador pide la factura de su compra, pide factura A o B, manda sus datos fiscales (razón social, CUIT, condición de IVA) para que se la hagan, o reclama que todavía no le llegó o no la encuentra. Ej.: "necesito factura A, CUIT ...", "me pasás la factura?", "no encuentro la factura de la compra", "recordá hacer factura A a nombre de ...".',
            'modo' => 'automatico',
            'textos' => [
                'default' => 'Hola, ¿cómo estás? Ya solicitamos tu factura. En menos de 48 horas te la dejamos por este medio. ¡Gracias!',
                // Spec 127: con la factura ya aprobada va adjunta (textos aprobados por el usuario 15/12/2026).
                'con_factura' => 'Hola, ¿cómo estás? Te enviamos adjunta la factura correspondiente a tu compra de Mercado Libre. ¡Gracias!',
                'con_facturas' => 'Hola, ¿cómo estás? Te enviamos adjuntas las facturas correspondientes a tu compra de Mercado Libre. ¡Gracias!',
            ],
            'gestion' => 'factura',
            'accion' => 'Marcar en la venta "factura pedida por el comprador", con los datos fiscales que escribió para que una persona los verifique.',
        ],
        'entrega' => [
            'nombre' => 'Indicaciones de entrega',
            'descripcion' => 'El comprador da indicaciones para recibir el envío: horarios o días en que hay alguien, que no funciona el timbre, que avisen antes, que entreguen otro día o después de cierta hora, que lo necesita urgente o que lo despachen pronto. Ej.: "hay gente de 9 a 18", "estoy hasta las 17", "el lunes no voy a estar", "no anda el timbre, avisen", "por favor enviar después de las 14". Pedir que lo entreguen OTRO DÍA u otro horario también es entrega. NO incluye: preguntar o confirmar cuándo llega ("la entrega es mañana, ¿verdad?"), reclamar que no llegó, que no vino el repartidor o que está esperando y todavía no llegó — aunque además diga hasta qué hora puede recibir — (todo eso es cuando_llega); ni pedir cambiar la DIRECCIÓN (eso es cambio_direccion).',
            'modo' => 'automatico',
            'requiere' => 'envio_conocido',
            'textos' => [
                'cadeteria' => '¡Genial! Tomamos tus indicaciones, ya fueron comunicadas a cadetería. ¡Gracias!',
                'mercado_envios' => '¡Gracias por avisarnos! El envío lo gestiona Mercado Envíos: si no pueden entregarlo, vuelven a pasar al día siguiente.',
            ],
            'gestion' => 'entrega',
            'accion' => 'Guardar la indicación de entrega en la venta, visible para quien despacha.',
        ],
        'danado' => [
            'nombre' => 'Producto dañado',
            'descripcion' => 'El producto llegó roto, dañado, rayado, con la pintura saltada, el vidrio o el espejo roto, doblado o fallado, o una parte no funciona apenas lo recibe (todavía sin instalar ni usar). Ej.: "me llegó el espejo roto", "vino con dos esquinas con la pintura saltada", "las bisagras vinieron dobladas", "uno de los portalámparas no funciona", "llegó así" junto con una foto. Si dice que vino mal, fallado o dañado y por eso quiere cambiarlo, sigue siendo danado. NO incluye que llegó otro producto o faltan unidades (eso es equivocado) ni una falla o pérdida que aparece después de instalarlo o usarlo (eso es garantia).',
            'modo' => 'automatico',
            'textos' => [
                // Spec 136 (FR-050): por zona del envío; ninguno pide la dirección (el envío ya dice dónde está).
                'cadeteria' => 'Lamentamos mucho que el producto haya llegado así. Te lo cambiamos: coordinamos el retiro y la entrega del nuevo con nuestra cadetería. ¿Qué día y horario te queda bien?',
                'mercado_envios' => 'Lamentamos mucho que el producto haya llegado así. Para cambiarlo, iniciá la devolución desde tu compra en Mercado Libre ("Tengo un problema"): te dan la etiqueta para enviarlo sin costo. Si querés, mandanos una foto y lo vemos.',
                'default' => 'Lamentamos mucho que el producto haya llegado así. Dentro de las 24 horas nos comunicamos con vos para resolverlo.',
                // Se agrega si no mandó foto, salvo con Mercado Envíos (ese texto ya la pide).
                'agregado_sin_foto' => 'Si podés, envianos también una foto del producto y del embalaje.',
            ],
            'gestion' => 'cambio',
            'accion' => 'Marcar la venta como "pendiente de cambio".',
        ],
        'cuando_llega' => [
            'nombre' => '¿Cuándo llega?',
            'descripcion' => 'El comprador pregunta cuándo o a qué hora llega su pedido, si ya fue despachado, si está todo bien con el envío, o avisa que no llegó o que no vino el repartidor. Ej.: "a qué hora llega?", "me llega hoy?", "la entrega es mañana, ¿es así?", "no llegó el envío, lo necesito hoy", "estoy esperando y no llegó, necesito que llegue antes de las 21", "¿alguna novedad de lo mío?", "qué pasa con mi producto?". Si el comprador reclama que no llegó, esto tiene prioridad sobre las indicaciones de horario que agregue.',
            'modo' => 'sugerencia',
            'textos' => [
                // Plantilla: SugeridorMercadoLibre completa {estado_envio} con el dato de ML (spec 126).
                'default' => 'Hola, ¿cómo estás? Tu pedido figura: {estado_envio}. ¡Gracias por tu compra!',
            ],
            'accion' => null,
        ],
        'instalacion' => [
            'nombre' => 'Instalación',
            'descripcion' => 'El comprador pregunta cómo se instala, cuelga o amura el producto, qué tornillos o tarugos lleva, o cómo se conecta. Ej.: "cómo se coloca el botiquín?", "viene con tarugos y tornillos?", "con qué tornillos se fija a la pared?".',
            'modo' => 'sugerencia',
            'requiere' => 'botiquin',
            'textos' => [
                'default' => 'Hola, ¿cómo estás? El botiquín va amurado a la pared con tornillos N° 8 y tarugos (no vienen incluidos). ¡Cualquier duda, estamos a disposición!',
            ],
            'accion' => null,
        ],
        'embalaje' => [
            'nombre' => 'Pide embalaje extra',
            'descripcion' => 'El comprador pide que lo embalen bien o con protección extra para que no llegue roto. Ej.: "por favor que venga bien embalado", "pónganle protección en las esquinas".',
            'modo' => 'sugerencia',
            'textos' => [
                'default' => '¡Sí! Lo despachamos con embalaje extra. ¡Gracias por avisarnos!',
            ],
            'gestion' => 'embalaje',
            'accion' => 'Nota en la venta para despacho: embalaje extra.',
        ],
        'equivocado' => [
            'nombre' => 'Producto equivocado o faltante',
            'descripcion' => 'Llegó otro producto, otro color o modelo, faltan unidades o piezas, o el producto no coincide con la publicación. Ej.: "me mandaron blanco y pedí negro", "compré dos y llegó uno, ¿cuándo llega el otro?", "falta una pieza", "sólo dejaron el dosificador". Si faltan unidades es equivocado aunque pregunte cuándo llega lo que falta.',
            'modo' => 'persona',
            'alto_riesgo' => true,
        ],
        'cambio_modelo' => [
            'nombre' => 'Cambio de modelo o devolución',
            'descripcion' => 'El comprador quiere cambiar por otro modelo o medida, devolverlo porque no le sirve o se arrepintió (el producto llegó bien; si llegó dañado o fallado es danado). Ej.: "tiene mucho aumento, lo quiero cambiar por uno de 5x", "me quedó grande, ¿puedo cambiarlo?".',
            'modo' => 'persona',
            'alto_riesgo' => true,
        ],
        'compra_duplicada' => [
            'nombre' => 'Compra duplicada',
            'descripcion' => 'El comprador compró dos veces por error o quiere cancelar una de las compras.',
            'modo' => 'persona',
            'alto_riesgo' => true,
        ],
        'reclamo' => [
            'nombre' => 'Reclamo conflictivo',
            'descripcion' => 'El comprador está enojado, reclama dinero, una devolución rechazada, amenaza con denunciar o acusa al vendedor.',
            'modo' => 'persona',
            'alto_riesgo' => true,
        ],
        'cambio_direccion' => [
            'nombre' => 'Cambio de dirección',
            'descripcion' => 'El comprador se equivocó de dirección o pide entregar en otra dirección (otro domicilio). Cambiar sólo el día o el horario NO es esto: es entrega.',
            'modo' => 'persona',
        ],
        'consulta_producto' => [
            'nombre' => 'Consulta de producto',
            'descripcion' => 'Después de comprar, pregunta algo del producto (compatibilidad, originalidad, uso, pilas, repuestos, precio de otro artículo) o quiere comprar algo más.',
            'modo' => 'persona',
        ],
        'garantia' => [
            'nombre' => 'Garantía',
            'descripcion' => 'El producto ya fue instalado o usado y después falla, pierde agua o deja de funcionar, o pregunta por la garantía o el service. Ej.: "hace dos días colocaron la ducha y pierde agua".',
            'modo' => 'persona',
        ],
    ],

];
