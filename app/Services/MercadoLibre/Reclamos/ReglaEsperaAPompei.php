<?php

namespace App\Services\MercadoLibre\Reclamos;

use App\Models\Integraciones\MercadoLibreReclamo;

/**
 * Spec 134, research R4 — cuándo un reclamo espera a Pompei (FR-009): abierto, que no sea una cancelación u otro
 * tipo informativo, y que le toque a Pompei según Mercado Libre, o tenga una acción obligatoria, o esté en mediación.
 * Mercado Libre nombra al responsable tanto `seller` como `respondent`: valen los dos.
 */
class ReglaEsperaAPompei
{
    public static function espera(MercadoLibreReclamo $reclamo): bool
    {
        if ($reclamo->estado !== MercadoLibreReclamo::ABIERTO || in_array($reclamo->tipo, MercadoLibreReclamo::TIPOS_INFORMATIVOS, true)) {
            return false;
        }

        return in_array($reclamo->responsable_accion, ['seller', 'respondent'], true)
            || (string) $reclamo->accion_obligatoria !== ''
            || $reclamo->etapa === 'dispute';
    }
}
