<?php

namespace App\Enums\Whatsapp;

/**
 * Spec 117 — estado de un mensaje de WhatsApp.
 *
 * Salientes: aceptado(1) → enviado(2) → entregado(3) → leido(4); `fallido` es terminal y sólo se
 * aplica antes de la entrega. Meta no garantiza el orden de los eventos, así que un evento de rango
 * menor o igual al actual se ignora (ver `WhatsappMensaje::aplicarEstado`). Entrantes: `recibido`.
 */
enum EstadoMensaje: string
{
    case Aceptado = 'aceptado';
    case Enviado = 'enviado';
    case Entregado = 'entregado';
    case Leido = 'leido';
    case Fallido = 'fallido';
    case Recibido = 'recibido';

    public function rango(): int
    {
        return match ($this) {
            self::Aceptado => 1,
            self::Enviado => 2,
            self::Entregado => 3,
            self::Leido => 4,
            self::Fallido => 5,
            self::Recibido => 0,
        };
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Aceptado => 'Enviado — esperando confirmación de entrega',
            self::Enviado => 'Enviado',
            self::Entregado => 'Entregado',
            self::Leido => 'Leído',
            self::Fallido => 'Falló',
            self::Recibido => 'Recibido',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Aceptado => 'light text-dark border',
            self::Enviado => 'info',
            self::Entregado => 'primary',
            self::Leido => 'success',
            self::Fallido => 'danger',
            self::Recibido => 'secondary',
        };
    }

    /** Estado al que lleva un `status` del webhook de Meta, o null si no se reconoce. */
    public static function desdeMeta(string $status): ?self
    {
        return match ($status) {
            'sent' => self::Enviado,
            'delivered' => self::Entregado,
            'read' => self::Leido,
            'failed' => self::Fallido,
            default => null,
        };
    }
}
