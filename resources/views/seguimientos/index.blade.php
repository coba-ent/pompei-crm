@extends('layouts.default')

@section('content')
{{-- Spec 118 — Ingresos → Seguimientos: lo programado y lo enviado por WhatsApp (seguimiento de
     presupuestos y recordatorio de recambio). Pestañas Recambio y Configuración sólo Admin. --}}
<div class="content-body">
    <div class="container-fluid">
        <div class="row align-items-center mb-3">
            <div class="col">
                <h4 class="mb-0">Seguimientos</h4>
                <div class="small text-muted">Mensajes de WhatsApp que salen solos: seguimiento de presupuestos y recordatorio de recambio.</div>
            </div>
        </div>

        @foreach ($avisosUsos as $aviso)
            <div class="alert alert-warning py-2 small mb-2"><i class="fas fa-exclamation-triangle me-1"></i>{{ $aviso }} Los seguimientos quedan programados y salen cuando la plantilla esté aprobada y asignada
                @if ($esAdmin) (<a href="{{ route('configuracion.index') }}?tab=whatsapp" class="alert-link">Configuración → WhatsApp</a>)@endif.</div>
        @endforeach

        <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#seg-tab-lista" type="button" role="tab">Seguimientos</button></li>
            @if ($esAdmin)
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#seg-tab-recambio" type="button" role="tab" id="seg-tab-recambio-btn">Recambio</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#seg-tab-config" type="button" role="tab" id="seg-tab-config-btn">Configuración</button></li>
            @endif
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="seg-tab-lista" role="tabpanel">
                @include('seguimientos._tab_seguimientos')
            </div>
            @if ($esAdmin)
                <div class="tab-pane fade" id="seg-tab-recambio" role="tabpanel">
                    @include('seguimientos._tab_recambio')
                </div>
                <div class="tab-pane fade" id="seg-tab-config" role="tabpanel">
                    @include('seguimientos._tab_configuracion')
                </div>
            @endif
        </div>
    </div>
</div>

@include('seguimientos._modales')

@section('local-js')
<script>
    window.SeguimientosConfig = {
        puedeGestionar: @json($puedeGestionar),
        esAdmin: @json($esAdmin),
        rutas: {
            data: @json(route('seguimientos.data')),
            kpis: @json(route('seguimientos.kpis')),
            base: @json(url('seguimientos')),
            clientesOpciones: @json(route('clientes.opciones')),
            productosOpciones: @json(route('productos.opciones')),
            recambioBase: @json(url('seguimientos/recambio/productos')),
            configuracion: @json(url('seguimientos/configuracion')),
        },
    };
</script>
@vite(['resources/js/seguimientos.js'])
@endsection
@endsection
