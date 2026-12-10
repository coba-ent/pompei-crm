<?php

namespace App\Http\Controllers;

use App\Models\Trabajo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Catálogo de Trabajos a realizar (spec 120), administrado desde el modal de Planificación
 * ("＋ Crear…" y "Editar lista"), sin pantalla propia. Calco de TransportistaController.
 *
 * Unicidad sin distinguir mayúsculas ni espacios de los extremos (FR-006), comparando con
 * LOWER(nombre): MySQL ya es case-insensitive por collation, pero SQLite de los tests no.
 * Ninguna operación toca stock, tesorería ni comprobantes (FR-022).
 */
class TrabajoController extends Controller
{
    public function opciones(Request $request): JsonResponse
    {
        $busqueda = trim((string) $request->query('q', ''));

        $trabajos = Trabajo::query()
            ->when($busqueda !== '', fn ($q) => $q->where('nombre', 'like', '%'.$busqueda.'%'))
            ->withCount('planificaciones')
            ->orderBy('nombre')
            ->limit(200)
            ->get(['id', 'nombre']);

        return response()->json(['data' => $trabajos->map(fn (Trabajo $t) => [
            'id' => $t->id,
            'nombre' => $t->nombre,
            'en_uso' => $t->planificaciones_count,
        ])->values()]);
    }

    /** Alta al vuelo: si ya existe uno con el mismo nombre, devuelve ése (FR-006). */
    public function store(Request $request): JsonResponse
    {
        $nombre = $this->nombreValidado($request);

        $existente = $this->buscarPorNombre($nombre);
        if ($existente) {
            return response()->json([
                'ok' => true,
                'mensaje' => 'Ese trabajo ya estaba en la lista.',
                'trabajo' => ['id' => $existente->id, 'nombre' => $existente->nombre],
            ]);
        }

        $trabajo = Trabajo::create(['nombre' => $nombre]);

        return response()->json([
            'ok' => true,
            'mensaje' => 'Trabajo creado.',
            'trabajo' => ['id' => $trabajo->id, 'nombre' => $trabajo->nombre],
        ], 201);
    }

    public function update(Request $request, Trabajo $trabajo): JsonResponse
    {
        $nombre = $this->nombreValidado($request);

        $otro = $this->buscarPorNombre($nombre, $trabajo->id);
        if ($otro) {
            throw ValidationException::withMessages(['nombre' => 'Ya existe otro trabajo con ese nombre.']);
        }

        $trabajo->update(['nombre' => $nombre]);

        return response()->json([
            'ok' => true,
            'mensaje' => 'Trabajo renombrado.',
            'trabajo' => ['id' => $trabajo->id, 'nombre' => $trabajo->nombre],
        ]);
    }

    public function destroy(Trabajo $trabajo): JsonResponse
    {
        $enUso = $trabajo->planificaciones()->count();

        if ($enUso > 0) {
            return response()->json([
                'ok' => false,
                'mensaje' => 'No se puede eliminar: está usado en '.$enUso.' '
                    .($enUso === 1 ? 'planificación' : 'planificaciones').'. Podés renombrarlo.',
            ], 409);
        }

        $trabajo->delete();

        return response()->json(['ok' => true, 'mensaje' => 'Trabajo eliminado.']);
    }

    private function nombreValidado(Request $request): string
    {
        $request->merge(['nombre' => trim((string) $request->input('nombre', ''))]);
        $datos = $request->validate(
            ['nombre' => 'required|string|max:255'],
            ['nombre.required' => 'Ingresá el nombre del trabajo.'],
        );

        return $datos['nombre'];
    }

    private function buscarPorNombre(string $nombre, ?int $excepto = null): ?Trabajo
    {
        return Trabajo::query()
            ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])
            ->when($excepto, fn ($q) => $q->where('id', '!=', $excepto))
            ->first();
    }
}
