@extends('layouts.default')

@section('content')
<div class="content-body">
    <div class="container-fluid">

        <div class="row align-items-center mb-4">
            <div class="col-12">
                <h4 class="mb-0 text-primary fw-bold">Configuración & Ajustes</h4>
            </div>
        </div>

        {{-- Spec 119: ya no hay pestaña "Funciones Avanzadas"; todas las pestañas están siempre visibles
             y Depósitos es la de por defecto. `?tab=<clave>` abre otra (configuracion-tabs.js). --}}
        <ul class="nav nav-tabs mb-3" id="configuracion-tabs" role="tablist">
            <li class="nav-item" role="presentation" data-tab-clave="depositos">
                <button class="nav-link active" id="tab-depositos-btn" data-bs-toggle="tab" data-bs-target="#tab-depositos" type="button" role="tab">
                    <i class="fas fa-warehouse me-1"></i> Depósitos
                </button>
            </li>
            <li class="nav-item" role="presentation" data-tab-clave="mercadolibre">
                <button class="nav-link" id="tab-mercadolibre-btn" data-bs-toggle="tab" data-bs-target="#tab-mercadolibre" type="button" role="tab">
                    <i class="fas fa-store me-1"></i> Mercado Libre
                </button>
            </li>
            <li class="nav-item" role="presentation" data-tab-clave="bot_mercadolibre">
                <button class="nav-link" id="tab-bot-mercadolibre-btn" data-bs-toggle="tab" data-bs-target="#tab-bot-mercadolibre" type="button" role="tab">
                    <i class="fas fa-robot me-1"></i> Bot de Mercado Libre
                </button>
            </li>
            <li class="nav-item" role="presentation" data-tab-clave="tiendanube">
                <button class="nav-link" id="tab-tiendanube-btn" data-bs-toggle="tab" data-bs-target="#tab-tiendanube" type="button" role="tab">
                    <i class="fas fa-shopping-bag me-1"></i> Tiendanube
                </button>
            </li>
            <li class="nav-item" role="presentation" data-tab-clave="facturacion_electronica">
                <button class="nav-link" id="tab-arca-btn" data-bs-toggle="tab" data-bs-target="#tab-arca" type="button" role="tab">
                    <i class="fas fa-file-invoice-dollar me-1"></i> Facturación Electrónica
                </button>
            </li>
            <li class="nav-item" role="presentation" data-tab-clave="whatsapp">
                <button class="nav-link" id="tab-whatsapp-btn" data-bs-toggle="tab" data-bs-target="#tab-whatsapp" type="button" role="tab">
                    <i class="fab fa-whatsapp me-1"></i> WhatsApp
                </button>
            </li>
            <li class="nav-item" role="presentation" data-tab-clave="ventas">
                <button class="nav-link" id="tab-ventas-btn" data-bs-toggle="tab" data-bs-target="#tab-ventas" type="button" role="tab">
                    <i class="fas fa-cash-register me-1"></i> Ventas
                </button>
            </li>
            <li class="nav-item" role="presentation" data-tab-clave="agenda">
                <button class="nav-link" id="tab-agenda-btn" data-bs-toggle="tab" data-bs-target="#tab-agenda" type="button" role="tab">
                    <i class="fas fa-calendar-alt me-1"></i> Agenda
                </button>
            </li>
            <li class="nav-item" role="presentation" data-tab-clave="vendedores">
                <button class="nav-link" id="tab-vendedores-btn" data-bs-toggle="tab" data-bs-target="#tab-vendedores" type="button" role="tab">
                    <i class="fas fa-user-tie me-1"></i> Vendedores
                </button>
            </li>
        </ul>

        <div class="tab-content" id="configuracion-tabs-content">
            <div class="tab-pane fade show active" id="tab-depositos" role="tabpanel" data-tab-pane-clave="depositos">
                @include('configuracion.depositos._tab')
            </div>
            <div class="tab-pane fade" id="tab-mercadolibre" role="tabpanel" data-tab-pane-clave="mercadolibre">
                @include('configuracion.mercadolibre._tab')
            </div>
            <div class="tab-pane fade" id="tab-bot-mercadolibre" role="tabpanel" data-tab-pane-clave="bot_mercadolibre">
                @include('configuracion.mercadolibre._tab_bot')
            </div>
            <div class="tab-pane fade" id="tab-tiendanube" role="tabpanel" data-tab-pane-clave="tiendanube">
                @include('configuracion.tiendanube._tab')
            </div>
            <div class="tab-pane fade" id="tab-arca" role="tabpanel" data-tab-pane-clave="facturacion_electronica">
                @include('configuracion.facturacion-electronica._tab')
            </div>
            <div class="tab-pane fade" id="tab-whatsapp" role="tabpanel" data-tab-pane-clave="whatsapp">
                @include('configuracion.whatsapp._tab')
            </div>
            <div class="tab-pane fade" id="tab-ventas" role="tabpanel">
                @include('configuracion.ventas._tab')
            </div>
            <div class="tab-pane fade" id="tab-agenda" role="tabpanel" data-tab-pane-clave="agenda">
                @include('configuracion.agenda._tab')
            </div>
            <div class="tab-pane fade" id="tab-vendedores" role="tabpanel">
                @include('configuracion.vendedores._tab')
            </div>
        </div>

    </div>
</div>

@include('presupuestos._modal_vendedor')
@include('presupuestos._modal_categoria')
@include('configuracion._modal_vendedores')
@endsection

@section('local-js')
@vite(['resources/js/configuracion-tabs.js'])

<script>
    window.DepositosConfig = {
        rutas: {
            data: @json(route('configuracion.depositos.data')),
            store: @json(route('configuracion.depositos.store')),
            base: @json(url('configuracion/depositos')),
        },
    };
</script>
@vite(['resources/js/configuracion-depositos.js'])

<script>
    window.MercadoLibreConfig = {
        rutas: {
            estado: @json(route('configuracion.mercadolibre.estado')),
            guardar: @json(route('configuracion.mercadolibre.guardar')),
            guardarVentas: @json(route('configuracion.mercadolibre.ventas.configurar')),
            modoSoloLectura: @json(route('configuracion.mercadolibre.modoSoloLectura')),
            probar: @json(route('configuracion.mercadolibre.probar')),
            desconectar: @json(route('configuracion.mercadolibre.desconectar')),
            operaciones: @json(route('configuracion.mercadolibre.operaciones')),
            conectar: @json(route('configuracion.mercadolibre.conectar')),
            pendiente: @json(route('configuracion.mercadolibre.pendiente')),
            confirmarReemplazo: @json(route('configuracion.mercadolibre.confirmarReemplazo')),
            descartarPendiente: @json(route('configuracion.mercadolibre.descartarPendiente')),
            vendedorStore: @json(route('vendedores.store')),
            vendedorUpdateBase: @json(url('vendedores')),
            vendedorDestroyBase: @json(url('vendedores')),
            categoriaVentaStore: @json(route('categorias.venta.store')),
            categoriaUpdateBase: @json(url('categorias')),
            categoriaDestroyBase: @json(url('categorias')),
        },
        sitios: @json(\App\Services\MercadoLibre\Sitios::paraSelect()),
        vendedores: @json($vendedores->map(fn ($v) => ['id' => $v->id, 'nombre' => $v->nombre])),
        categorias: @json($categoriasVenta->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->nombre, 'es_sistema' => $c->es_sistema])),
    };
</script>
@vite(['resources/js/mercadolibre.js'])

<script>
    window.WhatsappConfig = {
        rutas: {
            estado: @json(route('configuracion.whatsapp.estado')),
            guardar: @json(route('configuracion.whatsapp.guardar')),
            probar: @json(route('configuracion.whatsapp.probar')),
            regenerar: @json(route('configuracion.whatsapp.regenerarVerifyToken')),
            registrar: @json(route('configuracion.whatsapp.registrarNumero')),
            plantillas: @json(route('configuracion.whatsapp.plantillas')),
            sincronizar: @json(route('configuracion.whatsapp.plantillas.sincronizar')),
            sugeridaBase: @json(url('configuracion/whatsapp/plantillas/sugeridas')),
            usos: @json(route('configuracion.whatsapp.usos')),
            usoBase: @json(url('configuracion/whatsapp/usos')),
            prueba: @json(route('configuracion.whatsapp.mensajePrueba')),
            historial: @json(route('configuracion.whatsapp.historial.data')),
        },
    };
</script>
@vite(['resources/js/whatsapp-configuracion.js'])

<script>
    window.TiendanubeConfig = {
        rutas: {
            estadoRest: @json(route('configuracion.tiendanube.estadoRest')),
            desconectarRest: @json(route('configuracion.tiendanube.desconectarRest')),
            modoSoloLectura: @json(route('configuracion.tiendanube.modoSoloLectura')),
            guardarVentas: @json(route('configuracion.tiendanube.ventas.configurar')),
            historial: @json(route('configuracion.tiendanube.historial')),
            vendedorStore: @json(route('vendedores.store')),
            vendedorUpdateBase: @json(url('vendedores')),
            vendedorDestroyBase: @json(url('vendedores')),
            categoriaVentaStore: @json(route('categorias.venta.store')),
            categoriaUpdateBase: @json(url('categorias')),
            categoriaDestroyBase: @json(url('categorias')),
        },
        vendedores: @json($vendedores->map(fn ($v) => ['id' => $v->id, 'nombre' => $v->nombre])),
        categorias: @json($categoriasVenta->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->nombre, 'es_sistema' => $c->es_sistema])),
    };
</script>
@vite(['resources/js/tiendanube.js'])

<script>
(function () {
    const rutas = {
        certificado: @json(route('configuracion.arca.certificado.guardar')),
        puntoVenta: @json(route('configuracion.arca.puntos-venta.guardar')),
        puntoVentaEstadoBase: @json(url('configuracion/arca/puntos-venta')),
    };

    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) {
            window.toastr[tipo](mensaje);
        }
    }

    document.getElementById('form-certificado-arca').addEventListener('submit', function (e) {
        e.preventDefault();
        const formData = new FormData(this);
        fetch(rutas.certificado, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' },
            body: formData,
        })
            .then((r) => r.json().then((data) => ({ ok: r.ok, data })))
            .then(({ ok, data }) => {
                if (!ok) { throw data; }
                toast('success', data.mensaje);
                window.location.reload();
            })
            .catch((err) => toast('error', err.message || 'No se pudo guardar el certificado.'));
    });

    document.getElementById('form-punto-venta').addEventListener('submit', function (e) {
        e.preventDefault();
        const formData = new FormData(this);
        const payload = Object.fromEntries(formData.entries());
        payload.por_defecto = formData.has('por_defecto');
        fetch(rutas.puntoVenta, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
            },
            body: JSON.stringify(payload),
        })
            .then((r) => r.json().then((data) => ({ ok: r.ok, data })))
            .then(({ ok, data }) => {
                if (!ok) { throw data; }
                toast('success', data.mensaje);
                window.location.reload();
            })
            .catch((err) => toast('error', err.message || 'No se pudo guardar el Punto de Venta.'));
    });

    document.querySelectorAll('.js-punto-venta-estado').forEach((input) => {
        input.addEventListener('change', function () {
            fetch(rutas.puntoVentaEstadoBase + '/' + this.dataset.id + '/estado', {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                },
                body: JSON.stringify({ activo: this.checked }),
            })
                .then((r) => r.json())
                .then((data) => toast('success', data.mensaje))
                .catch(() => toast('error', 'No se pudo actualizar el Punto de Venta.'));
        });
    });
})();
</script>

<script>
    window.ConfiguracionVentasConfig = {
        rutas: { guardar: @json(route('configuracion.ventas.guardar')) },
    };
</script>
@vite(['resources/js/configuracion-ventas.js'])

<script>
    window.VendedoresConfig = {
        rutas: {
            data: @json(route('vendedores.data')),
            store: @json(route('vendedores.store')),
            base: @json(url('vendedores')),
        },
    };
</script>
@vite(['resources/js/configuracion-vendedores.js'])

<script>
    window.AgendaConfig = {
        rutas: { mostrar: @json(route('configuracion.agenda.mostrar')), guardar: @json(route('configuracion.agenda.guardar')) },
    };
</script>
@vite(['resources/js/configuracion-agenda.js'])

<script>
    window.BotMercadoLibreConfig = {
        rutas: {
            guardar: @json(route('configuracion.mercadolibre.bot.guardar')),
            fueraHorario: @json(route('configuracion.mercadolibre.bot.fuera-horario')),
            preguntasAutomaticas: @json(route('configuracion.mercadolibre.bot.preguntas-automaticas')),
            postventaAutomatica: @json(route('configuracion.mercadolibre.bot.postventa-automatica')),
            postventaCaso: @json(route('configuracion.mercadolibre.bot.postventa-automatica.caso', ['caso' => '__caso__'])),
            reclamosPrimerContacto: @json(route('configuracion.mercadolibre.bot.reclamos-primer-contacto')),
            reclamosTextos: @json(route('configuracion.mercadolibre.bot.reclamos-textos')),
        },
        fueraHorario: @json($fueraHorario),
    };
</script>
@vite(['resources/js/configuracion-bot.js', 'resources/js/configuracion-bot-fuera-horario.js'])
@endsection
