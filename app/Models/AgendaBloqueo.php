<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bloqueo de agenda (spec 123): días o franjas en que no se puede agendar (feriados, vísperas,
 * vacaciones). Sin hora = día entero. Generales, no por técnico.
 */
class AgendaBloqueo extends Model
{
    protected $table = 'agenda_bloqueos';

    protected $fillable = ['fecha_desde', 'fecha_hasta', 'hora_desde', 'hora_hasta', 'motivo', 'origen', 'creado_por_id'];

    protected $casts = [
        'fecha_desde' => 'date',
        'fecha_hasta' => 'date',
    ];

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }

    public function esTodoElDia(): bool
    {
        return empty($this->hora_desde);
    }

    public function horaDesde(): ?string
    {
        return $this->hora_desde ? substr((string) $this->hora_desde, 0, 5) : null;
    }

    public function horaHasta(): ?string
    {
        return $this->hora_hasta ? substr((string) $this->hora_hasta, 0, 5) : null;
    }

    /** Bloqueos que tocan el período (alguno de sus días cae dentro). */
    public function scopeQueSolapa(Builder $q, string $desde, string $hasta, bool $hastaExclusivo = false): Builder
    {
        return $q->whereDate('fecha_desde', $hastaExclusivo ? '<' : '<=', $hasta)
            ->whereDate('fecha_hasta', '>=', $desde);
    }

    public function textoFecha(): string
    {
        $d = $this->fecha_desde->format('d/m/Y');

        return $this->fecha_desde->isSameDay($this->fecha_hasta) ? $d : $d.' al '.$this->fecha_hasta->format('d/m/Y');
    }

    public function textoHorario(): string
    {
        return $this->esTodoElDia() ? 'todo el día' : 'de '.$this->horaDesde().' a '.$this->horaHasta();
    }
}
