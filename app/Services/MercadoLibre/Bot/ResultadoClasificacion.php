<?php

namespace App\Services\MercadoLibre\Bot;

/** Respuesta del clasificador por IA (contracts/clasificador-ia.md). */
final class ResultadoClasificacion
{
    public function __construct(
        public readonly ?string $caso,
        public readonly ?float $confianza,
        public readonly string $motivo,
        public readonly float $costoUsd,
        public readonly string $modelo,
        public readonly ?string $error = null,
    ) {}
}
