<?php

namespace App\Support;

use App\Models\CertificadoFiscal;

/**
 * Spec 119 — la facturación electrónica ya no depende de un switch de "Funciones Avanzadas": está
 * disponible cuando el negocio tiene cargado un certificado fiscal activo, que es lo único que hace
 * falta para emitir. Se memoriza por request porque `puedeEnviarseAArca()` se evalúa por venta
 * (envío masivo, spec 109).
 */
class FacturacionElectronica
{
    public static function habilitada(): bool
    {
        // Fuera de un request HTTP (worker de colas, comandos) no se memoriza: el proceso vive mucho
        // y el certificado puede cargarse o desactivarse mientras tanto.
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return CertificadoFiscal::activo() !== null;
        }

        $atributos = request()->attributes;
        $llave = 'facturacion_electronica_habilitada';

        if (! $atributos->has($llave)) {
            $atributos->set($llave, CertificadoFiscal::activo() !== null);
        }

        return (bool) $atributos->get($llave);
    }
}
