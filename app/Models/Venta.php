<?php

namespace App\Models;

use App\Models\Integraciones\MercadoLibreOrden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Venta extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'ventas';

    protected $fillable = [
        'presupuesto_id', 'origen', 'cliente_id', 'categoria_id', 'lista_precio_id', 'deposito_id',
        'fecha_emision', 'fecha_validez', 'servicio_desde', 'servicio_hasta',
        'tipo_comprobante', 'nro_comprobante', 'sin_comprobante_fiscal', 'fecha_vto_cobro',
        'descuento_general_pct', 'descuento_general_tipo', 'descuento_general_monto', 'subtotal_sin_descuento', 'descuento',
        'subtotal_con_descuento', 'total', 'nota_cliente', 'nota_interna',
        'formas_pago', 'metodos_envio', 'vendedor_id', 'creado_por_id', 'submit_token', 'legacy_id',
        'ml_order_id', 'tn_order_id',
    ];

    protected $casts = [
        'fecha_emision' => 'date',
        'fecha_validez' => 'date',
        'servicio_desde' => 'date',
        'servicio_hasta' => 'date',
        'fecha_vto_cobro' => 'date',
        'descuento_general_pct' => 'decimal:2',
        'descuento_general_monto' => 'decimal:2',
        'subtotal_sin_descuento' => 'decimal:2',
        'descuento' => 'decimal:2',
        'subtotal_con_descuento' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    /**
     * Una venta sin fecha de vencimiento vence el día que se emite.
     *
     * Va en el modelo y no en el controlador porque las ventas se crean por muchas puertas —alta
     * manual, conversión de Presupuesto, Mercado Libre, Tiendanube, los comandos de importación— y
     * sólo el alta manual pedía el campo. El resto las dejaba en `NULL`, y una venta sin
     * vencimiento **nunca figura como vencida**: ni en el KPI del listado ni en el aging de la
     * Cuenta Corriente, que también tratan el `NULL` como "a vencer". El agujero se abrió el
     * 06/08/2026 y para el 16/08 ya eran 200 ventas.
     *
     * El default no se inventa: en el export de Contagram las 3.529 ventas de 2026 tienen
     * vencimiento cargado y en las 3.529 coincide con la emisión.
     */
    protected static function booted(): void
    {
        static::creating(function (self $venta) {
            $venta->fecha_vto_cobro ??= $venta->fecha_emision;
        });
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function listaPrecio(): BelongsTo
    {
        return $this->belongsTo(ListaPrecio::class);
    }

    public function deposito(): BelongsTo
    {
        return $this->belongsTo(Deposito::class);
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Vendedor::class, 'vendedor_id');
    }

    /** Usuario que cargó la Venta — distinto de "Vendedor" (ver modelo_datos.md §ventas). */
    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }

    /** Movimientos de stock generados por esta Venta (StockDeVenta usa $venta como $origen morph). */
    public function movimientosStock(): MorphMany
    {
        return $this->morphMany(MovimientoStock::class, 'origen');
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class);
    }

    /** Orden de Mercado Libre que originó esta Venta, si la hay (FR-033). */
    public function mlOrden(): HasOne
    {
        return $this->hasOne(MercadoLibreOrden::class, 'venta_id');
    }

    public function scopeOrigen(Builder $query, string $origen): Builder
    {
        return $query->where('origen', $origen);
    }

    public function items(): HasMany
    {
        return $this->hasMany(VentaItem::class);
    }

    public function conceptos(): HasMany
    {
        return $this->hasMany(VentaConcepto::class);
    }

    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }

    public function notasCreditoDebito(): HasMany
    {
        return $this->hasMany(NotaCreditoDebito::class);
    }

    public function remitos(): HasMany
    {
        return $this->hasMany(Remito::class);
    }

    /** Spec 107: eventos de trabajo (instalación/envío) que agrupan esta venta. */
    public function planificaciones(): BelongsToMany
    {
        return $this->belongsToMany(Planificacion::class, 'planificacion_venta')->withTimestamps();
    }

    public function etiquetas(): MorphToMany
    {
        return $this->morphToMany(Etiqueta::class, 'etiquetable');
    }

    /**
     * Comprobante fiscal **vigente**: el aprobado si existe, y si no el último intento.
     *
     * Una Venta puede acumular varios `ComprobanteFiscal` (cada rechazo de ARCA deja el suyo, que se
     * conserva como evidencia). Sin este orden explícito, un `morphOne` pelado devuelve un intento
     * cualquiera —en la práctica el rechazo más viejo, sin CAE ni número—, y como de esta relación
     * dependen `estaFacturada()`, `puedeEnviarseAArca()` y el PDF, la Venta quedaba reenviable,
     * editable y sin CAE en el comprobante pese a tener CAE aprobado (incidente 14/08/2026, Venta
     * 24447). Para filtrar por el historial completo usar `comprobantesFiscales()`.
     */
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

    /** Cobrado = Σ cobros no anulados (derivado, data-model.md §Cálculos clave). */
    public function cobrado(): float
    {
        return (float) $this->cobros()->sum('monto');
    }

    public function totalNotasCredito(): float
    {
        return (float) $this->notasCreditoDebito()->where('tipo', 'credito')->sum('monto');
    }

    public function totalNotasDebito(): float
    {
        return (float) $this->notasCreditoDebito()->where('tipo', 'debito')->sum('monto');
    }

    /** Aplicaciones de saldo a favor que ESTA venta recibió de otras (spec 072). */
    public function creditosRecibidos(): MorphMany
    {
        return $this->morphMany(AplicacionCredito::class, 'destino');
    }

    /** Aplicaciones de saldo a favor que esta venta cedió a otras (spec 072). */
    public function creditosCedidos(): MorphMany
    {
        return $this->morphMany(AplicacionCredito::class, 'origen');
    }

    /** Σ crédito recibido de otros comprobantes: baja el A Cobrar como si fuera un cobro. */
    public function creditoRecibido(): float
    {
        return (float) $this->creditosRecibidos()->sum('monto');
    }

    /**
     * Σ crédito cedido a otros comprobantes: **devuelve** saldo a esta venta.
     *
     * Sin este término habría doble conteo: el saldo a favor seguiría entero acá y además habría
     * saldado el comprobante destino, dejando al cliente con crédito duplicado (FR-003a).
     */
    public function creditoCedido(): float
    {
        return (float) $this->creditosCedidos()->sum('monto');
    }

    /**
     * Saldo a favor de esta venta todavía disponible para imputar a otro comprobante (FR-001).
     *
     * Se mide por el saldo a favor **efectivo**, no por el monto de la Nota de Crédito: una NC
     * sobre una venta impaga sólo cancela deuda y no genera crédito.
     */
    public function creditoDisponible(): float
    {
        if (! $this->notasCreditoDebito()->where('tipo', 'credito')->exists()) {
            return 0.0;
        }

        // El crédito recibido cuenta como cobro: si vuelve por una NC, también es saldo a favor
        // (mismo criterio que CreditoCliente::saldoBase()).
        $saldoBase = (float) $this->total + $this->totalNotasDebito() - $this->totalNotasCredito() - $this->cobrado() - $this->creditoRecibido();

        return round(max(0.0, max(0.0, -$saldoBase) - $this->creditoCedido()), 2);
    }

    /**
     * A Cobrar = Total + Σ ND − Σ NC − Cobrado − Crédito recibido + Crédito cedido (derivado,
     * nunca almacenado).
     *
     * Los dos últimos términos hacen que aplicar saldo a favor sea una **transferencia** entre dos
     * comprobantes del mismo cliente y no una creación de saldo: lo que baja acá sube allá y el
     * saldo de cuenta corriente del cliente queda idéntico (spec 072, FR-003a).
     */
    public function aCobrar(): float
    {
        return round(
            (float) $this->total + $this->totalNotasDebito() - $this->totalNotasCredito() - $this->cobrado()
            - $this->creditoRecibido() + $this->creditoCedido(),
            2
        );
    }

    /**
     * Estado de cobro derivado: sin_cobrar / parcial / cobrada.
     *
     * Se decide por el A Cobrar real (total + ND − NC − cobrado), no por si entró plata: una venta
     * saldada con una Nota de Crédito ya no tiene nada que cobrar, y Contagram la muestra
     * "Cobrado" (relevamiento del 20/08/2026, `docs/informe_contagram_notas_credito_mayores/`).
     * Con el criterio anterior —`cobrado <= 0` primero— esas ventas caían en "Sin Cobrar": 457
     * ventas por $43,3M figuraban como deuda de clientes que no debían nada.
     */
    public function estadoCobro(): string
    {
        if ($this->aCobrar() <= 0.005) {
            return 'cobrada';
        }

        return $this->cobrado() > 0 ? 'parcial' : 'sin_cobrar';
    }

    /**
     * Habilita la acción manual "Enviar a ARCA" (spec 040): tipo A/B/C, todavía sin CAE aprobado, y
     * con un certificado fiscal activo (spec 119; antes, la Función Avanzada de Facturación Electrónica).
     */
    public function puedeEnviarseAArca(): bool
    {
        if (! in_array($this->tipo_comprobante, ['A', 'B', 'C'], true)) {
            return false;
        }

        if (! \App\Support\FacturacionElectronica::habilitada()) {
            return false;
        }

        $comprobante = $this->relationLoaded('comprobanteFiscal') ? $this->comprobanteFiscal : $this->comprobanteFiscal()->first();

        return ! ($comprobante && $comprobante->estado === 'aprobado');
    }

    /** Ya tiene CAE aprobado de ARCA: no se puede editar (los datos ya fueron declarados al fisco). */
    public function estaFacturada(): bool
    {
        $comprobante = $this->relationLoaded('comprobanteFiscal') ? $this->comprobanteFiscal : $this->comprobanteFiscal()->first();

        return (bool) ($comprobante && $comprobante->estado === 'aprobado');
    }

    /**
     * Estado de ARCA de la Venta (spec 097, FR-014): sin_enviar / pendiente / aprobado / rechazado,
     * derivado de `comprobanteFiscal` — null si nunca se intentó un envío.
     */
    public function estadoArca(): string
    {
        $comprobante = $this->relationLoaded('comprobanteFiscal') ? $this->comprobanteFiscal : $this->comprobanteFiscal()->first();

        return $comprobante?->estado ?? 'sin_enviar';
    }

    /**
     * Prefijo de la serie interna, sin significado fiscal (research.md §5).
     *
     * Vive en un espacio de nombres separado a propósito: la numeración fiscal real la asigna ARCA
     * sobre el punto de venta configurado (hoy el 9) y se guarda al aprobarse el comprobante, así
     * que la serie interna nunca puede colisionar con ella.
     */
    public const PREFIJO_SERIE_INTERNA = '0001-';

    /**
     * N° de comprobante correlativo simple por tipo (dato sin emisión fiscal — research.md §5).
     *
     * Toma el máximo de la serie en vez de contar filas: contar rompía de dos formas — al importar
     * el histórico el contador saltaba tantas posiciones como ventas importadas, y al borrar una
     * venta el número siguiente se repetía. El filtro por prefijo es imprescindible porque conviven
     * en la columna los números fiscales reales (`0009-…` de ARCA, `0005-…` del sistema viejo), que
     * ordenan por encima de la serie interna y darían un máximo equivocado.
     */
    public static function siguienteNroComprobante(string $tipoComprobante): string
    {
        $ultimo = static::withTrashed()
            ->where('tipo_comprobante', $tipoComprobante)
            ->where('nro_comprobante', 'like', self::PREFIJO_SERIE_INTERNA.'%')
            ->max('nro_comprobante');

        $n = $ultimo === null
            ? 1
            : (int) substr($ultimo, strlen(self::PREFIJO_SERIE_INTERNA)) + 1;

        return self::PREFIJO_SERIE_INTERNA.str_pad((string) $n, 8, '0', STR_PAD_LEFT);
    }

    /**
     * N° que le corresponde a esta venta si pasa a `$tipoNuevo`. La serie interna es correlativa POR
     * LETRA y (tipo, número) es único: al cambiar la letra conservando el número, la venta chocaba
     * con otra de la letra nueva y el guardado devolvía un 500 (14/12/2026). Por eso toma el
     * siguiente de la serie nueva. Un número ajeno a la serie interna (histórico) se conserva,
     * salvo que ya esté ocupado en la letra nueva.
     */
    public function nroComprobanteParaTipo(string $tipoNuevo): ?string
    {
        $actual = $this->nro_comprobante;

        if ($actual === null || $tipoNuevo === $this->tipo_comprobante) {
            return $actual;
        }

        $cambia = str_starts_with($actual, self::PREFIJO_SERIE_INTERNA)
            || static::withTrashed()->where('tipo_comprobante', $tipoNuevo)->where('nro_comprobante', $actual)->exists();

        return $cambia ? static::siguienteNroComprobante($tipoNuevo) : $actual;
    }
}
