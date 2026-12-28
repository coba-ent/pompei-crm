@extends('layouts.default')

@section('content')
{{-- Spec 134 — Mensajería → Reclamos de Mercado Libre: todos los reclamos en que Pompei es la parte reclamada.
     Por defecto oculta las cancelaciones del comprador (se ven filtrando por ese tipo). --}}
<div class="content-body">
    <div class="container-fluid">
        <div class="row align-items-center mb-3">
            <div class="col">
                <h4 class="mb-0">Reclamos de Mercado Libre</h4>
                <div class="small text-muted">Se consultan a Mercado Libre cada 10 minutos. Los que esperan a Pompei aparecen también en la barra de arriba.</div>
            </div>
        </div>

        <div class="card h-auto">
            <div class="card-body">
                <div class="row g-2 align-items-end mb-3">
                    <div class="col-12 col-md-auto">
                        <label class="form-label small mb-1 d-block">Ver</label>
                        <div class="btn-group btn-group-sm" role="group" aria-label="Vista" id="reclamos-vistas">
                            <button type="button" class="btn btn-outline-primary" data-vista="me_toca">Me toca</button>
                            <button type="button" class="btn btn-outline-primary" data-vista="abiertos">Abiertos</button>
                            <button type="button" class="btn btn-outline-primary" data-vista="cerrados">Cerrados</button>
                            <button type="button" class="btn btn-outline-primary active" data-vista="todos">Todos</button>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small mb-1" for="reclamos-f-tipo">Tipo</label>
                        <select class="form-select form-select-sm" id="reclamos-f-tipo" multiple style="width:100%">
                            @foreach ($tipos as $valor => $texto)
                                <option value="{{ $valor }}">{{ $texto }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md text-md-end" id="dt-buttons-reclamos"></div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-hover w-100" id="tabla-reclamos">
                        <thead>
                            <tr>
                                <th class="no-colvis"></th>
                                <th>Reclamo</th>
                                <th>Abierto</th>
                                <th>Comprador</th>
                                <th>Producto</th>
                                <th>Tipo</th>
                                <th>Motivo</th>
                                <th>Etapa</th>
                                <th>Le toca a</th>
                                <th>Vence</th>
                                <th>Reputación</th>
                                <th>Estado</th>
                                <th>Venta</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('local-js')
@include('mensajeria.partials.reclamo-ficha')
<script>
    window.ReclamosConfig = { rutas: { datatable: @json(route('mensajeria.reclamos.datatable')) } };
</script>
@vite(['resources/js/reclamo-ficha.js', 'resources/js/reclamos.js'])
@endsection
