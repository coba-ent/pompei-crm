<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * Trabajo a realizar en una Planificación (spec 120): catálogo de nombres ("Colocación vanitory
 * simple", "Visita para presupuesto"…). Sin baja lógica: se elimina sólo si no está en uso (FK
 * restrict + 409 en TrabajoController); si no, se renombra.
 *
 * Spec 122: cada trabajo puede vincularse a UN producto (el producto de servicio con que se cobra en
 * la venta) y a un técnico. Con eso, al agendar desde una venta se tildan los trabajos de sus
 * productos y se precarga el técnico común.
 */
class Trabajo extends Model
{
    protected $table = 'trabajos';

    protected $fillable = ['nombre', 'producto_id', 'tecnico_id'];

    public function planificaciones(): BelongsToMany
    {
        return $this->belongsToMany(Planificacion::class, 'planificacion_trabajo')->withTimestamps();
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function tecnico(): BelongsTo
    {
        return $this->belongsTo(Tecnico::class);
    }

    /**
     * Nombre de trabajo a partir del nombre del producto de servicio. Es la MISMA regla con que se
     * cargaron los 44 trabajos de Mauricio en producción el 10/12/2026 (la migración de la spec 122
     * la usa para vincularlos): "Colocacion vanitory simple Mauricio 30517 30517" →
     * "Colocación vanitory simple".
     */
    public static function nombreDesdeProducto(string $nombreProducto): string
    {
        $s = preg_replace('/(\s+\d{4,6})+\s*$/u', '', $nombreProducto);
        $s = preg_replace('/\bMauricio\b/u', '', $s);
        $s = preg_replace('/\s+p\/presupuesto/u', ' para presupuesto', $s);
        $s = preg_replace('/\b([Cc])olocacion\b/u', '$1olocación', $s);
        $s = trim(preg_replace('/\s{2,}/u', ' ', $s));

        return mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }

    /**
     * Trabajos vinculados a esos productos (sin repetir, orden alfabético) y el técnico común: sólo
     * si todos los sugeridos que tienen técnico coinciden en uno ACTIVO (spec 122, FR-006).
     *
     * @param  array<int, int|string>  $productoIds
     * @return array{trabajos: Collection<int, Trabajo>, tecnico: ?Tecnico}
     */
    public static function sugeridos(array $productoIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productoIds))));
        if (! $ids) {
            return ['trabajos' => collect(), 'tecnico' => null];
        }

        $trabajos = static::query()->with('tecnico:id,nombre,activo')
            ->whereIn('producto_id', $ids)->orderBy('nombre')->get();

        $tecnicoIds = $trabajos->pluck('tecnico_id')->filter()->unique();
        $tecnico = null;
        if ($tecnicoIds->count() === 1) {
            $candidato = $trabajos->firstWhere('tecnico_id', $tecnicoIds->first())->tecnico;
            $tecnico = $candidato && $candidato->activo ? $candidato : null;
        }

        return ['trabajos' => $trabajos, 'tecnico' => $tecnico];
    }
}
