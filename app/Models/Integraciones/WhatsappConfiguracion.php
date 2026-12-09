<?php

namespace App\Models\Integraciones;

use App\Enums\Whatsapp\EstadoConexionWhatsapp;
use App\Models\User;
use App\Services\Whatsapp\ClienteWhatsapp;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Spec 117 — configuración de la integración con WhatsApp (fila única).
 *
 * `app_secret` y `access_token` se guardan cifrados y nunca se serializan (`$hidden`): la interfaz
 * sólo recibe la máscara (`mascara()`). `verify_token` también va cifrado, pero sí se muestra al
 * administrador porque lo tiene que copiar en Meta.
 */
class WhatsappConfiguracion extends Model
{
    protected $table = 'wa_configuracion';

    protected $fillable = [
        'phone_number_id', 'waba_id', 'app_id', 'app_secret', 'access_token', 'version_api',
        'verify_token', 'estado', 'ultimo_error', 'numero_visible', 'nombre_visible', 'estado_nombre',
        'estado_numero', 'calidad', 'limite_mensajeria', 'verificada_en', 'ultimo_webhook_en',
        'plantillas_sincronizadas_en', 'actualizada_por',
    ];

    protected $hidden = ['app_secret', 'access_token', 'verify_token'];

    protected $casts = [
        'app_secret' => 'encrypted',
        'access_token' => 'encrypted',
        'verify_token' => 'encrypted',
        'estado' => EstadoConexionWhatsapp::class,
        'verificada_en' => 'datetime',
        'ultimo_webhook_en' => 'datetime',
        'plantillas_sincronizadas_en' => 'datetime',
    ];

    public static function instancia(): self
    {
        $configuracion = static::query()->find(1);

        if ($configuracion) {
            return $configuracion;
        }

        $configuracion = new static([
            'version_api' => ClienteWhatsapp::VERSION_POR_DEFECTO,
            'verify_token' => self::nuevoVerifyToken(),
            'estado' => EstadoConexionWhatsapp::NoConfigurada,
        ]);
        $configuracion->id = 1;
        $configuracion->save();

        return $configuracion;
    }

    public static function nuevoVerifyToken(): string
    {
        return Str::random(40);
    }

    public function actualizadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actualizada_por');
    }

    /** Tiene lo mínimo para hablar con Meta (no implica que funcione: eso lo dice `estado`). */
    public function configurada(): bool
    {
        return filled($this->phone_number_id) && filled($this->access_token);
    }

    /**
     * Spec 119: lo que reemplaza al switch "WhatsApp" de Funciones Avanzadas. Una vez por request (lo
     * consultan vistas por fila) y sin crear la fila, a diferencia de `instancia()`.
     */
    public static function configuradaEnRequest(): bool
    {
        // Fuera de un request HTTP (worker de colas, comandos) no se memoriza: el proceso vive mucho.
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return (bool) static::query()->find(1)?->configurada();
        }

        $atributos = request()->attributes;
        $llave = 'whatsapp_configurada';

        if (! $atributos->has($llave)) {
            $atributos->set($llave, (bool) static::query()->find(1)?->configurada());
        }

        return (bool) $atributos->get($llave);
    }

    public function conectada(): bool
    {
        return $this->estado === EstadoConexionWhatsapp::Conectada;
    }

    /** `****1234` — nunca el valor completo de un secreto. */
    public function mascara(string $campo): ?string
    {
        $valor = $this->{$campo};

        if (blank($valor)) {
            return null;
        }

        return '****'.substr((string) $valor, -4);
    }

    public function marcarCaida(string $motivo): void
    {
        $this->forceFill([
            'estado' => EstadoConexionWhatsapp::Caida,
            'ultimo_error' => mb_substr($motivo, 0, 1000),
        ])->save();
    }
}
