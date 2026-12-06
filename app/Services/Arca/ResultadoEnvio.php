<?php

namespace App\Services\Arca;

use App\Models\ComprobanteFiscal;

/**
 * Resultado de intentar emitir UNA Venta ante ARCA (spec 109).
 *
 * Value object inmutable: no se persiste. La evidencia durable de un intento son el
 * `ComprobanteFiscal` que crea `EmisorComprobante` (incluidos los rechazos) y su registro en
 * `arca_logs_auditoria` — ver specs/109-envio-masivo-arca-ventas/data-model.md.
 *
 * Lo consumen tanto el envío individual (spec 040) como el masivo, para que ambos caminos no
 * puedan divergir (FR-028).
 */
final class ResultadoEnvio
{
    public const APROBADO = 'aprobado';

    public const RECHAZADO = 'rechazado';

    /** Dejó de ser enviable entre la previsualización y el envío (FR-027) — NO se intentó emitir. */
    public const OMITIDA = 'omitida';

    /** No se llegó a intentar: la tanda se cortó antes por indisponibilidad de ARCA (FR-023). */
    public const NO_ENVIADA = 'no_enviada';

    private function __construct(
        public readonly int $id,
        public readonly string $estado,
        public readonly ?string $cae = null,
        public readonly ?string $caeVencimiento = null,
        public readonly ?string $numero = null,
        public readonly ?string $mensaje = null,
    ) {}

    public static function aprobado(int $id, ?ComprobanteFiscal $comprobante): self
    {
        return new self(
            id: $id,
            estado: self::APROBADO,
            cae: $comprobante?->cae,
            // El cast del modelo puede devolver Carbon o string según cómo se haya hidratado;
            // se normaliza acá para que el JSON del contrato sea siempre una fecha ISO.
            caeVencimiento: $comprobante?->cae_vencimiento
                ? $comprobante->cae_vencimiento->format('Y-m-d')
                : null,
            numero: $comprobante?->numero,
        );
    }

    /**
     * Rechazo de ARCA. `$mensaje` se propaga **literal** (FR-020): es la evidencia de lo que el
     * organismo respondió, y reformularlo o truncarlo le saca al usuario el único dato con el que
     * puede corregir la Venta.
     */
    public static function rechazado(int $id, string $mensaje): self
    {
        return new self(id: $id, estado: self::RECHAZADO, mensaje: $mensaje);
    }

    public static function omitida(int $id, string $motivo): self
    {
        return new self(id: $id, estado: self::OMITIDA, mensaje: $motivo);
    }

    public static function noEnviada(int $id, string $motivo): self
    {
        return new self(id: $id, estado: self::NO_ENVIADA, mensaje: $motivo);
    }

    public function fueAprobado(): bool
    {
        return $this->estado === self::APROBADO;
    }

    /** Serialización del contrato (contracts/envio-masivo-arca-api.md §2). */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'estado' => $this->estado,
            'cae' => $this->cae,
            'cae_vencimiento' => $this->caeVencimiento,
            'numero' => $this->numero,
            'mensaje' => $this->mensaje,
        ];
    }
}
