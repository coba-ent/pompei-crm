<?php

namespace App\Services\MercadoLibre\Bot;

/**
 * Lo que el bot sabe además del texto de la tanda (spec 125, data-model):
 * mensajes previos, tipo de envío de la venta, si el producto es botiquín, si
 * hubo foto, si una persona contestó hace poco y qué casos ya atendió el bot.
 */
final class ContextoTanda
{
    /**
     * @param  list<MensajeTanda>  $previos
     * @param  list<string>  $atendidos
     */
    public function __construct(
        public readonly array $previos = [],
        public readonly ?string $envio = null, // 'cadeteria' | 'mercado_envios' | null (desconocido)
        public readonly ?bool $botiquin = null,
        public readonly bool $fotoPrevia = false,
        public readonly bool $humanoReciente = false,
        public readonly array $atendidos = [],
        public readonly bool $derivada = false, // ya se pasó a persona por riesgo / caso de alto riesgo
    ) {}

    public function hayFoto(Tanda $tanda): bool
    {
        return $this->fotoPrevia || $tanda->tieneAdjunto();
    }
}
