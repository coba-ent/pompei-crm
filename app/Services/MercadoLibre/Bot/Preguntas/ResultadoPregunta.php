<?php

namespace App\Services\MercadoLibre\Bot\Preguntas;

/** Lo que se encontró para una pregunta, ya comprobado (spec 128, FR-009). */
final class ResultadoPregunta
{
    public const RESPONDE = 'responde';
    public const DATO_UTIL = 'dato_util';
    public const NADA = 'nada';

    /** @param list<array{tipo: string, titulo: string, dato: string, url: ?string}> $fuentes */
    public function __construct(
        public readonly string $resultado,
        public readonly string $motivo,
        public readonly ?string $texto = null,
        public readonly array $fuentes = [],
        public readonly ?float $confianza = null,
        public readonly ?string $sobre = null,
        public readonly float $costoUsd = 0.0,
        public readonly ?string $modelo = null,
        public readonly ?string $error = null,
    ) {}
}
