<?php

namespace App\Services\MercadoLibre\Reclamos;

use App\Models\Integraciones\MercadoLibreReclamo;
use App\Services\MercadoLibre\Bot\ReglasSeguridad;

/**
 * Spec 136 (FR-021, research R4) — grupo del motivo de un reclamo: `arrepentimiento`, `danado`, `diferente` o
 * `no_recibido`, por un mapa fijo de `reason_id` y, si no encaja, por palabras del motivo y del problema. Los "Llegó
 * bien pero…" (PDD9946, PDD9949…) son motivos padre: se clasifican por el detalle. Lo que no encaja queda sin grupo.
 */
class GruposReclamo
{
    public static function de(MercadoLibreReclamo $reclamo): ?string
    {
        $grupos = (array) config('bot_mensajeria.reclamos.grupos', []);
        $motivo = strtoupper((string) $reclamo->motivo_id);

        foreach ($grupos as $grupo => $regla) {
            if (in_array($motivo, (array) ($regla['motivos'] ?? []), true)) {
                return $grupo;
            }
            foreach ((array) ($regla['prefijos'] ?? []) as $prefijo) {
                if ($motivo !== '' && str_starts_with($motivo, $prefijo)) {
                    return $grupo;
                }
            }
        }

        $texto = ReglasSeguridad::normalizar(trim($reclamo->problema.' '.$reclamo->motivo_texto));
        if ($texto === '') {
            return null;
        }

        foreach ($grupos as $grupo => $regla) {
            foreach ((array) ($regla['palabras'] ?? []) as $palabra) {
                if (str_contains($texto, ReglasSeguridad::normalizar($palabra))) {
                    return $grupo;
                }
            }
        }

        return null;
    }
}
