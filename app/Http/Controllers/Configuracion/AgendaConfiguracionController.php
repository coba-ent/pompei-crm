<?php

namespace App\Http\Controllers\Configuracion;

use App\Http\Controllers\Controller;
use App\Models\AgendaFranja;
use App\Services\Planificaciones\DisponibilidadAgenda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Configuración → Agenda (spec 123): horario de trabajo semanal en franjas. Se guarda la semana
 * entera (reemplaza todas las franjas). Un día sin franjas no se trabaja.
 */
class AgendaConfiguracionController extends Controller
{
    public function mostrar(): JsonResponse
    {
        return response()->json(['franjas' => $this->franjasParaRespuesta()]);
    }

    public function guardar(Request $request, DisponibilidadAgenda $agenda): JsonResponse
    {
        $request->validate([
            'franjas' => 'nullable|array',
            'franjas.*' => 'nullable|array',
            'franjas.*.*.desde' => ['required', 'date_format:H:i'],
            'franjas.*.*.hasta' => ['required', 'date_format:H:i'],
        ], [
            'franjas.*.*.desde.required' => 'Completá la hora desde.',
            'franjas.*.*.hasta.required' => 'Completá la hora hasta.',
            'franjas.*.*.desde.date_format' => 'La hora tiene que ser HH:MM, por ejemplo 08:00.',
            'franjas.*.*.hasta.date_format' => 'La hora tiene que ser HH:MM, por ejemplo 13:30.',
        ]);

        $filas = [];
        $errores = [];
        foreach ((array) $request->input('franjas', []) as $dia => $franjas) {
            $dia = (int) $dia;
            if ($dia < 1 || $dia > 7) {
                continue;
            }
            $lista = collect((array) $franjas)->values()->map(fn ($f, $i) => ['i' => $i, 'desde' => $f['desde'], 'hasta' => $f['hasta']])
                ->sortBy('desde')->values();
            foreach ($lista as $k => $f) {
                if ($f['hasta'] <= $f['desde']) {
                    $errores['franjas.'.$dia.'.'.$f['i'].'.hasta'] = 'La hora hasta tiene que ser posterior a la hora desde.';
                } elseif ($k > 0 && $f['desde'] < $lista[$k - 1]['hasta']) {
                    $errores['franjas.'.$dia.'.'.$f['i'].'.desde'] = 'Esta franja se pisa con la anterior ('.$lista[$k - 1]['desde'].' a '.$lista[$k - 1]['hasta'].').';
                }
                $filas[] = ['dia_semana' => $dia, 'hora_desde' => $f['desde'], 'hora_hasta' => $f['hasta']];
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        DB::transaction(function () use ($filas) {
            AgendaFranja::query()->delete();
            $ahora = now();
            foreach ($filas as $f) {
                AgendaFranja::create($f + ['created_at' => $ahora, 'updated_at' => $ahora]);
            }
        });
        AgendaFranja::olvidarHorario();

        $fuera = $agenda->pendientesFueraDeHorario();

        return response()->json([
            'ok' => true,
            'mensaje' => 'Horario de trabajo guardado.',
            'franjas' => $this->franjasParaRespuesta(),
            'fuera_de_horario' => $fuera,
        ]);
    }

    /** @return array<int, list<array{desde: string, hasta: string}>> */
    private function franjasParaRespuesta(): array
    {
        AgendaFranja::olvidarHorario();

        return collect(AgendaFranja::horarioPorDia())
            ->map(fn ($franjas) => array_map(fn ($f) => ['desde' => $f[0], 'hasta' => $f[1]], $franjas))
            ->all();
    }
}
