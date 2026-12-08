<?php

namespace App\Services\Seguimientos;

use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Models\Seguimientos\Seguimiento;
use App\Models\Seguimientos\SeguimientoConfiguracion;

/** Spec 118 (FR-015/FR-017/FR-040) — guarda la configuración y aplica los efectos de la regla. */
class ConfiguracionSeguimientos
{
    public function __construct(private readonly ProgramadorSeguimientos $programador) {}

    /** @param  array<string, mixed>  $datos  ya validados */
    public function guardar(array $datos, ?int $usuarioId): SeguimientoConfiguracion
    {
        $config = SeguimientoConfiguracion::actual();
        $estabaActiva = $config->regla_activa;
        $activa = (bool) ($datos['regla_activa'] ?? false);

        $config->fill($datos + ['actualizada_por_id' => $usuarioId]);
        if ($activa && ! $estabaActiva) {
            // Corte "sólo hacia adelante" (R7): se renueva cada vez que se activa.
            $config->regla_activada_en = now();
        }
        $config->save();

        if ($estabaActiva && ! $activa) {
            $this->programador->cancelarTodos(
                Seguimiento::query()->where('origen', OrigenSeguimiento::Regla->value),
                MotivoSeguimiento::ReglaDesactivada,
                $usuarioId,
            );
        }

        return $config;
    }
}
