<?php

namespace App\Enums\Seguimientos;

/** Spec 118 — qué se le manda al cliente. */
enum TipoSeguimiento: string
{
    case Presupuesto = 'presupuesto';
    case Recambio = 'recambio';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Presupuesto => 'Seguimiento de presupuesto',
            self::Recambio => 'Recordatorio de recambio',
        };
    }
}
