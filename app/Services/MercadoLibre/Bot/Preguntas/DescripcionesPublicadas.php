<?php

namespace App\Services\MercadoLibre\Bot\Preguntas;

use App\Services\MercadoLibre\ClienteMercadoLibre;
use Illuminate\Support\Facades\Cache;

/**
 * La parte propia de la descripción de otra publicación, sin el texto institucional que se repite en todas.
 * Se guarda en caché para no pedirle lo mismo a Mercado Libre en cada pregunta. Sólo lecturas.
 */
class DescripcionesPublicadas
{
    /** @var array<string, string>|null en el examen: las descripciones ya bajadas, sin salir a la red */
    private ?array $fijas = null;

    private float $gastado = 0.0;

    public function __construct(private readonly ClienteMercadoLibre $cliente) {}

    /** @param array<string, string> $porPublicacion */
    public function fijar(array $porPublicacion): void
    {
        $this->fijas = $porPublicacion;
    }

    public function de(string $itemId): string
    {
        if ($this->fijas !== null) {
            return self::parteUtil($this->fijas[$itemId] ?? '');
        }

        $clave = "bot_ml_descripcion:{$itemId}";

        if (($guardada = Cache::get($clave)) !== null) {
            return (string) $guardada;
        }

        // Es un dato extra: si Mercado Libre está lento, se contesta sin él.
        if ($this->gastado > (float) config('bot_mensajeria.preguntas.descripciones.segundos_max', 8)) {
            return '';
        }

        $inicio = microtime(true);
        $r = $this->cliente->obtener('bot_publicacion_descripcion', "/items/{$itemId}/description");
        $this->gastado += microtime(true) - $inicio;
        $texto = $r->fallo() ? '' : self::parteUtil((string) ($r->datos['plain_text'] ?? ''));
        Cache::put($clave, $texto, now()->addHours($r->fallo() ? 1 : 24));

        return $texto;
    }

    /** Corta donde empieza lo institucional (dirección, envíos, preguntas frecuentes). */
    public static function parteUtil(string $descripcion): string
    {
        $cortes = (array) config('bot_mensajeria.preguntas.descripciones.cortes', []);
        $texto = $cortes === [] ? $descripcion : (string) preg_split('/'.implode('|', $cortes).'/iu', $descripcion, 2)[0];

        return trim(mb_substr(trim((string) preg_replace('/\s+/u', ' ', $texto)), 0, (int) config('bot_mensajeria.preguntas.descripciones.max_caracteres', 600)));
    }
}
