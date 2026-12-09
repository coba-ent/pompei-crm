@extends('layouts.default')

@php
    $ivaTotal = $presupuesto->items->sum(fn ($i) => (float) $i->subtotal_con_iva - (float) $i->subtotal);
@endphp

@section('content')
<div class="content-body">
    <div class="container-fluid">
        <div class="row mb-3">
            <div class="col-sm-6">
                <a href="{{ route('presupuestos.index') }}" class="btn btn-light btn-sm">
                    <i class="fas fa-arrow-left me-1"></i> Volver
                </a>
            </div>
            <div class="col-sm-6 text-end">
                @if (! $presupuesto->convertido())
                    <button type="button" class="btn btn-success btn-sm" id="btn-crear-venta" data-url="{{ route('presupuestos.crearVenta', $presupuesto) }}">
                        <i class="fas fa-shopping-cart me-1"></i> Crear Venta
                    </button>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    @if ($datosEmpresa && $datosEmpresa->ruta_logo)
                        <img src="{{ asset('storage/'.$datosEmpresa->ruta_logo) }}" alt="Logo" style="max-width:120px; max-height:80px;">
                    @else
                        <a href="{{ route('configuracion.mi-perfil.index') }}" class="text-muted text-decoration-none">
                            <i class="fas fa-image fa-2x"></i><div>Agregar Mi Logo</div>
                        </a>
                    @endif
                    <div class="text-end">
                        <h4 class="mb-0">PRESUPUESTO {{ $presupuesto->id }}</h4>
                        <div>Fecha de Emisión: {{ optional($presupuesto->fecha_emision)->format('d/m/Y') }}</div>
                    </div>
                </div>

                @if ($presupuesto->fecha_validez)
                    <div class="border rounded p-2 mb-3 fw-bold">
                        Fecha de Vto. del Presupuesto: {{ $presupuesto->fecha_validez->format('d/m/Y') }}
                    </div>
                @endif

                <div class="border rounded p-3 mb-4">
                    <div class="row">
                        <div class="col-md-6">
                            <div><strong>Cliente:</strong> {{ optional($presupuesto->cliente)->nombre }}</div>
                            @if (filled(optional($presupuesto->cliente)->nombre_pila))
                                <div><strong>Nombre:</strong> {{ optional($presupuesto->cliente)->nombre_pila }}</div>
                            @endif
                            @if (filled(optional($presupuesto->cliente)->apellido))
                                <div><strong>Apellido:</strong> {{ optional($presupuesto->cliente)->apellido }}</div>
                            @endif
                            <div><strong>Teléfono:</strong> {{ optional($presupuesto->cliente)->telefonoParaComprobante() ?: '-' }}</div>
                            <div><strong>Domicilio:</strong> {{ optional($presupuesto->cliente)->domicilioParaComprobante() ?: '-' }}</div>
                        </div>
                        <div class="col-md-6">
                            <div><strong>CUIT:</strong> {{ optional($presupuesto->cliente)->cuit ?: '-' }}</div>
                            <div><strong>Condición IVA:</strong> {{ optional(optional($presupuesto->cliente)->condicionIva)->nombre ?: '-' }}</div>
                            <div><strong>Categoría:</strong> {{ optional($presupuesto->categoria)->nombre ?: '-' }}</div>
                            <div><strong>Vendedor:</strong> {{ optional($presupuesto->vendedor)->nombre ?: '-' }}</div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive mb-4">
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Descripción</th>
                                <th>Cant.</th>
                                <th>Precio Unitario</th>
                                <th>Bonif.</th>
                                <th>Subtotal</th>
                                <th>Alícuota IVA</th>
                                <th>Subtotal c/IVA</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($presupuesto->items as $item)
                                <tr>
                                    <td>{{ optional($item->producto)->codigo }}</td>
                                    <td>{{ $item->descripcion }}</td>
                                    <td>{{ rtrim(rtrim(number_format((float) $item->cantidad, 3, ',', '.'), '0'), ',') }}</td>
                                    <td>$ {{ number_format((float) $item->precio_unitario, 2, ',', '.') }}</td>
                                    <td>{{ $item->bonifEfectivaEtiqueta() }}</td>
                                    <td>$ {{ number_format((float) $item->subtotal, 2, ',', '.') }}</td>
                                    <td>{{ \App\Models\Producto::etiquetaIva($item->iva_pct) }}</td>
                                    <td>$ {{ number_format((float) $item->subtotal_con_iva, 2, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($presupuesto->conceptos->isNotEmpty())
                    <div class="table-responsive mb-4">
                        <table class="table table-sm">
                            @foreach ($presupuesto->conceptos as $concepto)
                                <tr>
                                    <td>{{ $concepto->concepto }}</td>
                                    <td class="text-end">$ {{ number_format((float) $concepto->monto, 2, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                @endif

                <div class="row justify-content-end mb-4">
                    <div class="col-md-4">
                        <table class="table table-sm">
                            @if ($presupuesto->descuento > 0)
                                <tr><td>Subtotal sin Descuento</td><td class="text-end">$ {{ number_format((float) $presupuesto->subtotal_sin_descuento, 2, ',', '.') }}</td></tr>
                                <tr><td>Descuento General ({{ rtrim(rtrim(number_format((float) $presupuesto->descuento_general_pct, 2, ',', '.'), '0'), ',') }}%)</td><td class="text-end">-$ {{ number_format((float) $presupuesto->descuento, 2, ',', '.') }}</td></tr>
                            @endif
                            <tr><td>Importe Neto Gravado</td><td class="text-end">$ {{ number_format((float) $presupuesto->subtotal_con_descuento, 2, ',', '.') }}</td></tr>
                            <tr><td>IVA</td><td class="text-end">$ {{ number_format($ivaTotal, 2, ',', '.') }}</td></tr>
                            <tr class="fw-bold"><td>Total Presupuesto</td><td class="text-end">$ {{ number_format((float) $presupuesto->total, 2, ',', '.') }}</td></tr>
                        </table>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6"><strong>Formas de Pago:</strong> {{ $presupuesto->formas_pago ?: '-' }}</div>
                    <div class="col-md-6"><strong>Métodos de Envío:</strong> {{ $presupuesto->metodos_envio ?: '-' }}</div>
                </div>
                @if ($presupuesto->nota_cliente)
                    <div class="row mt-2">
                        <div class="col-12">
                            <strong>Nota para el Cliente:</strong>
                            <p class="mb-0">{{ $presupuesto->nota_cliente }}</p>
                        </div>
                    </div>
                @endif
            </div>
            <div class="card-footer text-end">
                <button type="button" class="btn btn-outline-secondary disabled" title="Próximamente">Enviar Presupuesto</button>
                @if (\App\Models\Integraciones\WhatsappConfiguracion::configuradaEnRequest())
                    <button type="button" class="btn btn-outline-success js-whatsapp-enviar" data-tipo="presupuesto" data-id="{{ $presupuesto->id }}"><i class="fab fa-whatsapp me-1"></i>Enviar por WhatsApp</button>
                    @can('seguimientos.gestionar')
                        @if (! $presupuesto->convertido())
                            <button type="button" class="btn btn-outline-primary js-seguimiento-programar" data-id="{{ $presupuesto->id }}"><i class="far fa-clock me-1"></i>Programar seguimiento</button>
                        @endif
                    @endcan
                @endif
                <button type="button" class="btn btn-outline-primary" id="btn-imprimir" data-url="{{ route('presupuestos.pdf', $presupuesto) }}">Imprimir Presupuesto</button>
                <button type="button" class="btn btn-outline-primary" id="btn-exportar" data-url="{{ route('presupuestos.pdf', $presupuesto) }}">Exportar Presupuesto</button>
                @if (! $presupuesto->convertido())
                    <a href="{{ route('presupuestos.edit', $presupuesto) }}" class="btn btn-primary">Editar</a>
                @endif
            </div>
        </div>

        {{-- Spec 118 (FR-012): seguimiento programado y los ya enviados/cancelados de este presupuesto.
             Lo arma resources/js/seguimiento-programar.js a partir del contexto. --}}
        @if (\App\Models\Integraciones\WhatsappConfiguracion::configuradaEnRequest())
            @can('seguimientos.gestionar')
                <div class="card h-auto d-none" id="seg-presupuesto-card" data-id="{{ $presupuesto->id }}">
                    <div class="card-header"><h5 class="card-title mb-0"><i class="far fa-clock me-1"></i> Seguimiento por WhatsApp</h5></div>
                    <div class="card-body" id="seg-presupuesto-cuerpo"></div>
                </div>
            @endcan
        @endif
    </div>
</div>
@endsection

@section('local-js')
<script>
    document.getElementById('btn-imprimir')?.addEventListener('click', function () {
        if (window.AppPdf) {
            window.AppPdf.abrir(this.dataset.url, 'Presupuesto');
        } else {
            window.open(this.dataset.url, '_blank');
        }
    });
    document.getElementById('btn-exportar')?.addEventListener('click', function () {
        if (window.AppPdf) {
            window.AppPdf.abrir(this.dataset.url, 'Presupuesto');
        } else {
            window.open(this.dataset.url, '_blank');
        }
    });
    document.getElementById('btn-crear-venta')?.addEventListener('click', function () {
        const btn = this;
        btn.disabled = true;
        fetch(btn.dataset.url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
        })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    window.location.href = data.redirect;
                } else {
                    btn.disabled = false;
                    toastr.error(data.mensaje || 'No se pudo crear la venta.');
                }
            })
            .catch(() => {
                btn.disabled = false;
                toastr.error('No se pudo crear la venta.');
            });
    });
</script>
@endsection
