<?php

namespace App\Enums\Seguimientos;

/**
 * Spec 118 — estado propio del seguimiento (data-model.md).
 *
 * `enviando` es el "reclamo" atómico (research R2): sólo quien pasa la fila de `programado` a
 * `enviando` llama a Meta. Lo que pasa después del envío (entregado, leído, falló en Meta,
 * respondido) sale del mensaje asociado: ver `Seguimiento::estadoVisible()`.
 */
enum EstadoSeguimiento: string
{
    case Programado = 'programado';
    case Enviando = 'enviando';
    case Enviado = 'enviado';
    case Cancelado = 'cancelado';
    case Fallido = 'fallido';
    case Omitido = 'omitido';

    /** Estados en los que el seguimiento todavía ocupa su lugar (clave_programado no nula). */
    public function pendiente(): bool
    {
        return $this === self::Programado || $this === self::Enviando;
    }
}
