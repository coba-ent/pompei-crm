<?php

namespace App\Services\Arca;

use App\Models\Venta;
use App\Services\Arca\Excepciones\ArcaNoDisponibleException;
use App\Services\Arca\Excepciones\ArcaRechazoException;
use App\Services\Arca\Excepciones\CertificadoNoConfiguradoException;

/**
 * Emisión de UNA Venta ante ARCA (spec 109, extraído de VentaController::enviarArca()).
 *
 * **Por qué existe este servicio**: el envío individual (spec 040) y el masivo (spec 109) tienen que
 * producir, para una misma Venta, exactamente el mismo resultado fiscal (FR-028). Con dos
 * implementaciones eso es una promesa; con una sola es un hecho estructural. El proyecto ya pagó
 * este error una vez: la corrección del DocTipo del 14/08/2026 tuvo que centralizarse en
 * `Cliente::datosFiscalesArca()` justamente porque Ventas y NC/ND duplicaban el armado del receptor.
 *
 * **No decide elegibilidad.** Quien llama es responsable de haber verificado
 * `Venta::puedeEnviarseAArca()` inmediatamente antes (FR-027) — en el lote esa verificación es la
 * barrera contra la doble emisión ante el fisco.
 */
class EnvioArcaVenta
{
    public function __construct(
        private readonly EmisorComprobante $emisorComprobante,
    ) {}

    /**
     * Emite la Venta y devuelve el desenlace.
     *
     * `ArcaRechazoException` se traduce a un resultado `rechazado` (es el desenlace de ESTA Venta),
     * mientras que `ArcaNoDisponibleException` se deja **propagar**: no es un problema de la Venta
     * sino del servicio, y en un lote tiene que cortar el procesamiento entero (FR-023) en lugar de
     * seguir golpeando un servicio caído.
     *
     * @throws ArcaNoDisponibleException      ARCA no responde — corta el lote.
     * @throws CertificadoNoConfiguradoException Precondición global — no se llegó a contactar a ARCA.
     */
    public function enviar(Venta $venta): ResultadoEnvio
    {
        $venta->load(['cliente.condicionIva', 'items']);

        try {
            $this->emisorComprobante->emitir($venta, $this->payload($venta));
        } catch (ArcaRechazoException $e) {
            return ResultadoEnvio::rechazado($venta->id, $e->getMessage());
        }

        // `comprobanteFiscal()` devuelve el VIGENTE (aprobado primero, luego último intento) gracias
        // al orden explícito de la relación. Nunca reemplazar por un morphOne pelado: devolvería un
        // intento arbitrario —en la práctica el rechazo más viejo— y el resultado saldría sin CAE
        // pese a haberse aprobado (incidente del 14/08/2026, Venta 24447).
        return ResultadoEnvio::aprobado($venta->id, $venta->comprobanteFiscal()->first());
    }

    /**
     * Payload fiscal de la Venta. Movido sin cambios desde VentaController::enviarArca():
     * cualquier corrección fiscal futura se hace acá y la heredan los dos caminos de envío.
     */
    private function payload(Venta $venta): array
    {
        return [
            'tipo_comprobante' => $venta->tipo_comprobante,
            'fecha' => $venta->fecha_emision,
            'cliente' => $venta->cliente?->datosFiscalesArca() ?? [],
            'neto' => (float) $venta->subtotal_con_descuento,
            'iva' => round((float) $venta->total - (float) $venta->subtotal_con_descuento, 2),
            'total' => (float) $venta->total,
            'items' => $venta->items->map(fn ($item) => [
                'neto' => (float) $item->subtotal,
                'iva_pct' => (float) $item->iva_pct,
            ])->all(),
        ];
    }
}
