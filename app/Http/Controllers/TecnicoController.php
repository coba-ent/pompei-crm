<?php

namespace App\Http\Controllers;

use App\Http\Requests\Tecnico\StoreTecnicoRequest;
use App\Http\Requests\Tecnico\UpdateTecnicoRequest;
use App\Models\Tecnico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

/** ABM de Técnicos (spec 107): a diferencia de Transportista, tiene pantalla propia. */
class TecnicoController extends Controller
{
    public function index()
    {
        return view('tecnicos.index', ['CurrentPage' => 'tecnicos']);
    }

    public function data(Request $request): JsonResponse
    {
        $query = Tecnico::query()->withCount('planificaciones');

        if ($request->filled('activo')) {
            $query->where('activo', (bool) $request->input('activo'));
        }

        return DataTables::eloquent($query)
            ->addColumn('acciones', fn (Tecnico $t) => view('tecnicos._row_actions', ['tecnico' => $t])->render())
            ->rawColumns(['acciones'])
            ->toJson();
    }

    public function opciones(): JsonResponse
    {
        return response()->json([
            'data' => Tecnico::query()->activos()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function store(StoreTecnicoRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $datos['activo'] = $datos['activo'] ?? true;

        $tecnico = Tecnico::create($datos);

        return response()->json([
            'ok' => true,
            'mensaje' => 'Técnico creado.',
            'tecnico' => $tecnico,
        ], 201);
    }

    public function update(UpdateTecnicoRequest $request, Tecnico $tecnico): JsonResponse
    {
        $datos = $request->validated();
        $datos['activo'] = $datos['activo'] ?? $tecnico->activo;

        $tecnico->update($datos);

        return response()->json([
            'ok' => true,
            'mensaje' => 'Técnico actualizado.',
            'tecnico' => $tecnico->fresh(),
        ]);
    }

    public function estado(Request $request, Tecnico $tecnico): JsonResponse
    {
        $datos = $request->validate(['activo' => 'required|boolean']);

        $tecnico->update(['activo' => $datos['activo']]);

        return response()->json([
            'ok' => true,
            'mensaje' => $datos['activo'] ? 'Técnico activado.' : 'Técnico desactivado.',
            'tecnico' => $tecnico->fresh(),
        ]);
    }

    public function destroy(Tecnico $tecnico): JsonResponse
    {
        $cantidad = $tecnico->planificaciones()->count();

        if ($cantidad > 0) {
            return response()->json([
                'ok' => false,
                'mensaje' => "No se puede eliminar: el técnico tiene {$cantidad} planificaciones asociadas. Podés marcarlo como inactivo.",
            ], 409);
        }

        $tecnico->delete();

        return response()->json(['ok' => true, 'mensaje' => 'Técnico eliminado.']);
    }
}
