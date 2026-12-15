<?php

namespace App\Services\Documentos;

use App\Models\DatosEmpresa;
use App\Models\Presupuesto;
use App\Models\Venta;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Endroid\QrCode\Builder\Builder;

/**
 * Spec 117 (research R11) — único armado de los PDFs de Venta y Presupuesto.
 *
 * Antes vivía dentro de cada controlador; se extrajo para que "Ver Detalle" y el envío por WhatsApp
 * manden **el mismo** documento (encabezado emisor, QR de ARCA, bonificación — specs 034/098/105).
 * El controlador hace `stream()` del objeto; WhatsApp usa los bytes.
 */
class GeneradorPdf
{
    public function documentoVenta(Venta $venta): DocumentoPdf
    {
        $venta->load(['items', 'conceptos', 'cliente.condicionIva', 'categoria', 'listaPrecio', 'vendedor', 'comprobanteFiscal.puntoVenta', 'cobros.cuentaTesoreria']);
        $datosEmpresa = DatosEmpresa::instancia();

        $qrDataUri = null;
        if ($url = $venta->comprobanteFiscal?->urlQrAfip()) {
            $qrDataUri = (new Builder)
                ->build(data: $url, size: 150)
                ->getDataUri();
        }

        return Pdf::loadView('ventas.pdf', compact('venta', 'qrDataUri', 'datosEmpresa'));
    }

    public function documentoPresupuesto(Presupuesto $presupuesto): DocumentoPdf
    {
        $presupuesto->load(['items', 'conceptos', 'cliente.condicionIva', 'categoria', 'listaPrecio', 'vendedor']);
        $datosEmpresa = DatosEmpresa::instancia();

        return Pdf::loadView('presupuestos.pdf', compact('presupuesto', 'datosEmpresa'));
    }

    public function venta(Venta $venta): PdfGenerado
    {
        return new PdfGenerado(
            $this->documentoVenta($venta)->output(),
            'Venta-'.self::paraArchivo(self::numeroVenta($venta)).'.pdf',
        );
    }

    /** El mismo documento que la Venta, con nombre de factura para el comprador (spec 127). */
    public function factura(Venta $venta): PdfGenerado
    {
        $f = $venta->comprobanteFiscal;

        return new PdfGenerado(
            $this->documentoVenta($venta)->output(),
            "Factura-{$f->tipo_comprobante}-".self::paraArchivo((string) $f->numero).'.pdf',
        );
    }

    public function presupuesto(Presupuesto $presupuesto): PdfGenerado
    {
        return new PdfGenerado(
            $this->documentoPresupuesto($presupuesto)->output(),
            'Presupuesto-'.self::paraArchivo(self::numeroPresupuesto($presupuesto)).'.pdf',
        );
    }

    /** El número que imprime el PDF de la Venta: el fiscal si tiene CAE, si no el interno. */
    public static function numeroVenta(Venta $venta): string
    {
        $comprobante = $venta->comprobanteFiscal;

        return (string) ($comprobante && $comprobante->aprobado() ? $comprobante->numero : $venta->nro_comprobante);
    }

    /** El número que imprime el PDF del Presupuesto ("PRESUPUESTO {id}"). */
    public static function numeroPresupuesto(Presupuesto $presupuesto): string
    {
        return (string) $presupuesto->id;
    }

    private static function paraArchivo(string $numero): string
    {
        $limpio = preg_replace('/[^A-Za-z0-9\-]/', '', $numero);

        return $limpio !== '' ? $limpio : 'sn';
    }
}
