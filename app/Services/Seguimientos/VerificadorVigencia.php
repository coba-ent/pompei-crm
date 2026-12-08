<?php

namespace App\Services\Seguimientos;

use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Seguimientos\TipoSeguimiento;
use App\Models\Presupuesto;
use App\Models\Seguimientos\RecambioCliente;
use App\Models\Seguimientos\Seguimiento;

/**
 * Spec 118 (FR-003) — ¿el motivo del seguimiento sigue vigente? Se pregunta al programar, al
 * reconciliar y, sobre todo, justo antes de enviar: es la red de seguridad para que nunca salga el
 * seguimiento de un presupuesto que ya pasó a venta, aunque el observer no haya corrido.
 */
class VerificadorVigencia
{
    /** null = vigente; si no, el motivo por el que ya no corresponde enviarlo. */
    public function motivoNoVigente(Seguimiento $seguimiento): ?MotivoSeguimiento
    {
        $cliente = $seguimiento->cliente;
        if (! $cliente) {
            return MotivoSeguimiento::ClienteExcluido;
        }
        if ($cliente->no_enviar_seguimientos) {
            return MotivoSeguimiento::ClienteNoAcepta;
        }

        return match ($seguimiento->tipo) {
            TipoSeguimiento::Presupuesto => self::motivoPresupuesto($seguimiento->presupuesto),
            TipoSeguimiento::Recambio => $this->motivoRecambio($seguimiento),
        };
    }

    /** Por qué un presupuesto ya no admite seguimiento (null = pendiente, sin venta, no eliminado). */
    public static function motivoPresupuesto(?Presupuesto $presupuesto): ?MotivoSeguimiento
    {
        if (! $presupuesto) {
            return MotivoSeguimiento::PresupuestoEliminado;
        }
        if ($presupuesto->venta_id) {
            return MotivoSeguimiento::PresupuestoConvertido;
        }

        return match ($presupuesto->estado) {
            'rechazado' => MotivoSeguimiento::PresupuestoRechazado,
            'aceptado' => MotivoSeguimiento::PresupuestoAceptado,
            default => null,
        };
    }

    private function motivoRecambio(Seguimiento $seguimiento): ?MotivoSeguimiento
    {
        $producto = $seguimiento->productoRecambio;
        if (! $producto || ! $producto->activo) {
            return MotivoSeguimiento::ProductoSinRecambio;
        }

        $integrante = RecambioCliente::query()
            ->where('producto_recambio_id', $producto->id)
            ->where('cliente_id', $seguimiento->cliente_id)
            ->first();
        if (! $integrante || $integrante->excluido) {
            return MotivoSeguimiento::ClienteExcluido;
        }

        // Nacido de una compra cuya venta se eliminó: lo recalcula el reconciliador.
        if ($seguimiento->venta_id && $seguimiento->venta?->trashed()) {
            return MotivoSeguimiento::VentaEliminada;
        }

        return null;
    }
}
