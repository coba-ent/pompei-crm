<?php

namespace App\Services\MercadoLibre\Bot;

use Carbon\CarbonImmutable;

/** Un mensaje de una conversación tal como lo ve el bot (spec 125). */
final class MensajeTanda
{
    public function __construct(
        public readonly string $de, // 'comprador' | 'negocio'
        public readonly string $texto,
        public readonly bool $adjunto = false,
        public readonly ?CarbonImmutable $fecha = null,
    ) {}

    public function esDelComprador(): bool
    {
        return $this->de === 'comprador';
    }

    public function tieneTexto(): bool
    {
        return trim($this->texto) !== '';
    }
}
