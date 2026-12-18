<?php

namespace App\Models\Integraciones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Entrada individual dentro de una conversación de Mensajería (spec 032,
 * data-model.md § `ml_mensajes`). `ml_id` es la clave natural de Mercado
 * Libre usada para idempotencia del webhook (FR-004).
 */
class MercadoLibreMensaje extends Model
{
    protected $table = 'ml_mensajes';

    protected $fillable = [
        'ml_conversacion_id', 'ml_id', 'origen', 'texto', 'adjuntos', 'enviado_en', 'automatica',
    ];

    protected $casts = [
        'enviado_en' => 'datetime',
        'automatica' => 'boolean', // la mandó el bot fuera de horario (spec 131)
        'adjuntos' => 'array', // [{id, nombre, tipo, tamano, peligroso}] (spec 127); el archivo está en ML
    ];

    private const IMAGENES = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];

    /** imagen y pdf se ven en pantalla; archivo se descarga; bloqueado no se abre (FR-025, FR-027). */
    public static function claseAdjunto(array $adjunto): string
    {
        $tipo = strtolower((string) ($adjunto['tipo'] ?? ''));

        return match (true) {
            ! empty($adjunto['peligroso']) => 'bloqueado',
            in_array($tipo, self::IMAGENES, true) => 'imagen',
            $tipo === 'application/pdf' => 'pdf',
            default => 'archivo',
        };
    }

    /** @return list<array{nombre: string, clase: string, url: string}> */
    public function archivosParaPantalla(): array
    {
        $adjuntos = array_values((array) $this->adjuntos);

        return array_map(fn (array $a, int $i) => [
            'nombre' => (string) ($a['nombre'] ?? 'archivo'),
            'clase' => self::claseAdjunto($a),
            'url' => route('mensajeria.mensajes.adjunto', [$this->id, $i], false),
        ], $adjuntos, array_keys($adjuntos));
    }

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(MercadoLibreConversacion::class, 'ml_conversacion_id');
    }

    public function respuestaExitosa(): HasOne
    {
        return $this->hasOne(MercadoLibreRespuestaEnviada::class, 'ml_mensaje_id')->where('resultado', 'exito');
    }
}
