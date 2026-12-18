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
    ];

    protected $casts = [
        'activo' => 'boolean',
        'fuera_horario_activa' => 'boolean',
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
