<?php

namespace App\Models\Integraciones;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Spec 134 — un reclamo de Mercado Libre en que Pompei es la parte reclamada (data-model.md § `ml_reclamos`).
 * Se sincroniza cada 10 minutos (`SincronizadorReclamos`); `espera_a_pompei` alimenta la barra y el filtro "Me toca".
 */
class MercadoLibreReclamo extends Model
{
    public const ABIERTO = 'opened';

    public const CERRADO = 'closed';

    /** No piden nada a Pompei: se guardan, nunca alertan (research R4). */
    public const TIPOS_INFORMATIVOS = ['cancel_purchase', 'cancel_sale', 'ml_case', 'service'];

    /** Lo que la pantalla oculta por defecto (decisión del usuario, 28/12/2026). */
    public const OCULTO_POR_DEFECTO = 'cancel_purchase';

    public const TIPOS = [
        'mediations' => 'Reclamo',
        'returns' => 'Devolución',
        'fulfillment' => 'Reclamo Full',
        'ml_case' => 'Caso de Mercado Libre',
        'cancel_purchase' => 'Cancelación del comprador',
        'cancel_sale' => 'Cancelación del vendedor',
        'change' => 'Cambio de producto',
        'service' => 'Servicio',
    ];

    public const ETAPAS = [
        'claim' => 'Entre las partes',
        'dispute' => 'Mediación',
        'recontact' => 'Recontacto',
        'stale' => 'Con Mercado Libre',
        'none' => '—',
    ];

    public const REPUTACION = [
        'affected' => 'Afecta la reputación',
        'not_affected' => 'No afecta la reputación',
        'not_applies' => 'No aplica',
    ];

    protected $table = 'ml_reclamos';

    protected $fillable = [
        'ml_claim_id', 'tipo', 'etapa', 'estado', 'motivo_id', 'motivo_texto', 'recurso', 'recurso_id_ml',
        'ml_orden_id', 'ml_conversacion_id', 'comprador_ml_id', 'responsable_accion', 'vence_en', 'titulo',
        'descripcion', 'problema', 'acciones', 'accion_obligatoria', 'accion_obligatoria_vence_en',
        'afecta_reputacion', 'con_incentivo', 'devolucion_estado', 'resolucion', 'espera_a_pompei', 'novedad_en',
        'abierto_en', 'actualizado_ml_en', 'cerrado_en', 'sincronizado_en',
        // Spec 136
        'grupo', 'primer_contacto_estado', 'primer_contacto_en', 'primer_contacto_motivo',
    ];

    protected $casts = [
        'acciones' => 'array',
        'resolucion' => 'array',
        'con_incentivo' => 'boolean',
        'espera_a_pompei' => 'boolean',
        'vence_en' => 'datetime',
        'accion_obligatoria_vence_en' => 'datetime',
        'novedad_en' => 'datetime',
        'abierto_en' => 'datetime',
        'actualizado_ml_en' => 'datetime',
        'cerrado_en' => 'datetime',
        'sincronizado_en' => 'datetime',
        'primer_contacto_en' => 'datetime',
    ];

    public function orden(): BelongsTo
    {
        return $this->belongsTo(MercadoLibreOrden::class, 'ml_orden_id');
    }

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(MercadoLibreConversacion::class, 'ml_conversacion_id');
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(MercadoLibreReclamoMensaje::class, 'ml_reclamo_id')->orderBy('enviado_en')->orderBy('id');
    }

    /** Spec 136: acciones de plata o de revisión que una persona ejecutó desde el CRM. */
    public function accionesHechas(): HasMany
    {
        return $this->hasMany(MercadoLibreReclamoAccion::class, 'ml_reclamo_id')->orderByDesc('id');
    }

    /** ¿Mercado Libre le ofrece a Pompei alguna de estas acciones ahora? */
    public function tieneAccion(string ...$acciones): bool
    {
        return $this->abierto() && array_intersect($acciones, collect($this->acciones ?? [])->pluck('action')->all()) !== [];
    }

    /** Zona de envío de la venta del reclamo (spec 136). */
    public function zona(): string
    {
        return $this->orden?->zona() ?? 'desconocida';
    }

    public function scopeAbiertos(Builder $q): Builder
    {
        return $q->where('estado', self::ABIERTO);
    }

    public function scopeEsperanAPompei(Builder $q): Builder
    {
        return $q->where('estado', self::ABIERTO)->where('espera_a_pompei', true);
    }

    public function scopeVisiblesPorDefecto(Builder $q): Builder
    {
        return $q->where('tipo', '!=', self::OCULTO_POR_DEFECTO);
    }

    /** Orden del panel (FR-011): obligatoria con vencimiento → reputación → el resto. */
    public function scopeUrgencia(Builder $q): Builder
    {
        return $q->orderByRaw("CASE WHEN accion_obligatoria_vence_en IS NOT NULL THEN 0 WHEN afecta_reputacion = 'affected' OR con_incentivo = 1 THEN 1 ELSE 2 END")
            ->orderBy('accion_obligatoria_vence_en')
            ->orderBy('abierto_en')
            ->orderBy('id');
    }

    public function abierto(): bool
    {
        return $this->estado === self::ABIERTO;
    }

    /** A quién se le puede escribir ahora (`complainant` / `mediator`), o null. Lo habilita Mercado Libre. */
    public function puedeResponder(): ?string
    {
        if (! $this->abierto()) {
            return null;
        }

        $acciones = collect($this->acciones ?? [])->pluck('action')->all();
        $alComprador = in_array('send_message_to_complainant', $acciones, true);
        $alMediador = in_array('send_message_to_mediator', $acciones, true);

        if ($alMediador && ($this->etapa === 'dispute' || ! $alComprador)) {
            return 'mediator';
        }

        return $alComprador ? 'complainant' : null;
    }

    public function motivoNoResponde(): ?string
    {
        if ($this->puedeResponder()) {
            return null;
        }

        if (! $this->abierto()) {
            return 'El reclamo está cerrado.';
        }

        return 'Mercado Libre no habilita responder este reclamo ahora'.match ($this->textoResponsable()) {
            'Comprador' => ' (le toca al comprador).',
            'Mercado Libre' => ' (lo está revisando Mercado Libre).',
            default => '.',
        };
    }

    public function textoTipo(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }

    public function textoEtapa(): string
    {
        return self::ETAPAS[$this->etapa] ?? (string) $this->etapa;
    }

    public function textoResponsable(): ?string
    {
        return match ($this->responsable_accion) {
            'seller', 'respondent' => 'Pompei',
            'buyer', 'complainant' => 'Comprador',
            'mediator' => 'Mercado Libre',
            null, '' => null,
            default => $this->responsable_accion,
        };
    }

    public function textoReputacion(): ?string
    {
        return self::REPUTACION[$this->afecta_reputacion] ?? null;
    }

    public function textoMotivo(): string
    {
        return $this->motivo_texto ?: match (substr((string) $this->motivo_id, 0, 3)) {
            'PNR' => 'Producto no recibido',
            'PDD' => 'Producto distinto o defectuoso',
            'CS' => 'Compra cancelada',
            default => (string) ($this->motivo_id ?? '—'),
        };
    }

    /** No hay URL documentada del reclamo para el vendedor: se abre la venta (research R9). */
    public function urlMercadoLibre(): ?string
    {
        $orden = $this->orden?->ml_order_id ?? ($this->recurso === 'order' ? $this->recurso_id_ml : null);

        return $orden ? "https://www.mercadolibre.com.ar/ventas/{$orden}/detalle" : null;
    }
}
