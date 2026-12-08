<?php

namespace App\Observers;

use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Models\Presupuesto;
use App\Models\Seguimientos\Seguimiento;
use App\Services\Seguimientos\ProgramadorSeguimientos;
use App\Services\Seguimientos\VerificadorVigencia;

/**
 * Spec 118 (research R1) — cancela al instante el seguimiento programado de un presupuesto que deja
 * de calificar (pasó a venta, se rechazó, se aceptó o se eliminó), para que la pantalla lo muestre
 * enseguida. No es la única barrera: el envío vuelve a verificarlo justo antes de llamar a Meta.
 */
class PresupuestoSeguimientoObserver
{
    public function __construct(private readonly ProgramadorSeguimientos $programador) {}

    public function updated(Presupuesto $presupuesto): void
    {
        if (! $presupuesto->wasChanged(['venta_id', 'estado'])) {
            return;
        }

        if ($motivo = VerificadorVigencia::motivoPresupuesto($presupuesto)) {
            $this->cancelar($presupuesto, $motivo);
        }
    }

    /** `deleting` y no `deleted`: la FK queda en null al borrar y se perdería el vínculo. */
    public function deleting(Presupuesto $presupuesto): void
    {
        $this->cancelar($presupuesto, MotivoSeguimiento::PresupuestoEliminado);
    }

    private function cancelar(Presupuesto $presupuesto, MotivoSeguimiento $motivo): void
    {
        $this->programador->cancelarTodos(
            Seguimiento::query()->where('presupuesto_id', $presupuesto->id),
            $motivo,
            auth()->id(),
        );
    }
}
