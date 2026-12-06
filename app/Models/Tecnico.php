<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Técnico (spec 107): persona que ejecuta instalaciones. ABM propio, a diferencia de
 * Transportista (sólo alta al vuelo). Baja lógica vía `activo` (calco de Vendedor/Deposito).
 */
class Tecnico extends Model
{
    protected $table = 'tecnicos';

    protected $fillable = ['nombre', 'telefono', 'especialidad', 'activo'];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    public function planificaciones(): HasMany
    {
        return $this->hasMany(Planificacion::class);
    }
}
