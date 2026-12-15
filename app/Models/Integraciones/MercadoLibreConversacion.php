<?php

namespace App\Models\Integraciones;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Hilo de intercambio con un comprador de Mercado Libre — Pregunta pre-venta
 * o Mensajería post-venta (spec 032, data-model.md § `ml_conversaciones`).
 */
class MercadoLibreConversacion extends Model
{
    protected $table = 'ml_conversaciones';

    protected $fillable = [
        'tipo', 'comprador_ml_id', 'comprador_nickname', 'publicacion_id_ml',
        'ml_publicacion_producto_id', 'ml_orden_id', 'pack_id_ml', 'estado', 'ultimo_mensaje_en',
    ];

    protected $casts = [
        'ultimo_mensaje_en' => 'datetime',
    ];

    public function publicacionProducto(): BelongsTo
    {
        return $this->belongsTo(MercadoLibrePublicacionProducto::class, 'ml_publicacion_producto_id');
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(MercadoLibreOrden::class, 'ml_orden_id');
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(MercadoLibreMensaje::class, 'ml_conversacion_id')->orderBy('enviado_en');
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
     */
    public function recalcularEstado(): void
    {
        $ultimo = $this->mensajes()->reorder('enviado_en', 'desc')->orderByDesc('id')->first();

        if ($ultimo) {
            $this->estado = $ultimo->origen === 'negocio' ? 'respondida' : 'pendiente';
            $this->ultimo_mensaje_en = $ultimo->enviado_en;
        }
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
