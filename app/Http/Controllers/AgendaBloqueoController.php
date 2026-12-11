<?php

namespace App\Http\Controllers;

use App\Models\AgendaBloqueo;
use App\Models\Planificacion;
use App\Services\Planificaciones\DisponibilidadAgenda;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Bloqueos de agenda (spec 123): feriados, vísperas, días sin trabajo. Se ven en rojo en el Calendario
 * (eventos de fondo) y no dejan agendar encima (DisponibilidadAgenda). Las planificaciones que ya
 * estaban adentro no se tocan: se avisa cuáles son.
 */
class AgendaBloqueoController extends Controller
{
    private const FUENTE_FERIADOS = 'https://api.argentinadatos.com/v1/feriados/';

    public function eventos(Request $request): JsonResponse
    {
        $desde = substr((string) $request->input('start', now()->startOfMonth()->toDateString()), 0, 10);
        $hasta = substr((string) $request->input('end', now()->endOfMonth()->toDateString()), 0, 10);

        $bloqueos = AgendaBloqueo::query()->queSolapa($desde, $hasta, true)->orderBy('fecha_desde')->get();

        $eventos = [];
        foreach ($bloqueos as $b) {
            $base = [
                'id' => 'bloqueo-'.$b->id,
                'title' => $b->motivo,
                'display' => 'background',
                'color' => '#dc2626',
                'classNames' => ['evt-bloqueo'],
                'extendedProps' => [
                    'tipo' => 'bloqueo', 'bloqueo_id' => $b->id, 'motivo' => $b->motivo, 'origen' => $b->origen,
                    'hora_desde' => $b->horaDesde(), 'hora_hasta' => $b->horaHasta(),
                    'texto' => $b->textoFecha().' '.$b->textoHorario(),
                ],
            ];
            if ($b->esTodoElDia()) {
                $eventos[] = $base + ['start' => $b->fecha_desde->toDateString(), 'end' => $b->fecha_hasta->copy()->addDay()->toDateString(), 'allDay' => true];
            } else {
                // Un bloqueo de franja en varios días se dibuja una vez por día (FullCalendar no tiene
                // "franja diaria" en un solo evento).
                foreach (\Carbon\CarbonPeriod::create($b->fecha_desde, $b->fecha_hasta) as $dia) {
                    $d = $dia->toDateString();
                    $eventos[] = array_merge($base, ['id' => 'bloqueo-'.$b->id.'-'.$d, 'start' => $d.'T'.$b->horaDesde(), 'end' => $d.'T'.$b->horaHasta(), 'allDay' => false]);
                    // En la vista Mes FullCalendar no dibuja los eventos de fondo con hora: se suma una
                    // marca chica ("🔒 10:00–13:30 Víspera") que el CSS oculta en Semana/Día, donde ya se
                    // ve la franja roja. No se puede arrastrar.
                    $eventos[] = array_merge($base, [
                        'id' => 'bloqueo-marca-'.$b->id.'-'.$d, 'display' => 'block', 'editable' => false,
                        'title' => $b->horaDesde().'–'.$b->horaHasta().' '.$b->motivo,
                        'classNames' => ['evt-bloqueo-marca'], 'color' => '#fecaca', 'textColor' => '#991b1b',
                        'start' => $d, 'allDay' => true,
                    ]);
                }
            }
        }

        return response()->json($eventos);
    }

    public function show(AgendaBloqueo $bloqueo): JsonResponse
    {
        return response()->json($this->aArray($bloqueo));
    }

    public function store(Request $request, DisponibilidadAgenda $agenda): JsonResponse
    {
        $datos = $this->validar($request);
        $bloqueo = AgendaBloqueo::create($datos + ['origen' => 'manual', 'creado_por_id' => auth()->id()]);

        return response()->json([
            'ok' => true,
            'mensaje' => 'Bloqueo creado.',
            'bloqueo' => $this->aArray($bloqueo),
            'afectadas' => $this->afectadas($bloqueo, $agenda),
        ], 201);
    }

    public function update(Request $request, AgendaBloqueo $bloqueo, DisponibilidadAgenda $agenda): JsonResponse
    {
        $bloqueo->update($this->validar($request));

        return response()->json([
            'ok' => true,
            'mensaje' => 'Bloqueo actualizado.',
            'bloqueo' => $this->aArray($bloqueo->fresh()),
            'afectadas' => $this->afectadas($bloqueo->fresh(), $agenda),
        ]);
    }

    public function destroy(AgendaBloqueo $bloqueo): JsonResponse
    {
        $bloqueo->delete();

        return response()->json(['ok' => true, 'mensaje' => 'Bloqueo eliminado: el día vuelve a estar disponible.']);
    }

    /**
     * Feriados nacionales del año desde la API pública ArgentinaDatos (proxy: sin CORS, cacheado un
     * día, testeable con Http::fake). `ya_bloqueado` = ese día ya tiene un bloqueo de día entero.
     */
    public function feriados(Request $request): JsonResponse
    {
        $anio = (int) $request->validate(['anio' => 'required|integer|min:2020|max:2100'])['anio'];

        try {
            $lista = Cache::remember('feriados_ar_'.$anio, now()->addDay(), function () use ($anio) {
                $resp = Http::timeout(10)->connectTimeout(5)->acceptJson()->get(self::FUENTE_FERIADOS.$anio);
                if (! $resp->successful() || ! is_array($resp->json())) {
                    throw new \RuntimeException('respuesta inválida');
                }

                return collect($resp->json())
                    ->filter(fn ($f) => is_array($f) && ! empty($f['fecha']) && ! empty($f['nombre']))
                    ->map(fn ($f) => ['fecha' => substr((string) $f['fecha'], 0, 10), 'nombre' => (string) $f['nombre'], 'tipo' => (string) ($f['tipo'] ?? '')])
                    ->values()->all();
            });
        } catch (\Throwable $e) {
            Cache::forget('feriados_ar_'.$anio);

            return response()->json(['ok' => false, 'mensaje' => 'No se pudo obtener la lista de feriados. Probá más tarde o cargalos a mano con "Bloquear días".'], 502);
        }

        return response()->json(['feriados' => collect($lista)->map(fn ($f) => $f + [
            'ya_bloqueado' => $this->diaEnteroBloqueado($f['fecha']),
        ])->values()]);
    }

    public function cargarFeriados(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'feriados' => 'required|array|min:1',
            'feriados.*.fecha' => 'required|date',
            'feriados.*.nombre' => 'required|string|max:255',
        ], ['feriados.required' => 'Elegí al menos un feriado.']);

        $creados = 0;
        $salteados = 0;
        DB::transaction(function () use ($datos, &$creados, &$salteados) {
            foreach ($datos['feriados'] as $f) {
                $fecha = Carbon::parse($f['fecha'])->toDateString();
                if ($this->diaEnteroBloqueado($fecha)) {
                    $salteados++;

                    continue;
                }
                AgendaBloqueo::create([
                    'fecha_desde' => $fecha, 'fecha_hasta' => $fecha, 'motivo' => $f['nombre'],
                    'origen' => 'feriado_nacional', 'creado_por_id' => auth()->id(),
                ]);
                $creados++;
            }
        });

        return response()->json([
            'ok' => true,
            'mensaje' => $creados.' '.($creados === 1 ? 'feriado cargado' : 'feriados cargados').($salteados ? ' ('.$salteados.' ya estaban bloqueados)' : '').'.',
            'creados' => $creados,
            'salteados' => $salteados,
        ]);
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        $todoElDia = $request->boolean('todo_el_dia');
        $datos = $request->validate([
            'fecha_desde' => 'required|date',
            'fecha_hasta' => 'nullable|date|after_or_equal:fecha_desde',
            'todo_el_dia' => 'nullable|boolean',
            'hora_desde' => [$todoElDia ? 'nullable' : 'required', 'date_format:H:i'],
            'hora_hasta' => [$todoElDia ? 'nullable' : 'required', 'date_format:H:i'],
            'motivo' => 'required|string|max:255',
        ], [
            'fecha_hasta.after_or_equal' => 'La fecha hasta no puede ser anterior a la fecha desde.',
            'hora_desde.required' => 'Ingresá la hora desde o marcá Todo el día.',
            'hora_hasta.required' => 'Ingresá la hora hasta o marcá Todo el día.',
            'motivo.required' => 'Escribí el motivo (ej. Navidad).',
        ]);

        $desde = Carbon::parse($datos['fecha_desde']);
        $hasta = ! empty($datos['fecha_hasta']) ? Carbon::parse($datos['fecha_hasta']) : $desde->copy();
        if ($desde->diffInDays($hasta) > 366) {
            throw ValidationException::withMessages(['fecha_hasta' => 'El bloqueo no puede superar un año.']);
        }
        if (! $todoElDia && $datos['hora_hasta'] <= $datos['hora_desde']) {
            throw ValidationException::withMessages(['hora_hasta' => 'La hora hasta tiene que ser posterior a la hora desde.']);
        }

        return [
            'fecha_desde' => $desde->toDateString(),
            'fecha_hasta' => $hasta->toDateString(),
            'hora_desde' => $todoElDia ? null : $datos['hora_desde'],
            'hora_hasta' => $todoElDia ? null : $datos['hora_hasta'],
            'motivo' => trim($datos['motivo']),
        ];
    }

    private function diaEnteroBloqueado(string $fecha): bool
    {
        return AgendaBloqueo::query()->whereNull('hora_desde')
            ->whereDate('fecha_desde', '<=', $fecha)->whereDate('fecha_hasta', '>=', $fecha)->exists();
    }

    /** @return list<array<string, mixed>> */
    private function afectadas(AgendaBloqueo $b, DisponibilidadAgenda $agenda): array
    {
        return $agenda->planificacionesAfectadas($b->fecha_desde->toDateString(), $b->fecha_hasta->toDateString(), $b->horaDesde(), $b->horaHasta())
            ->map(fn (Planificacion $p) => [
                'id' => $p->id,
                'fecha_ar' => $p->textoFecha().' · '.$p->textoHorario(),
                'tipo_label' => ['instalacion' => 'Instalación', 'envio' => 'Envío', 'otro' => 'Otro'][$p->tipo] ?? $p->tipo,
                'cliente' => optional(optional($p->ventas->first())->cliente)->nombre,
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function aArray(AgendaBloqueo $b): array
    {
        return [
            'id' => $b->id,
            'fecha_desde' => $b->fecha_desde->toDateString(),
            'fecha_hasta' => $b->fecha_hasta->toDateString(),
            'todo_el_dia' => $b->esTodoElDia(),
            'hora_desde' => $b->horaDesde(),
            'hora_hasta' => $b->horaHasta(),
            'motivo' => $b->motivo,
            'origen' => $b->origen,
            'texto' => $b->textoFecha().' '.$b->textoHorario(),
        ];
    }
}
