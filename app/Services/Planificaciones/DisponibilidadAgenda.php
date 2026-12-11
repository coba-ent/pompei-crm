<?php

namespace App\Services\Planificaciones;

use App\Models\AgendaBloqueo;
use App\Models\AgendaFranja;
use App\Models\Planificacion;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Spec 123 — ¿se puede agendar acá? Regla única para el alta/edición de planificaciones (la llama
 * ReglasPlanificacion, así que vale para el modal, el arrastre del Calendario y Nueva Venta).
 *
 * En cada día del rango: el día tiene que tener horario de trabajo; el horario de la planificación
 * (primer y último día; los no laborables del medio se saltean) tiene que entrar ENTERO en una franja (sin hora hasta: la hora desde dentro de una franja); y no puede
 * superponerse con un bloqueo ("Todo el día" = toda la jornada de ese día). Si la semana entera no
 * tiene franjas, no se restringe por horario (FR-014), sí por bloqueos.
 */
class DisponibilidadAgenda
{
    private const MAX_PROBLEMAS = 3;

    /**
     * @return list<array{campo: string, mensaje: string}> vacío = disponible
     */
    public function problemas(string $fecha, ?string $fechaHasta, ?string $hora, ?string $horaHasta): array
    {
        $desde = Carbon::parse($fecha)->startOfDay();
        $hasta = $fechaHasta ? Carbon::parse($fechaHasta)->startOfDay() : $desde->copy();
        if ($hasta->lt($desde)) {
            return []; // el rango inválido lo informa otra regla
        }

        $horario = AgendaFranja::horarioPorDia();
        $hayHorario = collect($horario)->flatten(1)->isNotEmpty();
        $intervalo = $hora ? [$this->min($hora), $horaHasta ? $this->min($horaHasta) : $this->min($hora) + 1] : null;

        $bloqueos = AgendaBloqueo::query()
            ->queSolapa($desde->toDateString(), $hasta->toDateString())
            ->orderBy('fecha_desde')->get();

        $problemas = [];
        foreach (CarbonPeriod::create($desde, $hasta) as $dia) {
            $esExtremo = $dia->isSameDay($desde) || $dia->isSameDay($hasta);
            $problema = $this->problemaDelDia($dia, $horario[$dia->dayOfWeekIso], $hayHorario, $intervalo, $bloqueos, $esExtremo);
            if ($problema) {
                $problemas[] = $problema;
                if (count($problemas) >= self::MAX_PROBLEMAS) {
                    break;
                }
            }
        }

        return $problemas;
    }

    /**
     * Planificaciones pendientes que quedan dentro de un bloqueo (para avisar al crearlo, FR-009).
     *
     * @return Collection<int, Planificacion>
     */
    public function planificacionesAfectadas(string $desde, string $hasta, ?string $horaDesde, ?string $horaHasta): Collection
    {
        $candidatas = Planificacion::query()->with('ventas.cliente:id,nombre')
            ->where('estado', 'pendiente')->queSolapa($desde, $hasta)->orderBy('fecha')->get();

        if (! $horaDesde) {
            return $candidatas;
        }
        $bloqueo = [$this->min($horaDesde), $horaHasta ? $this->min($horaHasta) : $this->min($horaDesde) + 1];

        return $candidatas->filter(function (Planificacion $p) use ($bloqueo) {
            if (! $p->hora) {
                return true; // todo el día: ocupa toda la jornada
            }
            $h = $this->min(substr((string) $p->hora, 0, 5));
            $hh = $p->hora_hasta ? $this->min(substr((string) $p->hora_hasta, 0, 5)) : $h + 1;

            return $this->seSuperponen([$h, $hh], $bloqueo);
        })->values();
    }

    /**
     * Planificaciones pendientes desde hoy que quedan fuera del horario dado (aviso al guardarlo, FR-004).
     */
    public function pendientesFueraDeHorario(): int
    {
        return Planificacion::query()->where('estado', 'pendiente')->whereDate('fecha_hasta', '>=', now()->toDateString())->get()
            ->filter(fn (Planificacion $p) => collect($this->problemas(
                $p->fecha->toDateString(), $p->fecha_hasta?->toDateString(),
                $p->hora ? substr((string) $p->hora, 0, 5) : null,
                $p->hora_hasta ? substr((string) $p->hora_hasta, 0, 5) : null,
            ))->contains(fn ($x) => $x['campo'] === 'hora' || str_contains($x['mensaje'], 'no se trabaja')))
            ->count();
    }

    /**
     * @param  list<array{0: string, 1: string}>  $franjas
     * @param  array{0: int, 1: int}|null  $intervalo
     * @param  Collection<int, AgendaBloqueo>  $bloqueos
     * @return array{campo: string, mensaje: string}|null
     */
    private function problemaDelDia(Carbon $dia, array $franjas, bool $hayHorario, ?array $intervalo, Collection $bloqueos, bool $esExtremo = true): ?array
    {
        $nombreDia = AgendaFranja::DIAS[$dia->dayOfWeekIso];
        $fechaAr = $dia->format('d/m/Y');

        if ($hayHorario && ! $franjas) {
            // En un trabajo de varios días, un día no laborable del medio (ej. el domingo de una
            // instalación de viernes a lunes) simplemente no se trabaja: sólo el primer y el último
            // día tienen que ser laborables.
            if ($esExtremo) {
                return ['campo' => 'fecha', 'mensaje' => 'El '.$nombreDia.' '.$fechaAr.' no se trabaja.'];
            }

            return null;
        }

        $rangos = array_map(fn ($f) => [$this->min($f[0]), $this->min($f[1])], $franjas);

        if ($intervalo && $hayHorario) {
            $entra = collect($rangos)->contains(fn ($r) => $r[0] <= $intervalo[0] && $intervalo[1] <= $r[1]);
            if (! $entra) {
                $texto = collect($franjas)->map(fn ($f) => 'de '.$f[0].' a '.$f[1])->implode(' y ');

                return ['campo' => 'hora', 'mensaje' => ucfirst($nombreDia).' '.$fechaAr.': fuera del horario de trabajo ('.$texto.').'];
            }
        }

        // Lo que ocupa la planificación ese día: su horario, o toda la jornada si es "Todo el día"
        // (sin horario configurado, el día entero).
        $ocupa = $intervalo ? [$intervalo] : ($hayHorario ? $rangos : [[0, 24 * 60]]);

        foreach ($bloqueos as $b) {
            if ($dia->lt($b->fecha_desde->copy()->startOfDay()) || $dia->gt($b->fecha_hasta->copy()->startOfDay())) {
                continue;
            }
            if ($b->esTodoElDia()) {
                return ['campo' => 'fecha', 'mensaje' => 'El '.$fechaAr.' está bloqueado: '.$b->motivo.'.'];
            }
            $rb = [$this->min($b->horaDesde()), $this->min($b->horaHasta())];
            foreach ($ocupa as $r) {
                if ($this->seSuperponen($r, $rb)) {
                    return ['campo' => 'fecha', 'mensaje' => 'El '.$fechaAr.' está bloqueado de '.$b->horaDesde().' a '.$b->horaHasta().': '.$b->motivo.'.'];
                }
            }
        }

        return null;
    }

    /** @param array{0:int,1:int} $a @param array{0:int,1:int} $b */
    private function seSuperponen(array $a, array $b): bool
    {
        return $a[0] < $b[1] && $b[0] < $a[1];
    }

    private function min(?string $hhmm): int
    {
        if (! $hhmm) {
            return 0;
        }
        [$h, $m] = array_map('intval', explode(':', substr($hhmm, 0, 5)));

        return $h * 60 + $m;
    }
}
