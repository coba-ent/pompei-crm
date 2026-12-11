<?php

namespace App\Http\Controllers;

use App\Models\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Responsables de planificaciones (11/12/2026): se gestionan desde el select del modal de
 * Planificación (crear / renombrar / eliminar), igual que Transportista.
 */
class ResponsableController extends Controller
{
    public function opciones(): JsonResponse
    {
        return response()->json(['data' => Responsable::query()->orderBy('nombre')->get(['id', 'nombre'])]);
    }

    /** Si el nombre ya existe se reutiliza en vez de duplicarlo. */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate(['nombre' => 'required|string|max:150']);

        $responsable = Responsable::firstOrCreate(['nombre' => trim($datos['nombre'])]);

        return response()->json(['ok' => true, 'mensaje' => 'Responsable creado.', 'responsable' => $responsable], 201);
    }

    public function update(Request $request, Responsable $responsable): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150', Rule::unique('responsables', 'nombre')->ignore($responsable->id)],
        ]);

        $responsable->update(['nombre' => trim($datos['nombre'])]);

        return response()->json(['ok' => true, 'mensaje' => 'Responsable renombrado.', 'responsable' => $responsable]);
    }

    public function destroy(Responsable $responsable): JsonResponse
    {
        $cantidad = $responsable->planificaciones()->count();

        if ($cantidad > 0) {
            return response()->json([
                'ok' => false,
                'mensaje' => "No se puede eliminar: tiene {$cantidad} planificaciones asignadas.",
            ], 409);
        }

        $responsable->delete();

        return response()->json(['ok' => true, 'mensaje' => 'Responsable eliminado.']);
    }
}
