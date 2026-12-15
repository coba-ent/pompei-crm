<?php

namespace App\Services\MercadoLibre\Bot;

/**
 * Mensajes consecutivos del comprador sin respuesta de Pompei en el medio
 * (spec 125, Clarifications: separados por menos de `tanda_minutos`). Es la
 * unidad sobre la que el bot decide una sola vez.
 */
final class Tanda
{
    /** @param list<MensajeTanda> $mensajes */
    public function __construct(public readonly array $mensajes) {}

    /** @param list<string> $textos */
    public static function deTextos(array $textos, bool $foto = false): self
    {
        $mensajes = array_map(fn (string $t) => new MensajeTanda('comprador', $t), array_values($textos));
        if ($foto) {
            $mensajes[] = new MensajeTanda('comprador', '', true);
        }

        return new self($mensajes);
    }

    public function texto(): string
    {
        return trim(implode("\n", array_filter(array_map(fn (MensajeTanda $m) => trim($m->texto), $this->mensajes))));
    }

    public function tieneAdjunto(): bool
    {
        foreach ($this->mensajes as $m) {
            if ($m->adjunto) {
                return true;
            }
        }

        return false;
    }

    public function soloAdjuntos(): bool
    {
        return $this->texto() === '' && $this->tieneAdjunto();
    }

    public function inicio(): ?\Carbon\CarbonImmutable
    {
        return $this->mensajes[0]->fecha ?? null;
    }
}
