<?php

namespace App\Models\Integraciones;

use App\Enums\Whatsapp\EstadoMensaje;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Spec 117 — mensaje de WhatsApp enviado o recibido por el número del negocio.
 *
 * El origen se guarda como `origen_tipo` (string corto) + `origen_id`, no como morph de Eloquent:
 * evita las barras invertidas de los morphs en MySQL y deja que otros módulos sumen tipos.
 */
class WhatsappMensaje extends Model
{
    public const SALIENTE = 'saliente';

    public const ENTRANTE = 'entrante';

    protected $table = 'wa_mensajes';

    protected $fillable = [
        'direccion', 'wamid', 'telefono', 'bsuid', 'nombre_perfil', 'cliente_id', 'origen_tipo',
        'origen_id', 'origen_etiqueta', 'uso', 'plantilla_id', 'tipo', 'cuerpo', 'archivo_nombre',
        'media_id', 'media_mime', 'responde_a_wamid', 'es_prueba', 'usuario_id', 'estado',
        'enviado_en', 'entregado_en', 'leido_en', 'fallido_en', 'meta_timestamp', 'error_codigo',
        'error_mensaje', 'categoria_facturacion', 'facturable',
    ];

    protected $casts = [
        'estado' => EstadoMensaje::class,
        'es_prueba' => 'boolean',
        'facturable' => 'boolean',
        'enviado_en' => 'datetime',
        'entregado_en' => 'datetime',
        'leido_en' => 'datetime',
        'fallido_en' => 'datetime',
        'meta_timestamp' => 'datetime',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(WhatsappPlantilla::class, 'plantilla_id');
    }

    public function scopeSalientes($query)
    {
        return $query->where('direccion', self::SALIENTE);
    }

    public function scopeDelOrigen($query, string $tipo, int $id)
    {
        return $query->where('origen_tipo', $tipo)->where('origen_id', $id);
    }

    /**
     * Aplica un estado informado por Meta. Devuelve si cambió algo.
     *
     * Nunca retrocede: Meta no garantiza el orden de los webhooks y los reintenta, así que un
     * "delivered" que llega después de un "read" se ignora. `fallido` sólo se aplica mientras el
     * mensaje no fue entregado.
     */
    public function aplicarEstado(EstadoMensaje $nuevo, ?Carbon $cuando = null, array $extra = []): bool
    {
        $actual = $this->estado;
        $cuando ??= Carbon::now();

        if ($nuevo === EstadoMensaje::Fallido) {
            if (! in_array($actual, [EstadoMensaje::Aceptado, EstadoMensaje::Enviado], true)) {
                return false;
            }
        } elseif ($actual === EstadoMensaje::Fallido || $nuevo->rango() <= $actual->rango()) {
            return false;
        }

        $columna = match ($nuevo) {
            EstadoMensaje::Enviado => 'enviado_en',
            EstadoMensaje::Entregado => 'entregado_en',
            EstadoMensaje::Leido => 'leido_en',
            EstadoMensaje::Fallido => 'fallido_en',
            default => null,
        };

        $this->estado = $nuevo;
        if ($columna) {
            $this->{$columna} = $cuando;
        }
        // Un "leído" sin "entregado" previo implica la entrega.
        if ($nuevo === EstadoMensaje::Leido && ! $this->entregado_en) {
            $this->entregado_en = $cuando;
        }

        $this->fill($extra);
        $this->save();

        return true;
    }
}
