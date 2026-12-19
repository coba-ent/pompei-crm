<?php

namespace App\Models\Integraciones;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
    ];

    protected $casts = [
        'activo' => 'boolean',
        'fuera_horario_activa' => 'boolean',
        'preguntas_automaticas' => 'boolean',
        'preguntas_automaticas_en' => 'datetime',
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
