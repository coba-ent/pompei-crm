<?php

namespace App\Services\Whatsapp;

/** Spec 117 — resultado de una llamada a Meta, ya con el error traducido. */
final class RespuestaWhatsapp
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?int $status = null,
        public readonly array $json = [],
        public readonly ?int $codigoError = null,
        public readonly ?string $mensajeError = null,
        public readonly bool $sinRespuesta = false,
    ) {}

    public static function sinRespuesta(): self
    {
        return new self(false, null, [], null, 'Meta no respondió. No se sabe si el mensaje salió: revisá el historial antes de reintentar.', true);
    }

    public static function error(string $mensaje): self
    {
        return new self(false, null, [], null, $mensaje);
    }

    public function get(string $clave, mixed $porDefecto = null): mixed
    {
        return data_get($this->json, $clave, $porDefecto);
    }
}
