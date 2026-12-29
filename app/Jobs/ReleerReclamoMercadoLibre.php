<?php

namespace App\Jobs;

use App\Services\MercadoLibre\Reclamos\SincronizadorReclamos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Spec 136, US7 — aviso de Mercado Libre de un reclamo (`claims` / `claims_actions`): lo vuelve a leer (lo crea si es
 * nuevo) y eso dispara el primer contacto. Varios avisos del mismo reclamo en 30 s se juntan en una lectura.
 */
class ReleerReclamoMercadoLibre implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 90;

    public int $tries = 2;

    public int $uniqueFor = 30;

    public function __construct(public readonly int $claimId) {}

    public function uniqueId(): string
    {
        return (string) $this->claimId;
    }

    public function handle(SincronizadorReclamos $sincronizador): void
    {
        $sincronizador->releerPorId($this->claimId);
    }
}
