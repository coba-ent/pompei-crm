<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Compra extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'compras';

    protected $fillable = [
        'legacy_id',
        'proveedor_id', 'creado_por_id', 'categoria_id', 'deposito_id', 'tipo_comprobante', 'nro_comprobante',
        'fecha_emision', 'fecha_vto_pago', 'servicio_desde', 'servicio_hasta',
        'mes_imputacion_iva', 'subtotal_sin_descuento', 'descuento_general_pct',
        'descuento_general_tipo', 'descuento_general_monto', 'descuento',
        'subtotal_con_descuento', 'total', 'nota_interna', 'submit_token',
    ];

    protected $casts = [
        'fecha_emision' => 'date',
        'fecha_vto_pago' => 'date',
        'servicio_desde' => 'date',
        'servicio_hasta' => 'date',
        'mes_imputacion_iva' => 'date',
        'subtotal_sin_descuento' => 'decimal:2',
        'descuento_general_pct' => 'decimal:2',
        'descuento_general_monto' => 'decimal:2',
        'descuento' => 'decimal:2',
        'subtotal_con_descuento' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function deposito(): BelongsTo
    {
        return $this->belongsTo(Deposito::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CompraItem::class);
    }

    public function conceptos(): HasMany
    {
        return $this->hasMany(CompraConcepto::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }

    public function notasCreditoDebito(): HasMany
    {
        return $this->hasMany(NotaCreditoDebito::class);
    }

    public function remitos(): HasMany
    {
        return $this->hasMany(Remito::class);
    }

    /** Comprobante fiscal vigente: el aprobado si existe, si no el último intento (ver Venta::comprobanteFiscal()). */
    public function comprobanteFiscal(): MorphOne
    {
        return $this->morphOne(ComprobanteFiscal::class, 'comprobantable')
            ->orderByRaw("CASE WHEN estado = 'aprobado' THEN 0 ELSE 1 END")
            ->orderByDesc('id');
    }

    /** Historial completo de intentos contra ARCA, incluidos los rechazados. */
    public function comprobantesFiscales(): MorphMany
    {
        return $this->morphMany(ComprobanteFiscal::class, 'comprobantable');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }

    public function etiquetas(): MorphToMany
    {
        return $this->morphToMany(Etiqueta::class, 'etiquetable');
    }

    /** Pagado = Σ pagos no anulados (derivado, data-model.md §Cálculos clave). */
    public function pagado(): float
    {
        return (float) $this->pagos()->sum('monto');
    }

    public function totalNotasCredito(): float
    {
        return (float) $this->notasCreditoDebito()->where('tipo', 'credito')->sum('monto');
    }

    public function totalNotasDebito(): float
    {
        return (float) $this->notasCreditoDebito()->where('tipo', 'debito')->sum('monto');
    }

    /** Aplicaciones de saldo a favor que ESTA compra recibió de otras (spec 072). */
    public function creditosRecibidos(): MorphMany
    {
        return $this->morphMany(AplicacionCredito::class, 'destino');
    }

    /** Aplicaciones de saldo a favor que esta compra cedió a otras (spec 072). */
    public function creditosCedidos(): MorphMany
    {
        return $this->morphMany(AplicacionCredito::class, 'origen');
    }

    /** Σ crédito recibido de otros comprobantes: baja el A Pagar como si fuera un pago. */
    public function creditoRecibido(): float
    {
        return (float) $this->creditosRecibidos()->sum('monto');
    }

    /** Σ crédito cedido a otros comprobantes: **devuelve** saldo a esta compra (evita el doble conteo). */
    public function creditoCedido(): float
    {
        return (float) $this->creditosCedidos()->sum('monto');
    }

    /**
     * Saldo a favor de esta compra todavía disponible para imputar a otra del mismo proveedor
     * (FR-001). Se mide por el saldo a favor efectivo, no por el monto de la Nota de Crédito.
     */
    public function creditoDisponible(): float
    {
        if (! $this->notasCreditoDebito()->where('tipo', 'credito')->exists()) {
            return 0.0;
        }

        // El crédito recibido cuenta como pago (mismo criterio que CreditoCliente::saldoBase()).
        $saldoBase = (float) $this->total + $this->totalNotasDebito() - $this->totalNotasCredito() - $this->pagado() - $this->creditoRecibido();

        return round(max(0.0, max(0.0, -$saldoBase) - $this->creditoCedido()), 2);
    }

    /**
     * A Pagar = Total + Σ ND − Σ NC − Pagado − Crédito recibido + Crédito cedido (derivado, nunca
     * almacenado — Clarifications).
     *
     * Los dos últimos términos hacen que aplicar saldo a favor de proveedor sea una
     * **transferencia** entre dos compras y no una creación de saldo (spec 072, FR-003a).
     */
    public function aPagar(): float
    {
        return round(
            (float) $this->total + $this->totalNotasDebito() - $this->totalNotasCredito() - $this->pagado()
            - $this->creditoRecibido() + $this->creditoCedido(),
            2
        );
    }

    /** Estado de pago derivado: a_pagar / parcial / pagado. Nunca forzable (Clarifications). */
    public function estadoPago(): string
    {
        if ($this->aPagar() <= 0) {
            return 'pagado';
        }

        if ($this->fecha_vto_pago && $this->fecha_vto_pago->isPast() && $this->aPagar() > 0.005) {
            return 'vencido';
        }

        return $this->pagado() > 0 ? 'parcial' : 'a_pagar';
    }

    /** N° de comprobante correlativo simple por tipo (dato sin emisión fiscal — research.md §9). */
    public static function siguienteNroComprobante(string $tipoComprobante): string
    {
        $n = static::withTrashed()->where('tipo_comprobante', $tipoComprobante)->count() + 1;

        return '0001-'.str_pad((string) $n, 8, '0', STR_PAD_LEFT);
    }
}
