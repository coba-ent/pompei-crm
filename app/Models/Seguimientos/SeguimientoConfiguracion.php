<?php

namespace App\Models\Seguimientos;

use Illuminate\Database\Eloquent\Model;

/** Spec 118 — configuración del módulo Seguimientos (fila única). */
class SeguimientoConfiguracion extends Model
{
    protected $table = 'seguimientos_configuracion';

    protected $fillable = [
        'regla_activa', 'regla_dias', 'regla_importe_minimo', 'regla_activada_en', 'ventana_desde',
        'ventana_hasta', 'ventana_dias', 'tope_diario', 'actualizada_por_id',
    ];

    protected $casts = [
        'regla_activa' => 'boolean',
        'regla_dias' => 'integer',
        'regla_importe_minimo' => 'decimal:2',
        'regla_activada_en' => 'datetime',
        'ventana_dias' => 'array',
        'tope_diario' => 'integer',
    ];

    public static function actual(): self
    {
        return static::query()->first() ?? static::create([
            'regla_activa' => false,
            'regla_dias' => 7,
            'ventana_desde' => '09:00:00',
            'ventana_hasta' => '20:00:00',
            'ventana_dias' => [1, 2, 3, 4, 5, 6],
            'tope_diario' => 100,
        ]);
    }
}
