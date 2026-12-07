<?php

namespace App\Enums\Whatsapp;

/** Spec 117 — estado de la integración con WhatsApp. */
enum EstadoConexionWhatsapp: string
{
    case NoConfigurada = 'no_configurada';
    case Conectada = 'conectada';
    case Caida = 'caida';

    public function etiqueta(): string
    {
        return match ($this) {
            self::NoConfigurada => 'No configurada',
            self::Conectada => 'Conectada',
            self::Caida => 'Caída',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::NoConfigurada => 'secondary',
            self::Conectada => 'success',
            self::Caida => 'danger',
        };
    }
}
