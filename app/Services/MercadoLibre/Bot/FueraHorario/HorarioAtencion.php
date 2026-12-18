<?php

namespace App\Services\MercadoLibre\Bot\FueraHorario;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Services\FeriadosNacionales;
use Carbon\CarbonInterface;

/**
 * Horario de atención de las preguntas de Mercado Libre (spec 131). Es aparte del horario de la
 * Agenda, que es el de los instaladores. Siempre en hora de Argentina; los feriados nacionales
 * (no los puentes) son fuera de horario.
 */
class HorarioAtencion
{
    private const DIAS = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábados', 7 => 'domingos'];

    /** @var array<int, list<array{0: string, 1: string}>>|null */
    private ?array $horario;

    /** @param  array<int, list<array{0: string, 1: string}>>|null  $horario  null = el de la configuración */
    public function __construct(private FeriadosNacionales $feriados, ?array $horario = null)
    {
        $this->horario = $horario;
    }

    /** Otro horario (para la vista previa de la pantalla, antes de guardar). */
    public function con(array $horario): self
    {
        return new self($this->feriados, $horario);
    }

    /** @return array<int, list<array{0: string, 1: string}>> */
    public function franjas(): array
    {
        return $this->horario ?? MercadoLibreBotConfiguracion::actual()->horarioAtencion();
    }

    public function fueraDeHorario(CarbonInterface $momento): bool
    {
        $local = $momento->copy()->setTimezone((string) config('app.display_timezone'));

        if ($this->feriados->esFeriado($local)) {
            return true;
        }

        $hora = $local->format('H:i');
        foreach ($this->franjas()[(int) $local->isoWeekday()] ?? [] as [$desde, $hasta]) {
            if ($hora >= $desde && $hora < $hasta) {
                return false;
            }
        }

        return true;
    }

    /** "lunes a viernes de 9 a 19 y sábados de 9 a 13". Agrupa los días seguidos con las mismas franjas. */
    public function enPalabras(): string
    {
        $grupos = [];
        foreach ($this->franjas() as $dia => $franjas) {
            if ($franjas === []) {
                continue;
            }
            $clave = json_encode($franjas);
            $ultimo = array_key_last($grupos);
            if ($ultimo !== null && $grupos[$ultimo]['clave'] === $clave && $grupos[$ultimo]['hasta'] === $dia - 1) {
                $grupos[$ultimo]['hasta'] = $dia;
            } else {
                $grupos[] = ['clave' => $clave, 'desde' => $dia, 'hasta' => $dia, 'franjas' => $franjas];
            }
        }

        $partes = array_map(function ($g) {
            $dias = match (true) {
                $g['desde'] === $g['hasta'] => self::DIAS[$g['desde']],
                $g['hasta'] === $g['desde'] + 1 => $this->singular($g['desde']).' y '.$this->singular($g['hasta']),
                default => $this->singular($g['desde']).' a '.$this->singular($g['hasta']),
            };
            $horas = implode(' y ', array_map(fn ($f) => 'de '.$this->hora($f[0]).' a '.$this->hora($f[1]), $g['franjas']));

            return "{$dias} {$horas}";
        }, $grupos);

        if (count($partes) <= 1) {
            return $partes[0] ?? 'sin horario de atención cargado';
        }

        return implode(', ', array_slice($partes, 0, -1)).' y '.end($partes);
    }

    private function singular(int $dia): string
    {
        return [6 => 'sábado', 7 => 'domingo'][$dia] ?? self::DIAS[$dia];
    }

    private function hora(string $hhmm): string
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $m === 0 ? (string) $h : sprintf('%d:%02d', $h, $m);
    }
}
