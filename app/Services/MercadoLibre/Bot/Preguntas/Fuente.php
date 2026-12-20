<?php

namespace App\Services\MercadoLibre\Bot\Preguntas;

/** Un dato real con el que se puede contestar una pregunta (spec 128). */
final class Fuente
{
    public const PUBLICACION = 'publicacion';
    public const PRODUCTO = 'producto';
    public const PARECIDO = 'parecido';
    /** La descripción de otro producto publicado: pista para el vendedor, nunca respuesta al comprador. */
    public const PARECIDO_DESCRIPCION = 'parecido_descripcion';
    public const SIN_PUBLICAR = 'sin_publicar';
    public const ANTERIOR = 'anterior';

    public function __construct(
        public readonly string $tipo,
        public readonly string $titulo, // cómo se la nombra en pantalla
        public readonly string $contenido, // lo que lee la IA: sin cantidades de stock ni datos internos
        public readonly ?string $detalle = null, // lo que ve el vendedor, si no es la cita
        public readonly ?bool $hayStock = null,
        public readonly ?string $url = null,
    ) {}
}
