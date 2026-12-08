<?php

namespace App\Services\Seguimientos\Enviables;

use App\Enums\Whatsapp\DatoPlantilla;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Cliente;
use App\Models\DatosEmpresa;
use App\Models\Seguimientos\RecambioCliente;
use App\Models\Seguimientos\Seguimiento;
use App\Services\Documentos\PdfGenerado;
use App\Services\Whatsapp\Documentos\DocumentoEnviable;
use App\Services\Whatsapp\NombreCliente;
use LogicException;

/**
 * Spec 118 — recordatorio de recambio: plantilla sin PDF. El origen del mensaje es el propio
 * seguimiento (`recambio` + id), porque no hay un documento del cliente que lo represente.
 */
class RecordatorioRecambioEnviable implements DocumentoEnviable
{
    public function __construct(private readonly Seguimiento $seguimiento) {}

    public function tipo(): string
    {
        return 'recambio';
    }

    public function id(): int
    {
        return (int) $this->seguimiento->id;
    }

    public function uso(): UsoPlantilla
    {
        return UsoPlantilla::RecordatorioRecambio;
    }

    public function cliente(): ?Cliente
    {
        return $this->seguimiento->cliente;
    }

    public function etiqueta(): string
    {
        return 'Recambio: '.mb_substr($this->seguimiento->productoRecambio?->nombreParaMensaje() ?? 'producto', 0, 120);
    }

    public function url(): string
    {
        return route('seguimientos.index');
    }

    public function permiso(): string
    {
        return 'seguimientos.gestionar';
    }

    public function pdf(): PdfGenerado
    {
        throw new LogicException('El recordatorio de recambio no lleva PDF.');
    }

    public function datos(): array
    {
        $producto = $this->seguimiento->productoRecambio;
        $integrante = $producto ? RecambioCliente::query()
            ->where('producto_recambio_id', $producto->id)
            ->where('cliente_id', $this->seguimiento->cliente_id)
            ->first() : null;
        $ultima = $integrante?->ultima_compra_en ?? $this->seguimiento->venta?->fecha_emision;

        return [
            DatoPlantilla::ClienteNombre->value => NombreCliente::paraSaludo($this->seguimiento->cliente),
            DatoPlantilla::ProductoNombre->value => $producto?->nombreParaMensaje(),
            DatoPlantilla::FechaUltimaCompra->value => $ultima?->format('d/m/Y'),
            DatoPlantilla::EmpresaNombre->value => DatosEmpresa::instancia()?->razon_social,
        ];
    }
}
