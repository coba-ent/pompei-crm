<?php

namespace App\Services\MercadoLibre\Bot;

/** Resultado del motor para una tanda (spec 125, data-model). Nunca se ejecuta: se describe. */
final class Decision
{
    public const AUTOMATICO = 'automatico';
    public const SUGERENCIA = 'sugerencia';
    public const PERSONA = 'persona';
    public const NO_CONTESTA = 'no_contesta';
    public const ESPERAR = 'esperar';
    public const NO_INTERVIENE = 'no_interviene';

    public function __construct(
        public readonly string $modo,
        public readonly string $motivo,
        public readonly ?string $casoDetectado = null,
        public readonly ?string $texto = null,
        public readonly ?string $accion = null,
        public readonly ?float $confianza = null,
        public readonly float $costoUsd = 0.0,
        public readonly ?string $error = null,
        public readonly ?string $modelo = null,
        public readonly bool $faltaContexto = false,
        public readonly bool $deriva = false, // marca la conversación como derivada a persona
    ) {}

    /** El bot contestaría o sugeriría este caso. */
    public function atiende(): bool
    {
        return in_array($this->modo, [self::AUTOMATICO, self::SUGERENCIA], true);
    }

    public function toArray(): array
    {
        return [
            'modo' => $this->modo, 'motivo' => $this->motivo, 'caso_detectado' => $this->casoDetectado,
            'texto' => $this->texto, 'accion' => $this->accion, 'confianza' => $this->confianza,
            'costo_usd' => $this->costoUsd, 'error' => $this->error, 'modelo' => $this->modelo,
            'falta_contexto' => $this->faltaContexto,
        ];
    }
}
