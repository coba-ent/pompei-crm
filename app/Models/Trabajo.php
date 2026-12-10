<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Trabajo a realizar en una Planificación (spec 120): catálogo de nombres ("Colocación de
 * vanitory", "Cambio de filtro"…). Sin baja lógica: se elimina sólo si no está en uso (FK
 * restrict + 409 en TrabajoController); si no, se renombra.
 */
class Trabajo extends Model
{
    protected $table = 'trabajos';

    protected $fillable = ['nombre'];

    public function planificaciones(): BelongsToMany
    {
        return $this->belongsToMany(Planificacion::class, 'planificacion_trabajo')->withTimestamps();
    }
}
