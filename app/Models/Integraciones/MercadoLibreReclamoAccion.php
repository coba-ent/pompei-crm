<?php

namespace App\Models\Integraciones;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Spec 136 — acción de plata o de revisión sobre un reclamo, ejecutada por una persona desde el CRM (data-model.md
 * § `ml_reclamo_acciones`). Queda también si Mercado Libre la rechazó (`resultado = error`).
 */
class MercadoLibreReclamoAccion extends Model
{
    public const ETIQUETAS = [
        'aceptar_devolucion' => 'Aceptó la devolución',
        'reembolso_parcial' => 'Ofreció un reembolso parcial',
        'devolver_dinero' => 'Devolvió el dinero',
        'revision_ok' => 'Revisó la devolución: llegó bien',
        'revision_falla' => 'Revisó la devolución: llegó con un problema',
    ];

    protected $table = 'ml_reclamo_acciones';

    protected $fillable = ['ml_reclamo_id', 'accion', 'detalle', 'resultado', 'error', 'user_id'];

    protected $casts = ['detalle' => 'array'];

    public function reclamo(): BelongsTo
    {
        return $this->belongsTo(MercadoLibreReclamo::class, 'ml_reclamo_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
