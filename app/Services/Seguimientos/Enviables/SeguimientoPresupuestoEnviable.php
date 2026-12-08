<?php

namespace App\Services\Seguimientos\Enviables;

use App\Enums\Whatsapp\DatoPlantilla;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Cliente;
use App\Models\Presupuesto;
use App\Services\Documentos\GeneradorPdf;
use App\Services\Documentos\PdfGenerado;
use App\Services\Seguimientos\VentanaEnvio;
use App\Services\Whatsapp\Documentos\DocumentoEnviable;
use App\Services\Whatsapp\Documentos\PresupuestoEnviable;
use Carbon\Carbon;

/**
 * Spec 118 (research R3) — el presupuesto, enviado como seguimiento: mismo PDF y mismo origen
 * (`presupuesto`, así aparece en sus "Envíos anteriores"), pero con la plantilla del uso
 * "Seguimiento de presupuesto" y los días desde la emisión.
 */
class SeguimientoPresupuestoEnviable implements DocumentoEnviable
{
    private readonly PresupuestoEnviable $base;

    public function __construct(private readonly Presupuesto $presupuesto, GeneradorPdf $generador)
    {
        $this->base = new PresupuestoEnviable($presupuesto, $generador);
    }

    public function tipo(): string
    {
        return $this->base->tipo();
    }

    public function id(): int
    {
        return $this->base->id();
    }

    public function uso(): UsoPlantilla
    {
        return UsoPlantilla::SeguimientoPresupuesto;
    }

    public function cliente(): ?Cliente
    {
        return $this->base->cliente();
    }

    public function etiqueta(): string
    {
        return $this->base->etiqueta().' (seguimiento)';
    }

    public function url(): string
    {
        return $this->base->url();
    }

    public function permiso(): string
    {
        return $this->base->permiso();
    }

    public function pdf(): PdfGenerado
    {
        return $this->base->pdf();
    }

    public function datos(): array
    {
        $datos = $this->base->datos();
        $emision = $this->presupuesto->fecha_emision;
        $hoy = Carbon::now(VentanaEnvio::ZONA)->startOfDay();
        $datos[DatoPlantilla::DiasDesdeEmision->value] = $emision
            ? (string) max(0, (int) Carbon::parse($emision->format('Y-m-d'), VentanaEnvio::ZONA)->diffInDays($hoy))
            : null;

        return $datos;
    }
}
