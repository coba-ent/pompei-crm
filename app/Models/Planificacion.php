<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Planificación (spec 107): evento de trabajo agendado (instalación/envío/otro) que puede agrupar
 * varias Ventas (un reparto) o ninguna (visita suelta). NO es documento fiscal ni contable: no
 * mueve stock, tesorería ni comprobantes fiscales (FR-011). Sin soft delete (research.md D3).
 */
class Planificacion extends Model
{
    protected $table = 'planificaciones';

    protected $fillable = [
        'tipo', 'fecha', 'hora', 'estado', 'direccion', 'notas',
        'tecnico_id', 'transportista_id', 'responsable_id', 'creado_por_id',
    ];

    protected $casts = [
        'fecha' => 'date',
    ];

    /**
     * Etiqueta del estado según el tipo (05/12/2026, pedido del usuario): "Realizada" se lee como
     * lo que realmente pasó — un envío queda "Enviado", una instalación "Instalado". El valor en
     * base sigue siendo `realizada` para los tres tipos (filtros y reglas no cambian).
     */
    public static function etiquetaEstado(string $tipo, string $estado): string
    {
        if ($estado === 'realizada') {
            return match ($tipo) {
                'envio' => 'Enviado',
                'instalacion' => 'Instalado',
                default => 'Realizada',
            };
        }

        return match ($estado) {
            'pendiente' => 'Pendiente',
            'cancelada' => 'Cancelada',
            default => $estado,
        };
    }

    public function tecnico(): BelongsTo
    {
        return $this->belongsTo(Tecnico::class);
    }

    public function transportista(): BelongsTo
    {
        return $this->belongsTo(Transportista::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }

    public function ventas(): BelongsToMany
    {
        return $this->belongsToMany(Venta::class, 'planificacion_venta')->withTimestamps();
    }
}
