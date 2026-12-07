<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FuncionAvanzada extends Model
{
    protected $table = 'funciones_avanzadas';

    protected $fillable = [
        'clave', 'nombre', 'descripcion', 'icono', 'orden', 'disponible',
        'activa', 'ruta_configuracion', 'actualizada_por', 'actualizada_en',
    ];

    protected $casts = [
        'disponible' => 'boolean',
        'activa' => 'boolean',
        'actualizada_en' => 'datetime',
    ];

    public function actualizadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actualizada_por');
    }

    public function scopeOrdenadas(Builder $query): Builder
    {
        return $query->orderBy('orden');
    }

    public static function activa(string $clave): bool
    {
        return (bool) static::where('clave', $clave)->value('activa');
    }

    /**
     * Igual que `activa()`, pero consulta una sola vez por request: lo usan vistas que se renderizan
     * por fila (menú de acciones de un listado), para no hacer una consulta por cada fila.
     */
    public static function activaEnRequest(string $clave): bool
    {
        $atributos = request()->attributes;
        $llave = 'funcion_avanzada_activa.'.$clave;

        if (! $atributos->has($llave)) {
            $atributos->set($llave, static::activa($clave));
        }

        return (bool) $atributos->get($llave);
    }
}
