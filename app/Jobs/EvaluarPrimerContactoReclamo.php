<?php

namespace App\Jobs;

use App\Models\Integraciones\MercadoLibreReclamo;
use App\Services\MercadoLibre\Reclamos\PrimerContactoReclamo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Spec 136, US4 — evalúa y, si corresponde, manda el primer mensaje del bot en un reclamo. Sin reintentos: un
 * mensaje en un reclamo no se borra; si falla queda anotado y el reclamo sigue para una persona.
 */
class EvaluarPrimerContactoReclamo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 120;

    public int $tries = 1;

    public function __construct(public readonly int $reclamoId) {}

    public function handle(PrimerContactoReclamo $primerContacto): void
    {
        $reclamo = MercadoLibreReclamo::find($this->reclamoId);

        if ($reclamo && PrimerContactoReclamo::candidato($reclamo)) {
            $primerContacto->evaluar($reclamo);
        }
    }
}
