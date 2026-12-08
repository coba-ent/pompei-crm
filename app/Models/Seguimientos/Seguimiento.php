<?php

namespace App\Models\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Enums\Seguimientos\TipoSeguimiento;
use App\Enums\Whatsapp\EstadoMensaje;
use App\Models\Cliente;
use App\Models\Integraciones\WhatsappMensaje;
use App\Models\Presupuesto;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Spec 118 — un envío programado por WhatsApp (seguimiento de presupuesto o recordatorio de
 * recambio). Ver specs/118-seguimientos-whatsapp/data-model.md.
 */
class Seguimiento extends Model
{
    protected $table = 'seguimientos';

    protected $fillable = [
        'tipo', 'estado', 'origen', 'cliente_id', 'presupuesto_id', 'producto_recambio_id', 'venta_id',
        'telefono', 'nombre_saludo', 'programado_para', 'clave_programado', 'reclamado_en', 'envio_automatico', 'enviado_en',
        'wa_mensaje_id', 'motivo', 'motivo_detalle', 'reintento_de_id', 'respuesta_mensaje_id',
        'respondido_en', 'creado_por_id', 'actualizado_por_id',
    ];

    protected $casts = [
        'tipo' => TipoSeguimiento::class,
        'estado' => EstadoSeguimiento::class,
        'origen' => OrigenSeguimiento::class,
        'motivo' => MotivoSeguimiento::class,
        'programado_para' => 'datetime',
        'reclamado_en' => 'datetime',
        'envio_automatico' => 'boolean',
        'enviado_en' => 'datetime',
        'respondido_en' => 'datetime',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class);
    }

    public function productoRecambio(): BelongsTo
    {
        return $this->belongsTo(ProductoRecambio::class);
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class)->withTrashed();
    }

    public function mensaje(): BelongsTo
    {
        return $this->belongsTo(WhatsappMensaje::class, 'wa_mensaje_id');
    }

    public function respuesta(): BelongsTo
    {
        return $this->belongsTo(WhatsappMensaje::class, 'respuesta_mensaje_id');
    }

    public function reintentoDe(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reintento_de_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }

    public function scopeProgramados(Builder $query): Builder
    {
        return $query->where('estado', EstadoSeguimiento::Programado->value);
    }

    public function scopeVencidos(Builder $query, CarbonInterface $ahora): Builder
    {
        return $query->programados()->where('programado_para', '<=', $ahora);
    }

    public static function clavePresupuesto(int $presupuestoId): string
    {
        return 'presupuesto:'.$presupuestoId;
    }

    public static function claveRecambio(int $productoRecambioId, int $clienteId): string
    {
        return 'recambio:'.$productoRecambioId.':'.$clienteId;
    }

    /**
     * Estado que ve el usuario: el propio mientras no salió; después del envío, el del mensaje en
     * Meta (entregado, leído, falló) o "Respondido" si el cliente contestó.
     *
     * @return array{clave: string, etiqueta: string, badge: string}
     */
    public function estadoVisible(): array
    {
        if ($this->estado === EstadoSeguimiento::Enviado) {
            if ($this->respondido_en) {
                return ['clave' => 'respondido', 'etiqueta' => 'Respondido', 'badge' => 'success'];
            }

            return match ($this->mensaje?->estado) {
                EstadoMensaje::Fallido => ['clave' => 'fallido', 'etiqueta' => 'Falló en Meta', 'badge' => 'danger'],
                EstadoMensaje::Leido => ['clave' => 'leido', 'etiqueta' => 'Leído', 'badge' => 'primary'],
                EstadoMensaje::Entregado => ['clave' => 'entregado', 'etiqueta' => 'Entregado', 'badge' => 'info'],
                default => ['clave' => 'enviado', 'etiqueta' => 'Enviado', 'badge' => 'light text-dark border'],
            };
        }

        return match ($this->estado) {
            EstadoSeguimiento::Programado => ['clave' => 'programado', 'etiqueta' => 'Programado', 'badge' => 'secondary'],
            EstadoSeguimiento::Enviando => ['clave' => 'enviando', 'etiqueta' => 'Enviando…', 'badge' => 'info'],
            EstadoSeguimiento::Cancelado => ['clave' => 'cancelado', 'etiqueta' => 'Cancelado', 'badge' => 'light text-muted border'],
            EstadoSeguimiento::Fallido => ['clave' => 'fallido', 'etiqueta' => 'Fallido', 'badge' => 'danger'],
            EstadoSeguimiento::Omitido => ['clave' => 'omitido', 'etiqueta' => 'Omitido', 'badge' => 'warning text-dark'],
            default => ['clave' => $this->estado->value, 'etiqueta' => $this->estado->value, 'badge' => 'secondary'],
        };
    }

    /** "Presupuesto 40" / "Recambio: Cartucho …" — para la tabla y los avisos. */
    public function referencia(): string
    {
        if ($this->tipo === TipoSeguimiento::Presupuesto) {
            return 'Presupuesto '.$this->presupuesto_id;
        }

        return 'Recambio: '.($this->productoRecambio?->producto?->nombre ?? 'producto');
    }
}
