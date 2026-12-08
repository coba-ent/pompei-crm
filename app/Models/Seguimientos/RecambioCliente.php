<?php

namespace App\Models\Seguimientos;

use App\Models\Cliente;
use App\Models\Venta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Spec 118 — un cliente en la lista de recambio de un producto (por compra o agregado a mano). */
class RecambioCliente extends Model
{
    public const ORIGEN_COMPRA = 'compra';

    public const ORIGEN_MANUAL = 'manual';

    protected $table = 'recambio_clientes';

    protected $fillable = [
        'producto_recambio_id', 'cliente_id', 'origen', 'ultima_compra_en', 'ultima_venta_id', 'proxima_fecha',
        'telefono', 'excluido', 'excluido_en', 'vencido_pendiente',
    ];

    protected $casts = [
        'ultima_compra_en' => 'date',
        'proxima_fecha' => 'date',
        'excluido' => 'boolean',
        'excluido_en' => 'datetime',
        'vencido_pendiente' => 'boolean',
    ];

    public function productoRecambio(): BelongsTo
    {
        return $this->belongsTo(ProductoRecambio::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function ultimaVenta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'ultima_venta_id')->withTrashed();
    }
}
