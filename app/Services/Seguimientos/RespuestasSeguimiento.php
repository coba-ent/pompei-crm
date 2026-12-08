<?php

namespace App\Services\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Models\Cliente;
use App\Models\Integraciones\WhatsappMensaje;
use App\Models\Seguimientos\Seguimiento;
use App\Services\Whatsapp\NormalizadorTelefono;

/**
 * Spec 118 — lo que llega por el webhook y afecta a los seguimientos: respuestas del cliente (R9) y
 * los rechazos de marketing de Meta (131050 baja voluntaria, 131049 tope por persona).
 */
class RespuestasSeguimiento
{
    public const DIAS_RESPUESTA = 7;

    public const ERROR_BAJA_MARKETING = '131050';

    public const ERROR_TOPE_MARKETING = '131049';

    public function __construct(private readonly ProgramadorSeguimientos $programador) {}

    /** Un mensaje entrante: marca como respondido el último seguimiento enviado a ese teléfono. */
    public function entrante(WhatsappMensaje $mensaje): void
    {
        if ($mensaje->direccion !== WhatsappMensaje::ENTRANTE || ! $mensaje->telefono) {
            return;
        }

        $recibido = $mensaje->meta_timestamp ?? $mensaje->created_at ?? now();
        $seguimiento = Seguimiento::query()
            ->where('estado', EstadoSeguimiento::Enviado->value)
            // Meta puede informar el número con o sin el 9: se compara por los últimos 10 dígitos.
            ->where('telefono', 'like', '%'.(NormalizadorTelefono::ultimosDiez($mensaje->telefono) ?? $mensaje->telefono))
            ->where('enviado_en', '<=', $recibido)
            ->where('enviado_en', '>=', $recibido->copy()->subDays(self::DIAS_RESPUESTA))
            ->orderByDesc('enviado_en')
            ->first();

        if ($seguimiento && ! $seguimiento->respondido_en) {
            $seguimiento->forceFill(['respuesta_mensaje_id' => $mensaje->id, 'respondido_en' => $recibido])->save();
        }
    }

    /** Un saliente que Meta informó como fallido: motivos propios para los rechazos de marketing. */
    public function fallido(WhatsappMensaje $mensaje): void
    {
        $seguimiento = Seguimiento::query()->where('wa_mensaje_id', $mensaje->id)->first();
        $codigo = (string) $mensaje->error_codigo;

        if ($seguimiento && in_array($codigo, [self::ERROR_BAJA_MARKETING, self::ERROR_TOPE_MARKETING], true)) {
            $seguimiento->forceFill([
                'motivo' => $codigo === self::ERROR_BAJA_MARKETING ? MotivoSeguimiento::MarketingRechazado : MotivoSeguimiento::LimiteMarketing,
                'motivo_detalle' => $mensaje->error_mensaje,
            ])->save();
        }

        if ($codigo === self::ERROR_BAJA_MARKETING && $mensaje->cliente_id && ($cliente = Cliente::find($mensaje->cliente_id))) {
            $this->marcarNoEnviar($cliente, 'Pidió no recibir promociones por WhatsApp');
        }
    }

    /** "No enviar seguimientos" (FR-008/FR-031b): marca y cancela sus programados. */
    public function marcarNoEnviar(Cliente $cliente, string $motivo, ?int $usuarioId = null): void
    {
        $cliente->forceFill([
            'no_enviar_seguimientos' => true,
            'no_enviar_seguimientos_en' => now(),
            'no_enviar_seguimientos_motivo' => mb_substr($motivo, 0, 100),
        ])->save();

        $this->programador->cancelarTodos(
            Seguimiento::query()->where('cliente_id', $cliente->id),
            MotivoSeguimiento::ClienteNoAcepta,
            $usuarioId,
        );
    }

    public function desmarcarNoEnviar(Cliente $cliente): void
    {
        $cliente->forceFill(['no_enviar_seguimientos' => false, 'no_enviar_seguimientos_en' => null, 'no_enviar_seguimientos_motivo' => null])->save();
    }
}
