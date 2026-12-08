<?php

namespace App\Services\Seguimientos;

use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Enums\Seguimientos\TipoSeguimiento;
use App\Models\Presupuesto;
use App\Models\Seguimientos\Seguimiento;
use App\Models\Seguimientos\SeguimientoConfiguracion;
use Carbon\Carbon;

/**
 * Spec 118 (research R7) — regla "a los N días de la emisión, si el presupuesto sigue pendiente y sin
 * venta". Sólo hacia adelante: presupuestos **creados** después de activar la regla (la emisión se
 * puede cargar en el pasado, por eso el corte es `created_at`). Uno por presupuesto: nunca vuelve a
 * crear el de un presupuesto que ya tuvo un seguimiento de la regla, aunque se haya cancelado, ni
 * duplica el que se programó con el botón.
 */
class ReconciliadorRegla
{
    public function __construct(
        private readonly ProgramadorSeguimientos $programador,
        private readonly VentanaEnvio $ventana,
    ) {}

    public function reconciliar(): int
    {
        $config = SeguimientoConfiguracion::actual();
        if (! $config->regla_activa || ! $config->regla_activada_en) {
            return 0;
        }

        $query = Presupuesto::query()
            ->where('created_at', '>=', $config->regla_activada_en)
            ->where('estado', 'pendiente')
            ->whereNull('venta_id')
            ->whereNotNull('cliente_id')
            ->whereNotIn('id', Seguimiento::query()->select('presupuesto_id')->whereNotNull('presupuesto_id')
                ->where(fn ($q) => $q->where('origen', OrigenSeguimiento::Regla->value)->orWhereNotNull('clave_programado')));

        if ($config->regla_importe_minimo !== null) {
            $query->where('total', '>=', $config->regla_importe_minimo);
        }

        $creados = 0;
        foreach ($query->with('cliente')->get() as $presupuesto) {
            if ($presupuesto->cliente?->no_enviar_seguimientos) {
                continue;
            }

            $dia = Carbon::parse(($presupuesto->fecha_emision ?? $presupuesto->created_at)->format('Y-m-d'), VentanaEnvio::ZONA)
                ->addDays($config->regla_dias);
            $cuando = VentanaEnvio::fechaDesdeDia($dia);
            if ($cuando->lessThan(now())) {
                $cuando = $this->ventana->proximaApertura(now());
            }

            $creados += $this->programador->programar(TipoSeguimiento::Presupuesto, OrigenSeguimiento::Regla, $cuando, [
                'cliente_id' => $presupuesto->cliente_id,
                'presupuesto_id' => $presupuesto->id,
            ]) ? 1 : 0;
        }

        return $creados;
    }
}
