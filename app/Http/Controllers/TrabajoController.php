<?php

namespace App\Http\Controllers;

use App\Models\Tecnico;
use App\Models\Trabajo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            ->with(['producto:id,nombre', 'tecnico:id,nombre'])
            ->when($busqueda !== '', fn ($q) => $q->where('nombre', 'like', '%'.$busqueda.'%'))
            ->withCount('planificaciones')
            ->orderBy('nombre')
            ->limit(200)
            ->get(['id', 'nombre', 'producto_id', 'tecnico_id']);

        return response()->json(['data' => $trabajos->map(fn (Trabajo $t) => $this->aArray($t) + [
            'en_uso' => $t->planificaciones_count,
        ])->values()]);
    }

    /**
     * Spec 122: trabajos vinculados a los productos de esas ventas (o a los productos pasados, para
     * Nueva Venta, donde la venta todavía no existe) y el técnico común. Lo usa el modal de
     * planificación para tildarlos solos al dar de alta.
     */
    public function sugeridos(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'venta_ids' => 'nullable|array',
            'venta_ids.*' => 'integer',
            'producto_ids' => 'nullable|array',
            'producto_ids.*' => 'integer',
        ]);

        $productoIds = $datos['producto_ids'] ?? [];
        if (! empty($datos['venta_ids'])) {
            $productoIds = array_merge($productoIds, DB::table('venta_items')
                ->whereIn('venta_id', $datos['venta_ids'])->whereNotNull('producto_id')
                ->pluck('producto_id')->all());
        }

        $sugeridos = Trabajo::sugeridos($productoIds);

        return response()->json([
            'trabajos' => $sugeridos['trabajos']->map(fn (Trabajo $t) => ['id' => $t->id, 'nombre' => $t->nombre])->values(),
            'tecnico' => $sugeridos['tecnico'] ? ['id' => $sugeridos['tecnico']->id, 'nombre' => $sugeridos['tecnico']->nombre] : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function aArray(Trabajo $t): array
    {
        return [
            'id' => $t->id,
            'nombre' => $t->nombre,
            'producto' => $t->producto ? ['id' => $t->producto->id, 'nombre' => $t->producto->nombre] : null,
            'tecnico' => $t->tecnico ? ['id' => $t->tecnico->id, 'nombre' => $t->tecnico->nombre] : null,
        ];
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

    /**
     * Renombrar (spec 120) y/o vincular producto y técnico (spec 122). Cada campo es opcional: el
     * "Editar lista" guarda el producto o el técnico al instante, sin mandar el nombre.
     */
    public function update(Request $request, Trabajo $trabajo): JsonResponse
    {
        $cambios = [];

        if ($request->has('nombre')) {
            $nombre = $this->nombreValidado($request);
            if ($this->buscarPorNombre($nombre, $trabajo->id)) {
                throw ValidationException::withMessages(['nombre' => 'Ya existe otro trabajo con ese nombre.']);
            }
            $cambios['nombre'] = $nombre;
        }

        $datos = $request->validate([
            'producto_id' => 'sometimes|nullable|integer|exists:productos,id',
            'tecnico_id' => 'sometimes|nullable|integer|exists:tecnicos,id',
        ], [
            'producto_id.exists' => 'El producto elegido no existe.',
            'tecnico_id.exists' => 'El técnico elegido no existe.',
        ]);

        if (array_key_exists('producto_id', $datos)) {
            $productoId = $datos['producto_id'] ?: null;
            if ($productoId) {
                $otro = Trabajo::where('producto_id', $productoId)->where('id', '!=', $trabajo->id)->first();
                if ($otro) {
                    throw ValidationException::withMessages(['producto_id' => 'Ese producto ya está vinculado a «'.$otro->nombre.'».']);
                }
            }
            $cambios['producto_id'] = $productoId;
        }

        if (array_key_exists('tecnico_id', $datos)) {
            $tecnicoId = $datos['tecnico_id'] ?: null;
            if ($tecnicoId && ! Tecnico::where('id', $tecnicoId)->where('activo', true)->exists()) {
                throw ValidationException::withMessages(['tecnico_id' => 'Ese técnico está inactivo.']);
            }
            $cambios['tecnico_id'] = $tecnicoId;
        }

        $trabajo->update($cambios);
        $trabajo->load(['producto:id,nombre', 'tecnico:id,nombre']);

        return response()->json([
            'ok' => true,
            'mensaje' => isset($cambios['nombre']) ? 'Trabajo renombrado.' : 'Trabajo actualizado.',
            'trabajo' => $this->aArray($trabajo),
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
