<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Franja del horario de trabajo semanal (spec 123): un día de la semana (1 = lunes … 7 = domingo) puede
 * tener varias (ej. 08:00–12:00 y 14:00–18:00). Un día sin franjas no se trabaja.
 */
class AgendaFranja extends Model
{
    protected $table = 'agenda_franjas';

    protected $fillable = ['dia_semana', 'hora_desde', 'hora_hasta'];

    public const DIAS = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];

    /**
     * Horario de la semana: [1..7 => [['08:00', '13:30'], …]] ordenado por hora. Memo por request (lo
     * consulta la regla de disponibilidad en cada validación); en consola no se memoiza.
     *
     * @return array<int, list<array{0: string, 1: string}>>
     */
    public static function horarioPorDia(): array
    {
        $clave = 'agenda_horario_por_dia';
        $memo = ! (app()->runningInConsole() && ! app()->runningUnitTests());
        if ($memo && request()->attributes->has($clave)) {
            return request()->attributes->get($clave);
        }

        $horario = array_fill_keys(range(1, 7), []);
        foreach (static::query()->orderBy('dia_semana')->orderBy('hora_desde')->get() as $f) {
            $horario[(int) $f->dia_semana][] = [substr((string) $f->hora_desde, 0, 5), substr((string) $f->hora_hasta, 0, 5)];
        }

        if ($memo) {
            request()->attributes->set($clave, $horario);
        }

        return $horario;
    }

    public static function olvidarHorario(): void
    {
        request()->attributes->remove('agenda_horario_por_dia');
    }
}
