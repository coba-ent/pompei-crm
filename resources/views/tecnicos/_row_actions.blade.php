<div class="dropdown">
    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-display="static">
        Acciones
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        @can('tecnicos.editar')
            <li><a class="dropdown-item js-editar-tecnico" href="#" data-id="{{ $tecnico->id }}">Editar</a></li>
            <li>
                <a class="dropdown-item js-toggle-activo-tecnico" href="#" data-id="{{ $tecnico->id }}" data-activo="{{ $tecnico->activo ? '1' : '0' }}">
                    {{ $tecnico->activo ? 'Desactivar' : 'Activar' }}
                </a>
            </li>
        @endcan
        @can('tecnicos.eliminar')
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger js-eliminar-tecnico" href="#" data-id="{{ $tecnico->id }}">Eliminar</a></li>
        @endcan
    </ul>
</div>
