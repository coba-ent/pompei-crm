<?php

namespace App\Models\Integraciones;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Registro único (single-tenant) con la configuración del bot de sugerencias
 * (spec 033, data-model.md § `ml_bot_configuracion`). Acceder siempre por
 * actual(), mismo patrón que `MercadoLibreConfiguracion`.
 */
class MercadoLibreBotConfiguracion extends Model
{
    protected $table = 'ml_bot_configuracion';

    protected $fillable = [
        'instrucciones_tono', 'activo', 'actualizada_por', 'actualizada_en',
        'fuera_horario_activa', 'horario_atencion', 'fuera_horario_espera_minutos', 'fuera_horario_texto',
        'preguntas_automaticas', 'preguntas_automaticas_por', 'preguntas_automaticas_en', 'ultimo_informe', 'ultimo_informe_en',
        'postventa_automatica', 'postventa_automatica_por', 'postventa_automatica_en', 'postventa_casos',
        'reclamos_primer_contacto', 'reclamos_primer_contacto_por', 'reclamos_primer_contacto_en', 'reclamos_textos',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'fuera_horario_activa' => 'boolean',
        'preguntas_automaticas' => 'boolean',
        'preguntas_automaticas_en' => 'datetime',
        'postventa_automatica' => 'boolean',
        'postventa_automatica_en' => 'datetime',
        'postventa_casos' => 'array',
        'reclamos_primer_contacto' => 'boolean',
        'reclamos_primer_contacto_en' => 'datetime',
        'reclamos_textos' => 'array',
        'ultimo_informe' => 'array',
        'ultimo_informe_en' => 'datetime',
        'horario_atencion' => 'array',
        'fuera_horario_espera_minutos' => 'integer',
        'actualizada_en' => 'datetime',
    ];

    public function actualizadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actualizada_por');
    }

    /**
     * Horario de atención de preguntas (spec 131): [1..7 => [['09:00', '19:00'], …]]. Sin cargar = el de config.
     *
     * @return array<int, list<array{0: string, 1: string}>>
     */
    public function horarioAtencion(): array
    {
        $horario = $this->horario_atencion ?? (array) config('bot_mensajeria.fuera_horario.horario');
        $limpio = [];
        foreach (range(1, 7) as $dia) {
            $limpio[$dia] = array_values(array_map(fn ($f) => [(string) $f[0], (string) $f[1]], (array) ($horario[$dia] ?? $horario[(string) $dia] ?? [])));
        }

        return $limpio;
    }

    public function textoFueraHorario(): string
    {
        return filled($this->fuera_horario_texto) ? (string) $this->fuera_horario_texto : (string) config('bot_mensajeria.fuera_horario.texto');
    }

    public function esperaFueraHorario(): int
    {
        return (int) ($this->fuera_horario_espera_minutos ?: config('bot_mensajeria.fuera_horario.espera_minutos', 10));
    }

    public function preguntasAutomaticasPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'preguntas_automaticas_por');
    }

    /** Spec 133: el bot responde solo las preguntas que sabe. Exige los dos: nunca un interruptor "dormido". */
    public function preguntasAutomaticas(): bool
    {
        return (bool) $this->activo && (bool) $this->preguntas_automaticas;
    }

    /** Quién y cuándo quedan propios: otros guardados de la pantalla no los pisan (research D1). */
    public function cambiarPreguntasAutomaticas(bool $activa, ?int $usuarioId): void
    {
        $this->update([
            'preguntas_automaticas' => $activa,
            'preguntas_automaticas_por' => $usuarioId,
            'preguntas_automaticas_en' => now(),
        ]);
    }

    public function postventaAutomaticaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'postventa_automatica_por');
    }

    /** Spec 135: el bot manda sola la post-venta de los casos prendidos. Exige el bot y el general. */
    public function postventaAutomatica(): bool
    {
        return (bool) $this->activo && (bool) $this->postventa_automatica;
    }

    /** El caso está prendido para salir solo (además hace falta postventaAutomatica()). */
    public function casoAutomatico(string $codigo): bool
    {
        return isset(((array) $this->postventa_casos)[$codigo]);
    }

    /** Desde cuándo sale solo el caso: lo anterior no sale (FR-004). */
    public function casoAutomaticoDesde(string $codigo): ?Carbon
    {
        $en = ((array) $this->postventa_casos)[$codigo]['en'] ?? null;

        return $en ? Carbon::parse($en, 'UTC') : null;
    }

    /** @return array{en: ?Carbon, por: ?int} */
    public function casoAutomaticoCambio(string $codigo): array
    {
        $dato = ((array) $this->postventa_casos)[$codigo] ?? null;

        return ['en' => $this->casoAutomaticoDesde($codigo), 'por' => isset($dato['por']) ? (int) $dato['por'] : null];
    }

    public function cambiarPostventaAutomatica(bool $activa, ?int $usuarioId): void
    {
        $this->update([
            'postventa_automatica' => $activa,
            'postventa_automatica_por' => $usuarioId,
            'postventa_automatica_en' => now(),
        ]);
    }

    /** Prender guarda quién y cuándo (el corte); apagar lo saca de la lista. */
    public function cambiarCasoAutomatico(string $codigo, bool $activa, ?int $usuarioId): void
    {
        $casos = (array) $this->postventa_casos;

        if ($activa) {
            $casos[$codigo] = ['en' => now()->utc()->format('Y-m-d H:i:s'), 'por' => $usuarioId];
        } else {
            unset($casos[$codigo]);
        }

        $this->update(['postventa_casos' => $casos === [] ? null : $casos]);
    }

    public function reclamosPrimerContactoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reclamos_primer_contacto_por');
    }

    /** Spec 136: el bot escribe el primer mensaje de los reclamos nuevos. Exige el bot y el interruptor. */
    public function primerContactoReclamos(): bool
    {
        return (bool) $this->activo && (bool) $this->reclamos_primer_contacto;
    }

    /** Prender deja la fecha de corte: sólo los reclamos abiertos después. */
    public function cambiarPrimerContactoReclamos(bool $activa, ?int $usuarioId): void
    {
        $this->update([
            'reclamos_primer_contacto' => $activa,
            'reclamos_primer_contacto_por' => $usuarioId,
            'reclamos_primer_contacto_en' => now(),
        ]);
    }

    /**
     * Texto del primer contacto para un grupo y una zona (`flex`/`mercado_envios`/`desconocida`). Lo guardado pisa
     * al de config; `cualquiera` sirve de respaldo, salvo en "dañado", que necesita la zona.
     */
    public function textoReclamo(string $grupo, string $zona): ?string
    {
        $textos = $this->textosReclamos()[$grupo] ?? [];

        if ($zona !== 'desconocida' && filled($textos[$zona] ?? null)) {
            return $textos[$zona];
        }

        return $grupo === 'danado' ? null : ($textos['cualquiera'] ?? null);
    }

    /** @return array<string, array<string, string>> config con lo guardado encima (lo vacío no pisa). */
    public function textosReclamos(): array
    {
        $textos = (array) config('bot_mensajeria.reclamos.textos', []);
        foreach ((array) $this->reclamos_textos as $grupo => $zonas) {
            foreach ((array) $zonas as $zona => $texto) {
                if (isset($textos[$grupo][$zona]) && filled($texto)) {
                    $textos[$grupo][$zona] = (string) $texto;
                }
            }
        }

        return $textos;
    }

    public static function actual(): self
    {
        $configuracion = static::query()->first();

        if (! $configuracion) {
            $configuracion = new static();
            $configuracion->id = 1;
            $configuracion->activo = false;
            $configuracion->save();
            $configuracion->refresh(); // los valores por defecto de la base (spec 131)
        }

        return $configuracion;
    }
}
