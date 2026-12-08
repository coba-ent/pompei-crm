<?php

namespace App\Models\Seguimientos;

use App\Models\Producto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Spec 118 — producto marcado con recambio cada N meses (ej. cartucho del purificador). */
class ProductoRecambio extends Model
{
    protected $table = 'productos_recambio';

    protected $fillable = ['producto_id', 'intervalo_meses', 'nombre_mensaje', 'activo', 'desde', 'historicas_incluidas_en', 'creado_por_id'];

    protected $casts = [
        'intervalo_meses' => 'integer',
        'activo' => 'boolean',
        'desde' => 'datetime',
        'historicas_incluidas_en' => 'datetime',
    ];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    /** Nombre que va en el mensaje: el elegido o, si no, el del producto. */
    public function nombreParaMensaje(): string
    {
        return $this->nombre_mensaje ?: (string) $this->producto?->nombre;
    }

    public function integrantes(): HasMany
    {
        return $this->hasMany(RecambioCliente::class);
    }
}
