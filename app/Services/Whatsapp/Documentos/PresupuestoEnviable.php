<?php

namespace App\Services\Whatsapp\Documentos;

use App\Enums\Whatsapp\DatoPlantilla;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Cliente;
use App\Models\DatosEmpresa;
use App\Models\Presupuesto;
use App\Services\Documentos\GeneradorPdf;
use App\Services\Documentos\PdfGenerado;
use App\Services\Whatsapp\NombreCliente;

/** Spec 117 — un Presupuesto como documento enviable por WhatsApp. */
class PresupuestoEnviable implements DocumentoEnviable
{
    public function __construct(private readonly Presupuesto $presupuesto, private readonly GeneradorPdf $generador) {}

    public function tipo(): string
    {
        return 'presupuesto';
    }

    public function id(): int
    {
        return (int) $this->presupuesto->id;
    }

    public function uso(): UsoPlantilla
    {
        return UsoPlantilla::EnvioPresupuesto;
    }

    public function cliente(): ?Cliente
    {
        return $this->presupuesto->cliente;
    }

    public function etiqueta(): string
    {
        return 'Presupuesto '.GeneradorPdf::numeroPresupuesto($this->presupuesto);
    }

    public function url(): string
    {
        return route('presupuestos.show', $this->presupuesto);
    }

    public function permiso(): string
    {
        return 'presupuestos.ver';
    }

    public function pdf(): PdfGenerado
    {
        return $this->generador->presupuesto($this->presupuesto);
    }

    public function datos(): array
    {
        $cliente = $this->presupuesto->cliente;

        return [
            DatoPlantilla::ClienteNombre->value => NombreCliente::paraSaludo($cliente),
            DatoPlantilla::DocumentoTipo->value => 'Presupuesto',
            DatoPlantilla::DocumentoNumero->value => GeneradorPdf::numeroPresupuesto($this->presupuesto),
            DatoPlantilla::DocumentoFecha->value => $this->presupuesto->fecha_emision?->format('d/m/Y'),
            DatoPlantilla::DocumentoTotal->value => '$ '.number_format((float) $this->presupuesto->total, 2, ',', '.'),
            DatoPlantilla::EmpresaNombre->value => DatosEmpresa::instancia()?->razon_social,
            DatoPlantilla::VendedorNombre->value => $this->presupuesto->vendedor?->nombre,
        ];
    }
}
