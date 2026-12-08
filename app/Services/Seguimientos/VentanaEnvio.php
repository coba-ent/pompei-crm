<?php

namespace App\Services\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Models\Seguimientos\Seguimiento;
use App\Models\Seguimientos\SeguimientoConfiguracion;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Spec 118 (research R6) — cuándo se puede enviar: ventana horaria y tope diario, siempre en hora de
 * Argentina aunque las fechas se guarden en UTC.
 */
class VentanaEnvio
{
    public const ZONA = 'America/Argentina/Buenos_Aires';

    /** Hora a la que sale lo que nace de una fecha (regla, recambio). */
    public const HORA_FECHA = '10:00';

    public function __construct(private ?SeguimientoConfiguracion $configuracion = null) {}

    /** Una consulta por instancia (la tabla de Seguimientos la pide por cada fila). */
    private function config(): SeguimientoConfiguracion
    {
        return $this->configuracion ??= SeguimientoConfiguracion::actual();
    }

    public function abierta(CarbonInterface $ahora): bool
    {
        $local = Carbon::instance($ahora)->setTimezone(self::ZONA);
        $dias = array_map('intval', $this->config()->ventana_dias ?? []);
        if (! in_array($local->dayOfWeekIso, $dias, true)) {
            return false;
        }

        $hora = $local->format('H:i:s');

        return $hora >= $this->desde() && $hora < $this->hasta();
    }

    /** Próximo momento (UTC) en que la ventana está abierta, a partir de `$desde` inclusive. */
    public function proximaApertura(CarbonInterface $desde): Carbon
    {
        if ($this->abierta($desde)) {
            return Carbon::instance($desde)->utc();
        }

        $dias = array_map('intval', $this->config()->ventana_dias ?? []);
        if ($dias === []) {
            return Carbon::instance($desde)->utc()->addYears(100);
        }

        $local = Carbon::instance($desde)->setTimezone(self::ZONA);
        for ($i = 0; $i <= 7; $i++) {
            $dia = $local->copy()->startOfDay()->addDays($i);
            $apertura = Carbon::parse($dia->format('Y-m-d').' '.$this->desde(), self::ZONA);
            if (in_array($dia->dayOfWeekIso, $dias, true) && $apertura->greaterThanOrEqualTo($local)) {
                return $apertura->utc();
            }
        }

        return Carbon::instance($desde)->utc();
    }

    /** 10:00 hora de Argentina del día dado, en UTC. */
    public static function fechaDesdeDia(CarbonInterface|string $dia): Carbon
    {
        $fecha = $dia instanceof CarbonInterface ? $dia->format('Y-m-d') : substr((string) $dia, 0, 10);

        return Carbon::parse($fecha.' '.self::HORA_FECHA, self::ZONA)->utc();
    }

    /** Envíos automáticos que todavía caben hoy (día de Argentina). */
    public function cupoRestanteHoy(CarbonInterface $ahora): int
    {
        $local = Carbon::instance($ahora)->setTimezone(self::ZONA);
        $inicio = $local->copy()->startOfDay()->utc();
        $fin = $local->copy()->endOfDay()->utc();

        $enviadosHoy = Seguimiento::query()
            ->whereIn('estado', [EstadoSeguimiento::Enviado->value, EstadoSeguimiento::Enviando->value, EstadoSeguimiento::Fallido->value])
            ->where('envio_automatico', true)
            ->whereBetween('reclamado_en', [$inicio, $fin])
            ->count();

        return max(0, $this->config()->tope_diario - $enviadosHoy);
    }

    private function desde(): string
    {
        return substr((string) $this->config()->ventana_desde, 0, 5).':00';
    }

    private function hasta(): string
    {
        return substr((string) $this->config()->ventana_hasta, 0, 5).':00';
    }
}
