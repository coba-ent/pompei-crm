<?php

namespace App\Models\Integraciones;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pendiente del negocio nacido de un mensaje del comprador (spec 126, data-model
 * § `ml_gestiones`): factura pedida, cambio, indicación de entrega, embalaje. Es un
 * aviso: nunca modifica la venta.
 */
class MercadoLibreGestion extends Model
{
    public const ABIERTA = 'abierta';

    public const RESUELTA = 'resuelta';

    public const DESCARTADA = 'descartada';

    protected $table = 'ml_gestiones';

    protected $fillable = [
        'ml_conversacion_id', 'ml_sugerencia_id', 'tipo', 'detalle', 'estado', 'cerrada_por', 'cerrada_en',
    ];

    protected $casts = ['cerrada_en' => 'datetime'];

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(MercadoLibreConversacion::class, 'ml_conversacion_id');
    }

    public function cerradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrada_por');
    }

    public function scopeAbiertas(Builder $query): Builder
    {
        return $query->where('estado', self::ABIERTA);
    }

    public function etiqueta(): string
    {
        return config("bot_mensajeria.gestiones.{$this->tipo}.etiqueta", $this->tipo);
    }

    public function icono(): string
    {
        return config("bot_mensajeria.gestiones.{$this->tipo}.icono", 'fa-flag');
    }

    /** Forma que espera la bandeja (contracts/bandeja-bot.md). @return array<string, mixed> */
    public function paraPantalla(): array
    {
        return [
            'id' => $this->id,
            'tipo' => $this->tipo,
            'etiqueta' => $this->estado === self::RESUELTA
                ? config("bot_mensajeria.gestiones.{$this->tipo}.resuelta", $this->etiqueta()) : $this->etiqueta(),
            'reabrir' => config("bot_mensajeria.gestiones.{$this->tipo}.reabrir", 'Reabrir'),
            'icono' => $this->icono(),
            'detalle' => $this->detalle,
            'estado' => $this->estado,
            'creada_en' => $this->created_at?->toJSON(),
            'cerrada_por' => $this->cerradaPor?->name,
            'cerrada_en' => $this->cerrada_en?->toJSON(),
        ];
    }
}
