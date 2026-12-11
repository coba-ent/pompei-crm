<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Responsable de una planificación (11/12/2026): lista propia de personas, no usuarios del sistema. */
class Responsable extends Model
{
    protected $table = 'responsables';

    protected $fillable = ['nombre'];

    public function planificaciones(): HasMany
    {
        return $this->hasMany(Planificacion::class);
    }
}
