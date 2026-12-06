@extends('layouts.default')

@section('content')
<div class="content-body">
    <div class="container-fluid">
        <div class="row align-items-center mb-3">
            <div class="col-sm-6">
                <h4 class="mb-0">Técnicos</h4>
            </div>
            <div class="col-sm-6 text-sm-end">
                @can('tecnicos.crear')
                    <button type="button" class="btn btn-primary" id="btn-nuevo-tecnico">
                        <i class="fas fa-plus me-1"></i> Nuevo Técnico
                    </button>
                @endcan
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table id="tabla-tecnicos" class="table table-hover display nowrap" style="width:100%">
                        <thead>
                            <tr>
                                <th>Id</th>
                                <th>Nombre</th>
                                <th>Teléfono</th>
                                <th>Especialidad</th>
                                <th>Activo</th>
                                <th>Planificaciones</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@include('tecnicos._modal')

<div class="modal fade" id="modal-eliminar-tecnico" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Eliminar Técnico</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                ¿Confirmás que querés eliminar este técnico? Esta acción no se puede deshacer.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="btn-confirmar-eliminar-tecnico">Eliminar</button>
            </div>
        </div>
    </div>
</div>

@section('local-js')
<script>
    window.TecnicosConfig = {
        rutas: {
            data: "{{ route('tecnicos.data') }}",
            base: "{{ url('tecnicos') }}",
        },
    };
</script>
@vite(['resources/js/tecnicos.js'])
@endsection
@endsection
