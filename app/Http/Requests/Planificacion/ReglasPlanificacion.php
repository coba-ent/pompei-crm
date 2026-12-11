<?php

namespace App\Http\Requests\Planificacion;

use App\Models\Planificacion;
use App\Services\Planificaciones\CrearPlanificacion;
use App\Services\Planificaciones\DisponibilidadAgenda;
use Carbon\Carbon;
use Closure;

/**
 * Reglas de alta/edición de una Planificación (specs 107 y 120), parametrizadas por prefijo para
 * reusarlas tal cual dentro de otro request: `''` en `Store/UpdatePlanificacionRequest`,
 * `'planificacion.'` en el bloque opcional de `StoreVentaRequest` (US6). Una sola definición evita
 * que el alta desde la venta valide distinto que el alta normal.
 *
 * Coherencia tipo↔asignado (FR-008 de la 107): `instalacion` prohíbe transportista, `envio` prohíbe
 * técnico. El `prohibited_if` referencia el campo `tipo` CON el prefijo.
 *
 * Spec 120: `fecha`/`hora` son la fecha/hora DESDE. `todo_el_dia`:
 * - `1` ⇒ se descartan las horas (`exclude_if`);
 * - `0` ⇒ la hora desde es obligatoria (`required_if_declined`);
 * - ausente ⇒ hora opcional, como en la 107 (compatibilidad del contrato).
 * `trabajo_ids` se acepta siempre; con tipo envío se ignora y se limpia (research D4).
 */
class ReglasPlanificacion
{
    public const MAX_DIAS_RANGO = 31;

    /**
     * @return array<string, mixed>
     */
    public static function alta(string $prefijo = '', ?Planificacion $actual = null): array
    {
        $requerido = $prefijo === '' ? 'required' : 'required_with:'.rtrim($prefijo, '.');
        $todoElDia = $prefijo.'todo_el_dia';

        return [
            $prefijo.'tipo' => $requerido.'|in:instalacion,envio,otro',
            // Spec 123: bloqueo duro — horario de trabajo y bloqueos de agenda.
            $prefijo.'fecha' => [...explode('|', $requerido.'|date'), self::disponibilidad($prefijo, $actual, 'fecha')],
            $prefijo.'fecha_hasta' => [
                'nullable', 'date', 'after_or_equal:'.$prefijo.'fecha',
                function (string $atributo, mixed $valor, Closure $falla) use ($prefijo) {
                    $desde = request()->input($prefijo.'fecha');
                    if (! $valor || ! $desde) {
                        return;
                    }
                    try {
                        $dias = Carbon::parse($desde)->startOfDay()->diffInDays(Carbon::parse($valor)->startOfDay(), false);
                    } catch (\Throwable) {
                        return; // el formato lo informa la regla `date`
                    }
                    if ($dias > self::MAX_DIAS_RANGO) {
                        $falla('El rango no puede superar los '.self::MAX_DIAS_RANGO.' días.');
                    }
                },
            ],
            $todoElDia => 'nullable|boolean',
            $prefijo.'hora' => ['exclude_if:'.$todoElDia.',1,true', 'required_if_declined:'.$todoElDia, 'required_with:'.$prefijo.'hora_hasta', 'nullable', 'date_format:H:i', self::disponibilidad($prefijo, $actual, 'hora')],
            $prefijo.'hora_hasta' => 'exclude_if:'.$todoElDia.',1,true|nullable|date_format:H:i|after:'.$prefijo.'hora',
            $prefijo.'direccion' => 'nullable|string|max:255',
            $prefijo.'notas' => 'nullable|string',
            // 11/12/2026 (pedido de Pompei): un técnico no puede tener dos planificaciones que se
            // crucen (tienen uno solo, Mauricio).
            $prefijo.'tecnico_id' => ['nullable', 'exists:tecnicos,id', 'prohibited_if:'.$prefijo.'tipo,envio', self::sinCruceDeTecnico($prefijo, $actual)],
            $prefijo.'transportista_id' => 'nullable|exists:transportistas,id|prohibited_if:'.$prefijo.'tipo,instalacion',
            $prefijo.'transportista_nombre' => 'nullable|string|max:255',
            $prefijo.'responsable_id' => 'nullable|exists:responsables,id',
            $prefijo.'trabajo_ids' => 'nullable|array',
            $prefijo.'trabajo_ids.*' => 'integer|exists:trabajos,id',
        ];
    }

    /**
     * 11/12/2026 (pedido de Pompei: "no me frena cuando pongo dos planificaciones que se cruzan en
     * un día"): el mismo técnico no puede quedar en dos planificaciones superpuestas. Se cruzan si
     * comparten algún día y sus horarios se pisan; "Todo el día" ocupa el día entero y una hora sin
     * "hasta" ocupa ese minuto de inicio (igual que en DisponibilidadAgenda). Las canceladas no
     * cuentan. Al editar sin cambiar técnico, fechas ni horario no se vuelve a evaluar, para no
     * trabar cambios de notas en cruces que ya existían.
     */
    private static function sinCruceDeTecnico(string $prefijo, ?Planificacion $actual): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falla) use ($prefijo, $actual) {
            $r = request();
            $fecha = $r->input($prefijo.'fecha');
            if (! $valor || ! $fecha || strtotime((string) $fecha) === false || $r->input($prefijo.'tipo') === 'envio') {
                return;
            }
            $hora = $r->input($prefijo.'hora');
            $horaHasta = $r->input($prefijo.'hora_hasta');
            $formato = '/^([01]\d|2[0-3]):[0-5]\d$/';
            if (($hora && ! preg_match($formato, (string) $hora)) || ($horaHasta && ! preg_match($formato, (string) $horaHasta))) {
                return; // el formato lo informa date_format
            }
            $datos = CrearPlanificacion::normalizar([
                'fecha' => (string) $fecha,
                'fecha_hasta' => $r->input($prefijo.'fecha_hasta'),
                'todo_el_dia' => $r->input($prefijo.'todo_el_dia'),
                'hora' => $hora,
                'hora_hasta' => $horaHasta,
            ]);
            $desde = Carbon::parse($datos['fecha'])->toDateString();
            $hasta = Carbon::parse((string) $datos['fecha_hasta'])->toDateString();
            $hora = $datos['hora'] ? substr((string) $datos['hora'], 0, 5) : null;
            $horaHasta = $datos['hora_hasta'] ? substr((string) $datos['hora_hasta'], 0, 5) : null;

            if ($actual
                && (int) $actual->tecnico_id === (int) $valor
                && $actual->fecha?->toDateString() === $desde
                && $actual->fecha_hasta?->toDateString() === $hasta
                && ($actual->hora ? substr((string) $actual->hora, 0, 5) : null) === $hora
                && ($actual->hora_hasta ? substr((string) $actual->hora_hasta, 0, 5) : null) === $horaHasta) {
                return; // no se movió
            }

            $intervalo = self::intervaloDelDia($hora, $horaHasta);
            $cruce = Planificacion::query()->with('tecnico:id,nombre')
                ->where('tecnico_id', $valor)
                ->where('estado', '!=', 'cancelada')
                ->when($actual, fn ($q) => $q->whereKeyNot($actual->getKey()))
                ->queSolapa($desde, $hasta)
                ->orderBy('fecha')->orderBy('hora')->get()
                ->first(function (Planificacion $p) use ($intervalo) {
                    $otro = self::intervaloDelDia(
                        $p->hora ? substr((string) $p->hora, 0, 5) : null,
                        $p->hora_hasta ? substr((string) $p->hora_hasta, 0, 5) : null,
                    );

                    return $intervalo[0] < $otro[1] && $otro[0] < $intervalo[1];
                });

            if ($cruce) {
                $quien = $cruce->tecnico->nombre ?? 'El técnico';
                $cuando = $cruce->fecha->format('d/m/Y')
                    .($cruce->fecha_hasta && ! $cruce->fecha_hasta->isSameDay($cruce->fecha) ? ' al '.$cruce->fecha_hasta->format('d/m/Y') : '');
                $horario = \App\Http\Controllers\CalendarioController::textoHorario(
                    $cruce->hora ? substr((string) $cruce->hora, 0, 5) : null,
                    $cruce->hora_hasta ? substr((string) $cruce->hora_hasta, 0, 5) : null,
                );
                $falla($quien.' ya tiene otra planificación que se cruza: '.$cuando.', '.mb_strtolower($horario).' (#'.$cruce->id.').');
            }
        };
    }

    /** @return array{0: int, 1: int} minutos [desde, hasta) del día; sin hora = el día entero */
    private static function intervaloDelDia(?string $hora, ?string $horaHasta): array
    {
        if (! $hora) {
            return [0, 24 * 60];
        }
        [$h, $m] = array_map('intval', explode(':', $hora));
        $ini = $h * 60 + $m;
        if (! $horaHasta) {
            return [$ini, $ini + 1];
        }
        [$h2, $m2] = array_map('intval', explode(':', $horaHasta));

        return [$ini, $h2 * 60 + $m2];
    }

    /**
     * Spec 123: problemas de agenda del lugar pedido, informados en el campo que corresponde ("hora"
     * para fuera de horario; "fecha" para día no laborable o bloqueado). No se evalúa si la
     * planificación ya existe y no cambian sus fechas ni su horario (FR-013).
     */
    private static function disponibilidad(string $prefijo, ?Planificacion $actual, string $campo): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falla) use ($prefijo, $actual, $campo) {
            foreach (self::problemasAgenda($prefijo, $actual) as $p) {
                if ($p['campo'] === $campo) {
                    $falla($p['mensaje']);
                }
            }
        };
    }

    /** @return list<array{campo: string, mensaje: string}> */
    private static function problemasAgenda(string $prefijo, ?Planificacion $actual): array
    {
        $r = request();
        $fecha = $r->input($prefijo.'fecha');
        if (! $fecha || strtotime((string) $fecha) === false) {
            return [];
        }
        $hora = $r->input($prefijo.'hora');
        $horaHasta = $r->input($prefijo.'hora_hasta');
        $formato = '/^([01]\d|2[0-3]):[0-5]\d$/';
        if (($hora && ! preg_match($formato, (string) $hora)) || ($horaHasta && ! preg_match($formato, (string) $horaHasta))) {
            return []; // el formato lo informa date_format
        }

        $datos = CrearPlanificacion::normalizar([
            'fecha' => (string) $fecha,
            'fecha_hasta' => $r->input($prefijo.'fecha_hasta'),
            'todo_el_dia' => $r->input($prefijo.'todo_el_dia'),
            'hora' => $hora,
            'hora_hasta' => $horaHasta,
        ]);
        $fechaHasta = (string) $datos['fecha_hasta'];

        if ($actual
            && $actual->fecha?->toDateString() === Carbon::parse($datos['fecha'])->toDateString()
            && $actual->fecha_hasta?->toDateString() === Carbon::parse($fechaHasta)->toDateString()
            && ($actual->hora ? substr((string) $actual->hora, 0, 5) : null) === ($datos['hora'] ?: null)
            && ($actual->hora_hasta ? substr((string) $actual->hora_hasta, 0, 5) : null) === ($datos['hora_hasta'] ?: null)) {
            return []; // no se movió
        }

        // Memo por request: lo piden dos reglas (fecha y hora) con los mismos datos.
        $clave = 'agenda_problemas|'.implode('|', [$prefijo, $datos['fecha'], $fechaHasta, $datos['hora'], $datos['hora_hasta']]);
        if (! $r->attributes->has($clave)) {
            $r->attributes->set($clave, app(DisponibilidadAgenda::class)
                ->problemas((string) $datos['fecha'], $fechaHasta, $datos['hora'] ?: null, $datos['hora_hasta'] ?: null));
        }

        return $r->attributes->get($clave);
    }

    /**
     * Mensajes del contrato (contracts/planificaciones-api.md), en español y en el campo.
     *
     * @return array<string, string>
     */
    public static function mensajes(string $prefijo = ''): array
    {
        return [
            $prefijo.'fecha_hasta.after_or_equal' => 'La fecha hasta no puede ser anterior a la fecha desde.',
            $prefijo.'hora.required_if_declined' => 'Ingresá la hora desde o marcá Todo el día.',
            $prefijo.'hora.required_with' => 'Para cargar la hora hasta, ingresá la hora desde.',
            $prefijo.'hora.date_format' => 'La hora tiene que ser HH:MM, por ejemplo 09:30.',
            $prefijo.'hora_hasta.date_format' => 'La hora tiene que ser HH:MM, por ejemplo 17:00.',
            $prefijo.'hora_hasta.after' => 'La hora hasta tiene que ser posterior a la hora desde.',
        ];
    }
}
