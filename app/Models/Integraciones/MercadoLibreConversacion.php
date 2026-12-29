<?php

namespace App\Models\Integraciones;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Hilo de intercambio en Mercado Libre: Pregunta pre-venta o Mensajería post-venta con un comprador
 * (spec 032, data-model.md § `ml_conversaciones`), o Compra, donde el negocio es quien compró y del
 * otro lado hay un vendedor. En una compra, `comprador_ml_id`, `comprador_nickname` y el origen
 * `comprador` de los mensajes son los de ese vendedor: siempre la otra parte.
 */
class MercadoLibreConversacion extends Model
{
    /** Conversación de una compra que hizo la cuenta: se lee y se resuelve, pero se contesta en Mercado Libre. */
    public const COMPRA = 'compra';

    protected $table = 'ml_conversaciones';

    protected $fillable = [
        'tipo', 'comprador_ml_id', 'comprador_nickname', 'publicacion_id_ml',
        'ml_publicacion_producto_id', 'ml_orden_id', 'pack_id_ml', 'estado', 'ultimo_mensaje_en',
        'resuelta_en', 'resuelta_por', 'resuelta_mensaje_id', 'bloqueo_ml', 'bloqueo_ml_revisado_en', 'resuelta_por_bot',
    ];

    protected $casts = [
        'ultimo_mensaje_en' => 'datetime',
        'resuelta_en' => 'datetime',
        'bloqueo_ml_revisado_en' => 'datetime',
        'resuelta_por_bot' => 'boolean',
    ];

    public function esCompra(): bool
    {
        return $this->tipo === self::COMPRA;
    }

    public function publicacionProducto(): BelongsTo
    {
        return $this->belongsTo(MercadoLibrePublicacionProducto::class, 'ml_publicacion_producto_id');
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(MercadoLibreOrden::class, 'ml_orden_id');
    }

    /** Spec 134: el reclamo abierto de esta venta (el más reciente), si lo hay. */
    public function reclamoAbierto(): HasOne
    {
        return $this->hasOne(MercadoLibreReclamo::class, 'ml_conversacion_id')
            ->ofMany(['id' => 'max'], fn ($q) => $q->where('estado', MercadoLibreReclamo::ABIERTO));
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(MercadoLibreMensaje::class, 'ml_conversacion_id')->orderBy('enviado_en');
    }

    /** Quién la marcó como resuelta sin contestarla (spec 130). */
    public function resueltaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelta_por');
    }

    /** Decisiones del bot sobre esta conversación (spec 126). */
    public function sugerencias(): HasMany
    {
        return $this->hasMany(MercadoLibreSugerencia::class, 'ml_conversacion_id');
    }

    /** Pendientes del negocio nacidos de esta conversación (spec 126). */
    public function gestiones(): HasMany
    {
        return $this->hasMany(MercadoLibreGestion::class, 'ml_conversacion_id');
    }

    public function gestionesAbiertas(): HasMany
    {
        return $this->gestiones()->where('estado', MercadoLibreGestion::ABIERTA);
    }

    /**
     * Órdenes del CRM de esta conversación de post-venta (spec 124, R5): en un carrito el `pack_id`
     * del mensaje no coincide con ningún `ml_order_id`, por eso se busca también por `ml_pack_id`.
     *
     * @return Collection<int, MercadoLibreOrden>
     */
    public function ordenesDelPack(): Collection
    {
        if ($this->tipo !== 'post_venta' || ! $this->pack_id_ml) {
            return new Collection;
        }

        return MercadoLibreOrden::query()
            ->where(fn ($q) => $q->where('ml_order_id', $this->pack_id_ml)->orWhere('ml_pack_id', $this->pack_id_ml))
            ->orderBy('fecha_creada')
            ->get();
    }

    /**
     * Estado según quién habló último (spec 124, FR-004): Pendiente si fue el comprador, Respondida si
     * fue el negocio — sin importar si se contestó desde el CRM, la app de ML o el asistente automático.
     * Resuelta por una persona (spec 130) vale mientras no haya un mensaje posterior al que tenía a la vista.
     */
    public function recalcularEstado(): void
    {
        $ultimo = $this->ultimoMensaje();

        if ($ultimo) {
            $this->estado = match (true) {
                $ultimo->origen === 'negocio' => 'respondida',
                $ultimo->id === $this->resuelta_mensaje_id => 'resuelta',
                default => 'pendiente',
            };
            $this->ultimo_mensaje_en = $ultimo->enviado_en;
        }

        // Spec 136: la marca vale sólo mientras siga resuelta.
        if ($this->estado !== 'resuelta') {
            $this->resuelta_por_bot = false;
        }
    }

    public function ultimoMensaje(): ?MercadoLibreMensaje
    {
        return $this->mensajes()->reorder('enviado_en', 'desc')->orderByDesc('id')->first();
    }

    public function scopePendientes(Builder $query): Builder
    {
        return $query->where('estado', 'pendiente');
    }

    public function scopePorTipo(Builder $query, string $tipo): Builder
    {
        return $query->where('tipo', $tipo);
    }
}
