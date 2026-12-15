<?php

namespace App\Models\Integraciones;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Decisión del bot sobre una tanda de mensajes del comprador (spec 126, data-model
 * § `ml_sugerencias`; nació en la spec 033 como borrador de texto libre). Pertenece al
 * último mensaje de la tanda. Nunca se envía sola.
 */
class MercadoLibreSugerencia extends Model
{
    public const GENERANDO = 'generando';

    public const LISTA = 'lista';

    public const PERSONA = 'persona';

    public const SIN_ACCION = 'sin_accion';

    public const ERROR = 'error';

    protected $table = 'ml_sugerencias';

    protected $fillable = [
        'ml_conversacion_id', 'ml_mensaje_id', 'texto_sugerido', 'estado', 'error_mensaje', 'generada_en',
        'modo', 'caso', 'motivo', 'aviso', 'confianza', 'modelo', 'costo_usd', 'deriva', 'pedida_por',
        'reemplazada_en', 'descartada_en', 'descartada_por',
    ];

    protected $casts = [
        'generada_en' => 'datetime',
        'reemplazada_en' => 'datetime',
        'descartada_en' => 'datetime',
        'confianza' => 'float',
        'costo_usd' => 'float',
        'deriva' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $s) {
            $s->ml_conversacion_id ??= MercadoLibreMensaje::whereKey($s->ml_mensaje_id)->value('ml_conversacion_id');
        });
    }

    public function mensaje(): BelongsTo
    {
        return $this->belongsTo(MercadoLibreMensaje::class, 'ml_mensaje_id');
    }

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(MercadoLibreConversacion::class, 'ml_conversacion_id');
    }

    public function respuesta(): HasOne
    {
        return $this->hasOne(MercadoLibreRespuestaEnviada::class, 'ml_sugerencia_id')->where('resultado', 'exito');
    }

    /** A la vista en la bandeja: sin descartar ni reemplazar y sin respuesta posterior del negocio. */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query
            ->whereNull('ml_sugerencias.reemplazada_en')
            ->whereNull('ml_sugerencias.descartada_en')
            ->where('ml_sugerencias.estado', '!=', self::SIN_ACCION)
            ->whereNotExists(fn ($q) => self::respuestaPosterior($q));
    }

    /** Subconsulta: mensaje del negocio posterior al mensaje de la sugerencia. */
    public static function respuestaPosterior($q): void
    {
        $q->selectRaw('1')
            ->from('ml_mensajes as r')
            ->join('ml_mensajes as propio', 'propio.id', '=', 'ml_sugerencias.ml_mensaje_id')
            ->whereColumn('r.ml_conversacion_id', 'propio.ml_conversacion_id')
            ->where('r.origen', 'negocio')
            ->where(fn ($w) => $w->whereColumn('r.enviado_en', '>', 'propio.enviado_en')
                ->orWhere(fn ($x) => $x->whereColumn('r.enviado_en', 'propio.enviado_en')->whereColumn('r.id', '>', 'propio.id')));
    }

    /** El trabajo murió sin avisar: sigue "generando" mucho después de empezar. */
    public function vencida(): bool
    {
        return $this->estado === self::GENERANDO
            && $this->created_at?->lt(now()->subSeconds((int) config('bot_mensajeria.sugerencia_vencida_segundos', 120)));
    }

    /** Forma que espera la bandeja (contracts/bandeja-bot.md). @return array<string, mixed> */
    public function paraPantalla(): array
    {
        $vencida = $this->vencida();

        return [
            'id' => $this->id,
            'ml_mensaje_id' => $this->ml_mensaje_id,
            'estado' => $vencida ? self::ERROR : $this->estado,
            'caso' => $this->caso,
            'caso_nombre' => $this->caso ? config("bot_mensajeria.casos.{$this->caso}.nombre") : null,
            'texto' => $this->texto_sugerido,
            'motivo' => $this->estado === self::PERSONA ? $this->aviso : null,
            'error' => $vencida ? 'La sugerencia tardó demasiado.' : $this->error_mensaje,
            'pedida_a_mano' => $this->pedida_por !== null,
            'creada_en' => $this->created_at?->toJSON(),
        ];
    }
}
