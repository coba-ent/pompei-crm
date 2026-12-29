<?php

namespace App\Models\Integraciones;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Spec 134 — un mensaje dentro de un reclamo de Mercado Libre (data-model.md § `ml_reclamo_mensajes`). */
class MercadoLibreReclamoMensaje extends Model
{
    public const ROLES = [
        'complainant' => 'Comprador',
        'respondent' => 'Pompei',
        'mediator' => 'Mercado Libre',
    ];

    protected $table = 'ml_reclamo_mensajes';

    protected $fillable = [
        'ml_reclamo_id', 'hash', 'remitente_rol', 'destinatario_rol', 'texto', 'adjuntos', 'etapa', 'estado',
        'moderacion', 'enviado_en', 'leido_en', 'enviado_por_user_id', 'del_bot',
    ];

    protected $casts = [
        'adjuntos' => 'array',
        'enviado_en' => 'datetime',
        'leido_en' => 'datetime',
        'del_bot' => 'boolean',
    ];

    public function reclamo(): BelongsTo
    {
        return $this->belongsTo(MercadoLibreReclamo::class, 'ml_reclamo_id');
    }

    public function enviadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enviado_por_user_id');
    }
}
