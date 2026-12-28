<!DOCTYPE html>
<html lang="en">

<head>
@if(isset($baseHref)) <base href="../"> @endif

<title><?php echo !empty(config('dz.pagelevel.'.$CurrentPage.'.title')) ? config('dz.pagelevel.'.$CurrentPage.'.title').' | ' : '' ; echo config('dz.site_level.site_title'); ?></title>

@include('elements.meta', ['CurrentPage' => $CurrentPage])
<link rel="shortcut icon" type="image/png" href="{{ asset(config('dz.site_level.favicon')) }}">

@include('elements.page-css', ['CurrentPage' => $CurrentPage])

{{-- Calendario de los campos dd/mm/aaaa (`AppFecha`). Va global y no por pagelevel porque hay
     campos de fecha en casi todos los módulos; declararlo pantalla por pantalla ya nos dejó
     ventas y compras con el campo sin calendario. --}}
<link href="{{ asset('vendor/bootstrap-datepicker-master/css/bootstrap-datepicker.min.css') }}" rel="stylesheet">

</head>

<body>
<script>
	try {
		if (localStorage.getItem('contagram-theme') === 'dark') {
			document.body.setAttribute('data-theme-version', 'dark');
		}
	} catch (e) {}
</script>

	<!--*******************
        Preloader start
    ********************-->
@include('elements.preloader')	
	<!--*******************
        Preloader end
    ********************-->

	<!--**********************************
        Main wrapper start
    ***********************************-->
                @php
    $classConfig = config('dz.pagelevel.'.$CurrentPage.'.mainwrapperclass');
@endphp
                            

	<div id="main-wrapper" @if(isset($classConfig)) class="{{$classConfig}}" @endif>
		<!--**********************************
            Nav header start
        ***********************************-->
@include('elements.nav-header')
		{{-- El sidebar recuerda si quedó colapsado, por navegador (localStorage), igual que el
		     tema oscuro de más arriba. Va inline y acá —apenas existen el wrapper y el
		     hamburger, antes del sidebar— y no en un bundle: si se espera al DOMContentLoaded
		     la barra se pinta abierta y se cierra de golpe a la vista del usuario.
		     El estado es el que el template ya usa: `menu-toggle` en #main-wrapper e
		     `is-active` en el hamburger (ver handleNavigation en public/js/custom.js). --}}
		<script>
			try {
				if (localStorage.getItem('contagram-sidebar') === 'colapsado') {
					document.getElementById('main-wrapper').classList.add('menu-toggle');
					document.querySelector('.hamburger').classList.add('is-active');
				}
			} catch (e) {}
		</script>
		<!--**********************************
            Nav header end
        ***********************************-->

		<!--**********************************
            Chat box start
        ***********************************-->
@include('elements.chatbox')
		<!--**********************************
            Chat box End
        ***********************************-->

		<!--**********************************
            Header start
        ***********************************-->
@include('elements.header', ['CurrentPage' => $CurrentPage])
		<!--**********************************
            Header end ti-comment-alt
        ***********************************-->

		<!--**********************************
            Sidebar start
        ***********************************-->
@include('elements.sidebar')
		<!--**********************************
            Sidebar end
        ***********************************-->

@yield('content')

@include('elements.modal-pdf')
@include('elements.btn-loading')

    <!--**********************************
            Footer start
        ***********************************-->
        @include('elements.footer')
        <!--**********************************
            Footer end
        ***********************************-->
	</div>
	<!--**********************************
        Main wrapper end
    ***********************************-->



@include('elements.page-js', ['CurrentPage' => $CurrentPage])

{{-- Estado guardado de las tablas (columnas ocultas, orden de columnas, largo de página). Dos
     motivos por los que "a veces" el orden de columnas no se guardaba (21/10/2026):

     1. Vencía. El default de DataTables es `stateDuration: 7200`: a las 2 horas sin usar la
        pantalla descartaba el estado. Con 0 no vence nunca.
     2. La clave dependía de la URL exacta. DataTables guarda bajo "DataTables_{tabla}_{ruta}", así
        que cada cuenta de Tesorería (/tesoreria/cuentas/1, /2…) tenía su propio orden, y en los
        informes con Rankings el estado se iba a /informes/ventas/ranking/… y no se encontraba al
        volver a /informes/ventas. La ruta se normaliza: los ids pasan a "*" y se quitan las
        subrutas de ranking/vista. Al leer, si todavía no hay nada bajo la clave nueva, se usa la
        vieja para no perder lo que el usuario ya tenía armado.

     Va después de los scripts de página (donde se carga DataTables) y antes de los bundles de
     `local-js`, que son los que crean las tablas. --}}
<script>
    if (window.jQuery && jQuery.fn.dataTable) {
        (function () {
            function rutaNormalizada() {
                return location.pathname
                    .replace(/\/(ranking|vista)\/[^/]+$/, '')
                    .replace(/\/\d+(?=\/|$)/g, '/*');
            }
            function clave(settings, ruta) {
                return 'DataTables_' + settings.sInstance + '_' + ruta;
            }

            jQuery.extend(true, jQuery.fn.dataTable.defaults, {
                stateDuration: 0,
                stateSaveCallback: function (settings, data) {
                    try { localStorage.setItem(clave(settings, rutaNormalizada()), JSON.stringify(data)); } catch (e) {}
                },
                stateLoadCallback: function (settings) {
                    try {
                        var guardado = localStorage.getItem(clave(settings, rutaNormalizada()))
                            || localStorage.getItem(clave(settings, location.pathname));
                        return guardado ? JSON.parse(guardado) : null;
                    } catch (e) {
                        return null;
                    }
                },
            });

            // Página guardada fuera de rango (13/11/2026). El estado guarda también la página en
            // la que quedó el usuario, y con `stateDuration: 0` eso ya no vence nunca: si alguien
            // dejó Movimientos de Cta Cte en la página 76 (sin filtro, miles de filas) y después
            // entra con un filtro de cliente que trae 3, el servidor recibe start=7500 y devuelve
            // vacío — "Mostrando 7.501 a 3 de 3" y la tabla en blanco. Si la página pedida quedó
            // más allá del final, se vuelve a la primera.
            jQuery(document).on('draw.dt', function (e, settings) {
                var api = new jQuery.fn.dataTable.Api(settings);
                var info = api.page.info();
                if (info.recordsDisplay > 0 && info.start >= info.recordsDisplay) {
                    // Diferido: redibujar dentro del propio evento draw deja el pedido nuevo sin
                    // pintar (el pie decía "1 a 6 de 6" con la tabla todavía vacía).
                    setTimeout(function () { api.page('first').draw('page'); }, 0);
                }
            });
        })();
    }
</script>

{{-- Reintento automático ante 419 "CSRF token mismatch" (ver resources/js/csrf-refresh.js):
     Laravel rota el token de sesión aunque el usuario siga logueado, y cada bundle de pantalla
     lo lee una sola vez al cargar. Va PRIMERO de todo, antes de que cualquier otro bundle llame
     `$.ajaxSetup` o `$.ajax` — envuelve `$.ajax` globalmente, así que tiene que estar activo
     antes de la primera petición de la página. --}}
@vite(['resources/js/csrf-refresh.js'])

@include('elements.login-recordado')

{{-- Utilidad global de inputs de fecha en dd/mm/aaaa (`AppFecha`). Va acá, y no vista por vista,
     porque hay campos de fecha en casi todos los módulos y porque se auto-inicializa sobre
     cualquier `[data-fecha-ar]` del documento y de los modales. Tiene que cargar ANTES de los
     bundles de pantalla (`local-js`), que la usan al inicializar. --}}
<script src="{{ asset('vendor/bootstrap-datepicker-master/js/bootstrap-datepicker.min.js') }}"></script>
<script src="{{ asset('vendor/bootstrap-datepicker-master/locales/bootstrap-datepicker.es.min.js') }}"></script>
@vite(['resources/js/fecha-ar.js'])

{{-- Buscador de catálogo con foco persistente (spec 071): widget genérico usado hoy en
     `#f-producto` de Venta/Compra/Presupuesto. Va acá por el mismo motivo que `fecha-ar.js`:
     tiene que cargar ANTES que los bundles de pantalla que lo montan. --}}
@vite(['resources/js/buscador-catalogo.js'])

{{-- Errores de validación del backend (`AppErrores`): traduce un 422 al toast que ve el usuario,
     mostrando QUÉ campo falló en vez del genérico "revise el formulario". Mismo motivo que los dos
     de arriba para vivir acá: lo usan los bundles de Venta/Compra/Presupuesto/NC-ND. --}}
@vite(['resources/js/errores-validacion.js'])

{{-- Spec 117: modal compartido "Enviar por WhatsApp" (Ventas y Presupuestos). Sólo con la función
     avanzada activa: sin ella no hay modal, ni script, ni opción en los menús. --}}
@auth
@if (\App\Models\Integraciones\WhatsappConfiguracion::configuradaEnRequest())
@include('whatsapp._modal_enviar_documento')
<script>
    window.WhatsappEnvio = { base: @json(url('whatsapp/documentos')) };
</script>
@vite(['resources/js/whatsapp-envio.js'])
{{-- Spec 118: modal "Programar seguimiento" (presupuestos), sólo con permiso de gestionar. --}}
@can('seguimientos.gestionar')
@include('seguimientos._modal_programar')
<script>
    window.SeguimientoProgramar = { base: @json(url('seguimientos')) };
</script>
@vite(['resources/js/seguimiento-programar.js'])
@endcan
@endif
@endauth

{{-- Campanita de mensajes de Mercado Libre. --}}
@can('mensajeria.ver')
<script>
    window.MensajesTopbarConfig = {
        rutas: {
            lista: @json(route('mensajeria.notificaciones')),
            leer: @json(route('mensajeria.notificaciones.leer')),
            bandeja: @json(route('mensajeria.index')),
        },
    };
</script>
@vite(['resources/js/mensajes-topbar.js'])
<script>
    window.ReclamosTopbarConfig = {
        rutas: {
            lista: @json(route('mensajeria.reclamos.alerta')),
            vistos: @json(route('mensajeria.reclamos.alerta.vistos')),
        },
    };
</script>
@vite(['resources/js/reclamos-topbar.js'])
@endcan

{{-- Barra superior de Monitoreo (spec 073): indicador de problemas. Sólo con permiso, para que sin
     él no haya ni una llamada al endpoint de resumen (FR-025). --}}
@can('monitoreo.ver')
<script>
    window.MonitoreoTopbarConfig = {
        rutas: {
            resumen: "{{ route('monitoreo.resumen') }}",
            leer: "{{ route('monitoreo.notificaciones.leer') }}",
            panel: "{{ route('monitoreo.index') }}",
        },
    };
</script>
@vite(['resources/js/monitoreo-topbar.js'])
@endcan

{{-- Guarda el estado del sidebar cada vez que se lo abre/cierra; el que lo aplica al cargar es
     el script inline de arriba. El toggle de la clase lo sigue haciendo el template
     (`handleNavigation`), acá sólo se lee el resultado — de ahí el `setTimeout`, para leer
     DESPUÉS de que el handler del template haya corrido. --}}
<script>
	document.querySelector('.nav-control')?.addEventListener('click', function () {
		setTimeout(function () {
			try {
				localStorage.setItem(
					'contagram-sidebar',
					document.getElementById('main-wrapper').classList.contains('menu-toggle') ? 'colapsado' : 'abierto'
				);
			} catch (e) {}
		}, 0);
	});
</script>

@yield('local-js')
</body>

</html>