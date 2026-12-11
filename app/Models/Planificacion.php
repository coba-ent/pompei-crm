<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Planificación (spec 107): evento de trabajo agendado (instalación/envío/otro) que puede agrupar
 * varias Ventas (un reparto) o ninguna (visita suelta). NO es documento fiscal ni contable: no
 * mueve stock, tesorería ni comprobantes fiscales (FR-011). Sin soft delete (research.md D3).
 */
class Planificacion extends Model
{
    protected $table = 'planificaciones';

    protected $fillable = [
        'tipo', 'fecha', 'fecha_hasta', 'hora', 'hora_hasta', 'estado', 'direccion', 'notas',
        'tecnico_id', 'transportista_id', 'responsable_id', 'creado_por_id',
    ];

    protected $casts = [
        'fecha' => 'date',
        'fecha_hasta' => 'date',
    ];

    /**
     * Spec 120: `fecha` es la fecha DESDE y `hora` la hora DESDE (no se renombraron, research D1).
     * Red para cualquier camino de alta que no mande `fecha_hasta` (tests, seeders, código viejo):
     * una planificación sin fecha hasta es de un solo día.
     */
    protected static function booted(): void
    {
        static::saving(function (Planificacion $p) {
            if (empty($p->fecha_hasta) && ! empty($p->fecha)) {
                $p->fecha_hasta = $p->fecha;
            }
        });
    }

    /** "Todo el día" no es columna: es no tener hora desde (research D2). */
    public function esTodoElDia(): bool
    {
        return empty($this->hora);
    }

    public function esDeVariosDias(): bool
    {
        return $this->fecha && $this->fecha_hasta && ! $this->fecha->isSameDay($this->fecha_hasta);
    }

    /** "14/12/2026" o "14/12/2026 al 15/12/2026" (FR-014). */
    public function textoFecha(): string
    {
        $desde = optional($this->fecha)->format('d/m/Y') ?? '';

        return $this->esDeVariosDias() ? $desde.' al '.$this->fecha_hasta->format('d/m/Y') : $desde;
    }

    /** "09:00 a 13:00", "desde las 09:00" o "Todo el día" (FR-019). */
    public function textoHorario(): string
    {
        if ($this->esTodoElDia()) {
            return 'Todo el día';
        }
        $desde = substr((string) $this->hora, 0, 5);

        return $this->hora_hasta ? $desde.' a '.substr((string) $this->hora_hasta, 0, 5) : 'desde las '.$desde;
    }

    /**
     * Planificaciones que tocan el período (FR-011/FR-012): alguno de sus días cae dentro.
     * Con `$hastaExclusivo` (FullCalendar manda `end` exclusivo) se compara con `<`.
     */
    public function scopeQueSolapa(Builder $query, ?string $desde, ?string $hasta, bool $hastaExclusivo = false): Builder
    {
        if ($hasta) {
            $query->whereDate('fecha', $hastaExclusivo ? '<' : '<=', $hasta);
        }
        if ($desde) {
            $query->whereDate('fecha_hasta', '>=', $desde);
        }

        return $query;
    }

    /**
     * Etiqueta del estado según el tipo (05/12/2026, pedido del usuario): "Realizada" se lee como
     * lo que realmente pasó — un envío queda "Enviado", una instalación "Instalado". El valor en
     * base sigue siendo `realizada` para los tres tipos (filtros y reglas no cambian).
     */
    public static function etiquetaEstado(string $tipo, string $estado): string
    {
        if ($estado === 'realizada') {
            return match ($tipo) {
                'envio' => 'Enviado',
                'instalacion' => 'Instalado',
                default => 'Realizada',
            };
        }

        return match ($estado) {
            'pendiente' => 'Pendiente',
            'cancelada' => 'Cancelada',
            default => $estado,
        };
    }

    public function tecnico(): BelongsTo
    {
        return $this->belongsTo(Tecnico::class);
    }

    public function transportista(): BelongsTo
    {
        return $this->belongsTo(Transportista::class);
    }

    public function responsable(): BelongsTo
    {
        // 11/12/2026: lista propia de personas (Responsable), ya no un usuario del sistema.
        return $this->belongsTo(Responsable::class, 'responsable_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }

    public function trabajos(): BelongsToMany
    {
        return $this->belongsToMany(Trabajo::class, 'planificacion_trabajo')->withTimestamps()->orderBy('trabajos.nombre');
    }

    public function ventas(): BelongsToMany
    {
        return $this->belongsToMany(Venta::class, 'planificacion_venta')->withTimestamps();
    }
}
