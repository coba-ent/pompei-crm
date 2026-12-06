<?php

namespace App\Http\Controllers;

use App\Models\Transportista;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Transportista (spec 064, alta al vuelo; editar/eliminar agregados en spec 108 para el select
 * gestionable del modal de Planificación — mismo patrón que Vendedor/Técnico, sin pantalla de
 * ABM propia todavía).
 */
class TransportistaController extends Controller
{
    /** Opciones para el buscador Select2 del formulario de remito (FR-021). */
    public function opciones(Request $request): JsonResponse
    {
        $busqueda = (string) $request->query('q', '');

        $transportistas = Transportista::query()
            ->when($busqueda !== '', fn ($q) => $q->where('nombre', 'like', '%'.$busqueda.'%'))
            ->orderBy('nombre')
            ->limit(50)
            ->get(['id', 'nombre']);

        return response()->json(['data' => $transportistas]);
    }

    /** Alta al vuelo: reutiliza el existente si el nombre ya está, en vez de duplicarlo (FR-023). */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate(['nombre' => 'required|string|max:255']);

        $transportista = Transportista::firstOrCreate(['nombre' => $datos['nombre']]);

        return response()->json([
            'ok' => true,
            'mensaje' => 'Transportista creado correctamente.',
            'transportista' => $transportista,
        ], 201);
    }

    public function update(Request $request, Transportista $transportista): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255', Rule::unique('transportistas', 'nombre')->ignore($transportista->id)],
        ]);

        $transportista->update(['nombre' => $datos['nombre']]);

        return response()->json(['ok' => true, 'mensaje' => 'Transportista renombrado.', 'transportista' => $transportista]);
    }

    public function destroy(Transportista $transportista): JsonResponse
    {
        $remitos = $transportista->remitos()->count();
        $planificaciones = $transportista->planificaciones()->count();

        if ($remitos > 0 || $planificaciones > 0) {
            return response()->json([
                'ok' => false,
                'mensaje' => 'No se puede eliminar: está en uso en remitos o planificaciones.',
            ], 409);
        }

        $transportista->delete();

        return response()->json(['ok' => true, 'mensaje' => 'Transportista eliminado.']);
    }
}
