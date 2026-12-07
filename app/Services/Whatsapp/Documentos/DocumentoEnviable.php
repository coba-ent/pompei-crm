<?php

namespace App\Services\Whatsapp\Documentos;

use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Cliente;
use App\Services\Documentos\PdfGenerado;

/**
 * Spec 117 — un documento del CRM que se puede mandar por WhatsApp.
 *
 * Es el único punto donde la integración conoce a Ventas y Presupuestos: sumar Notas de Crédito,
 * Remitos o Recibos es escribir otro adaptador y registrarlo en `DocumentosEnviables`.
 */
interface DocumentoEnviable
{
    /** Clave corta que se guarda en `wa_mensajes.origen_tipo` (`venta`, `presupuesto`). */
    public function tipo(): string;

    public function id(): int;

    public function uso(): UsoPlantilla;

    public function cliente(): ?Cliente;

    /** "Venta 0001-00001234" — queda como snapshot en el historial. */
    public function etiqueta(): string;

    public function url(): string;

    /** Permiso necesario para enviarlo: el mismo que para verlo. */
    public function permiso(): string;

    public function pdf(): PdfGenerado;

    /** @return array<string, ?string> valor de `DatoPlantilla` → valor crudo (puede ser vacío) */
    public function datos(): array;
}
