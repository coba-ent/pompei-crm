<?php

namespace App\Services\Whatsapp\Documentos;

use App\Enums\Whatsapp\DatoPlantilla;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Cliente;
use App\Models\DatosEmpresa;
use App\Models\Venta;
use App\Services\Documentos\GeneradorPdf;
use App\Services\Documentos\PdfGenerado;
use App\Services\Whatsapp\NombreCliente;

/** Spec 117 — una Venta como documento enviable por WhatsApp. */
class VentaEnviable implements DocumentoEnviable
{
    public function __construct(private readonly Venta $venta, private readonly GeneradorPdf $generador) {}

    public function tipo(): string
    {
        return 'venta';
    }

    public function id(): int
    {
        return (int) $this->venta->id;
    }

    public function uso(): UsoPlantilla
    {
        return UsoPlantilla::EnvioVenta;
    }

    public function cliente(): ?Cliente
    {
        return $this->venta->cliente;
    }

    public function etiqueta(): string
    {
        return 'Venta '.GeneradorPdf::numeroVenta($this->venta);
    }

    public function url(): string
    {
        return route('ventas.show', $this->venta);
    }

    public function permiso(): string
    {
        return 'ventas.ver';
    }

    public function pdf(): PdfGenerado
    {
        return $this->generador->venta($this->venta);
    }

    public function datos(): array
    {
        $cliente = $this->venta->cliente;

        return [
            DatoPlantilla::ClienteNombre->value => NombreCliente::paraSaludo($cliente),
            DatoPlantilla::DocumentoTipo->value => 'Venta',
            DatoPlantilla::DocumentoNumero->value => GeneradorPdf::numeroVenta($this->venta),
            DatoPlantilla::DocumentoFecha->value => $this->venta->fecha_emision?->format('d/m/Y'),
            DatoPlantilla::DocumentoTotal->value => '$ '.number_format((float) $this->venta->total, 2, ',', '.'),
            DatoPlantilla::EmpresaNombre->value => DatosEmpresa::instancia()?->razon_social,
            DatoPlantilla::VendedorNombre->value => $this->venta->vendedor?->nombre,
        ];
    }
}
