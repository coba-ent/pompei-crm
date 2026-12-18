<?php

namespace App\Models\Integraciones;

use App\Models\User;
use App\Services\MercadoLibre\Bot\ResultadoFacturas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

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

    public const DE_MENSAJE = 'mensaje';

    /** Caso de las preguntas de publicaciones (spec 128): no está en el catálogo post-venta. */
    public const PREGUNTA = 'pregunta';

    /** Nace cuando la factura pedida se aprueba después de haber contestado (spec 127). */
    public const DE_FACTURA = 'factura_posterior';

    /** Respuesta automática fuera de horario (spec 131): sólo `programada` cambia, y una sola vez. */
    public const FH_PROGRAMADA = 'programada';

    public const FH_ENVIADA = 'enviada';

    public const FH_SIMULADA = 'simulada';

    public const FH_NO_HIZO_FALTA = 'no_hizo_falta';

    public const FH_EN_HORARIO = 'en_horario';

    public const FH_TOPE = 'tope';

    public const FH_REPETIDA = 'repetida';

    public const FH_FALLIDA = 'fallida';

    /** Envío automático con el modo Automático (spec 132): programada → enviada | no_hizo_falta | tope | fallida. */
    public const AUTO_PROGRAMADA = 'programada';

    public const AUTO_ENVIADA = 'enviada';

    public const AUTO_NO_HIZO_FALTA = 'no_hizo_falta';

    public const AUTO_TOPE = 'tope';

    public const AUTO_FALLIDA = 'fallida';

    protected $fillable = [
        'ml_conversacion_id', 'ml_mensaje_id', 'origen', 'texto_sugerido', 'adjuntos', 'fuentes', 'estado', 'error_mensaje', 'generada_en',
        'modo', 'caso', 'motivo', 'aviso', 'confianza', 'modelo', 'costo_usd', 'deriva', 'pedida_por',
        'reemplazada_en', 'descartada_en', 'descartada_por',
        'fuera_horario', 'fuera_horario_en', 'fuera_horario_detalle',
        'automatica', 'automatica_en', 'automatica_detalle',
    ];

    protected $casts = [
        'generada_en' => 'datetime',
        'reemplazada_en' => 'datetime',
        'descartada_en' => 'datetime',
        'fuera_horario_en' => 'datetime',
        'automatica_en' => 'datetime',
        'confianza' => 'float',
        'costo_usd' => 'float',
        'deriva' => 'boolean',
        'adjuntos' => 'array', // ids de comprobantes_fiscales (spec 127)
        'fuentes' => 'array', // [{tipo, titulo, dato, url}] que respaldan una respuesta (spec 128)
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

    /**
     * A la vista en la bandeja: sin descartar ni reemplazar y sin respuesta posterior del negocio. La
     * que trae una factura aprobada después nace ya contestada: vale hasta enviarla o cerrar la gestión.
     */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query
            ->whereNull('ml_sugerencias.reemplazada_en')
            ->whereNull('ml_sugerencias.descartada_en')
            ->where('ml_sugerencias.estado', '!=', self::SIN_ACCION)
            ->where(fn (Builder $w) => $w
                ->where(fn (Builder $m) => $m->where('ml_sugerencias.origen', self::DE_MENSAJE)
                    ->whereNotExists(fn ($q) => self::respuestaPosterior($q)))
                ->orWhere(fn (Builder $f) => $f->where('ml_sugerencias.origen', self::DE_FACTURA)
                    ->whereDoesntHave('respuesta')
                    ->whereExists(fn ($q) => $q->selectRaw('1')->from('ml_gestiones as g')
                        ->whereColumn('g.ml_conversacion_id', 'ml_sugerencias.ml_conversacion_id')
                        ->where('g.tipo', 'factura')->where('g.estado', MercadoLibreGestion::ABIERTA))));
    }

    /**
     * Lo que el bot había encontrado para mensajes que ya se contestaron (en el CRM o directo en
     * Mercado Libre): sólo para consultar, no se puede usar ni descartar.
     */
    public function scopeYaContestadas(Builder $query): Builder
    {
        return $query
            ->whereNull('ml_sugerencias.reemplazada_en')
            ->whereNull('ml_sugerencias.descartada_en')
            ->where('ml_sugerencias.origen', self::DE_MENSAJE)
            ->whereIn('ml_sugerencias.estado', [self::LISTA, self::PERSONA])
            ->whereExists(fn ($q) => self::respuestaPosterior($q));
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

    public function esPosterior(): bool
    {
        return $this->origen === self::DE_FACTURA;
    }

    /** @return list<int> ids de comprobantes que lleva adjuntos, ordenados */
    public function idsAdjuntos(): array
    {
        $ids = array_map('intval', (array) $this->adjuntos);
        sort($ids);

        return $ids;
    }

    private function nombreDelCaso(): ?string
    {
        return match (true) {
            $this->caso !== self::PREGUNTA => $this->caso ? config("bot_mensajeria.casos.{$this->caso}.nombre") : null,
            $this->estado === self::LISTA => 'Respuesta encontrada',
            $this->estado === self::PERSONA => $this->fuentes ? 'Dato útil' : 'Sin respuesta',
            default => null,
        };
    }

    /**
     * Forma de consulta para un mensaje ya contestado: sin acciones ni facturas para enviar.
     *
     * @return array<string, mixed>
     */
    public function paraConsulta(): array
    {
        return [
            'id' => $this->id,
            'estado' => $this->estado,
            'caso' => $this->caso,
            'caso_nombre' => $this->nombreDelCaso(),
            'mensaje' => Str::limit((string) $this->mensaje?->texto, 160),
            'texto' => $this->texto_sugerido,
            'con_factura' => $this->idsAdjuntos() !== [],
            'fuentes' => $this->fuentes ?? [],
            'consultada_en' => $this->generada_en?->toJSON(),
            'motivo' => $this->estado === self::PERSONA ? $this->aviso : null,
            'usada' => $this->respuesta !== null,
            'usada_con_cambios' => (bool) $this->respuesta?->sugerencia_editada,
        ];
    }

    /**
     * Forma que espera la bandeja (contracts/bandeja-bot.md y factura-adjunta.md).
     *
     * @param  ResultadoFacturas|null  $facturas  lo que corresponde mandar AHORA: si cambió, no se ofrece
     * @return array<string, mixed>
     */
    public function paraPantalla(?ResultadoFacturas $facturas = null): array
    {
        $vencida = $this->vencida();
        $lleva = $this->idsAdjuntos();
        $sigue = $lleva !== [] && $facturas?->ok() && $facturas->ids() === $lleva;

        return [
            'id' => $this->id,
            'ml_mensaje_id' => $this->ml_mensaje_id,
            'estado' => $vencida ? self::ERROR : $this->estado,
            'caso' => $this->caso,
            'caso_nombre' => $this->nombreDelCaso(),
            'fuentes' => $this->fuentes ?? [],
            'consultada_en' => $this->generada_en?->toJSON(),
            'origen' => $this->origen ?? self::DE_MENSAJE,
            'texto' => $this->texto_sugerido,
            'adjuntos' => $sigue ? array_map(fn ($f) => [
                'id' => $f->id,
                'etiqueta' => "Factura {$f->tipo_comprobante} {$f->numero}",
                'url' => route('mensajeria.sugerencias.factura', [$this->id, $f->id], false),
            ], $facturas->facturas) : [],
            // Estaba la factura y dejó de corresponder: se explica y la pantalla no deja usarla.
            'factura_invalida' => $lleva !== [] && ! $sigue,
            'aviso' => match (true) {
                $this->estado !== self::LISTA => null,
                $lleva !== [] && ! $sigue => $facturas?->texto ?? 'La factura de la venta cambió: pedí la sugerencia de nuevo.',
                default => $this->aviso,
            },
            'motivo' => $this->estado === self::PERSONA ? $this->aviso : null,
            'error' => $vencida ? 'La sugerencia tardó demasiado.' : $this->error_mensaje,
            'pedida_a_mano' => $this->pedida_por !== null,
            'creada_en' => $this->created_at?->toJSON(),
        ];
    }
}
