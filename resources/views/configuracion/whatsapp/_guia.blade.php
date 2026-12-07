{{-- Spec 117 (FR-004) — pasos en Meta. Fuente: docs/investigacion_whatsapp_cloud_api.md §2. --}}
<div class="card mb-0 h-auto">
    <div class="card-header">
        <a class="fw-bold text-decoration-none w-100 d-flex justify-content-between align-items-center" data-bs-toggle="collapse" href="#wa-guia" role="button" aria-expanded="false" aria-controls="wa-guia">
            <span><i class="fas fa-book-open me-1"></i> Guía: cómo conectar el número en Meta (se hace una sola vez)</span>
            <i class="fas fa-chevron-down"></i>
        </a>
    </div>
    <div class="collapse" id="wa-guia">
        <div class="card-body small">
            <div class="alert alert-info">
                Todo se hace con la cuenta de Facebook/Meta <strong>del negocio</strong>. Usá un <strong>número nuevo</strong>,
                dedicado al CRM: no puede tener WhatsApp instalado (si lo tiene, hay que borrar esa cuenta de WhatsApp
                antes) y tiene que poder recibir un SMS o una llamada para el código de verificación.
            </div>
            <ol class="mb-0">
                <li class="mb-2"><strong>Portfolio comercial.</strong> En <code>business.facebook.com</code> → Configuración del negocio, usá la del negocio o creá una.</li>
                <li class="mb-2"><strong>App de desarrollador.</strong> En <code>developers.facebook.com/apps</code> → Crear app → caso de uso <em>"Conectar con clientes a través de WhatsApp"</em> → asociala a la portfolio del negocio.</li>
                <li class="mb-2"><strong>Cuenta de WhatsApp Business.</strong> En el panel de la app → WhatsApp → <em>Configuración de la API</em>, creá o conectá la cuenta. Ahí aparece un <em>número de prueba</em> de Meta: sirve para probar enviando a hasta 5 números que autorices.</li>
                <li class="mb-2"><strong>Agregar el número real.</strong> En WhatsApp Manager → Números de teléfono → Agregar: cargá el <strong>nombre visible</strong> (el que ve el cliente, tiene que coincidir con la marca; Meta lo revisa) y verificá el número por SMS o llamada.</li>
                <li class="mb-2"><strong>Método de pago.</strong> WhatsApp Manager → Facturación: cargá una tarjeta. Sin ella, las plantillas no salen. La moneda no se puede cambiar después.</li>
                <li class="mb-2"><strong>Verificación del negocio</strong> (recomendada). Centro de seguridad de la portfolio, con la documentación del negocio. Sin verificar, el número sólo puede escribirle a <strong>250 clientes distintos por día</strong>; verificado, a 2.000 y después sube solo.</li>
                <li class="mb-2"><strong>Usuario del sistema y token permanente.</strong> Configuración del negocio → Usuarios → Usuarios del sistema → Agregar (rol Admin). <em>Asignar activos</em>: la app (control total) y la cuenta de WhatsApp (control total). <em>Generar token</em>: elegí la app, vencimiento <strong>Nunca</strong> y los permisos <code>whatsapp_business_messaging</code>, <code>whatsapp_business_management</code> y <code>business_management</code>. <strong>Copialo en ese momento</strong>: Meta no lo vuelve a mostrar. (El token "temporal" de la página de la app vence en 24 h: no sirve.)</li>
                <li class="mb-2"><strong>Datos para el CRM</strong> (botón <em>Credenciales</em>): <em>Phone Number ID</em> y <em>WhatsApp Business Account ID</em> (panel de la app → WhatsApp → Configuración de la API; el Phone Number ID <u>no</u> es el número de teléfono), <em>App ID</em> y <em>Clave secreta de la app</em> (Configuración → Básica) y el token del paso anterior. Guardá y tocá <em>Probar conexión</em>.</li>
                <li class="mb-2"><strong>Registrar el número para la API.</strong> Botón <em>Registrar número</em> con un PIN de 6 dígitos que elijas (si el número ya tenía verificación en dos pasos, usá ese PIN). Máximo 10 intentos cada 72 horas.</li>
                <li class="mb-2"><strong>Webhook.</strong> Copiá la URL y el token de verificación de la tarjeta <em>Webhook</em> en el panel de la app → WhatsApp → Configuración, y suscribí <code>messages</code>, <code>message_template_status_update</code> y <code>template_category_update</code>.</li>
                <li class="mb-2"><strong>Publicar la app</strong> (modo <em>Live</em>). En modo desarrollo algunos avisos de Meta no llegan.</li>
                <li><strong>Plantillas.</strong> Tocá <em>Crear plantilla sugerida</em> para Venta y para Presupuesto (o creálas a mano en WhatsApp Manager → Plantillas, categoría <em>Utilidad</em>, encabezado <em>Documento</em>), esperá la aprobación de Meta (minutos a 24 h), <em>Sincronizá</em> y asignalas abajo.</li>
            </ol>
        </div>
    </div>
</div>
