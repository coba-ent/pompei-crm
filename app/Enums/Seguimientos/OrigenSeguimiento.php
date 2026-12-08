<?php

namespace App\Enums\Seguimientos;

/** Spec 118 — quién o qué programó el seguimiento. */
enum OrigenSeguimiento: string
{
    case Boton = 'boton';
    case Regla = 'regla';
    case Compra = 'compra';
    case Manual = 'manual';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Boton => 'Botón',
            self::Regla => 'Regla',
            self::Compra => 'Compra',
            self::Manual => 'Manual',
        };
    }
}
