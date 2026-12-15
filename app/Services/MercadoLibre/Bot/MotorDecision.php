<?php

namespace App\Services\MercadoLibre\Bot;

use RuntimeException;

/**
 * Cerebro del bot (spec 125, FR-002…FR-005): reglas de seguridad → IA que
 * clasifica → umbral de confianza → texto fijo del catálogo según el contexto.
 * No envía nada ni escribe datos: devuelve una Decision.
 */
class MotorDecision
{
    public function __construct(
        private readonly CatalogoCasos $catalogo,
        private readonly ReglasSeguridad $reglas,
        private readonly ClasificadorIa $clasificador,
    ) {}

    public static function verificarConfiguracion(): void
    {
        if (trim((string) config('bot_mensajeria.ia.api_key')) === '') {
            throw new RuntimeException('Falta la clave de la IA (OPENROUTER_API_KEY en el .env).');
        }
    }

    public function catalogo(): CatalogoCasos
    {
        return $this->catalogo;
    }

    public function decidir(Tanda $tanda, ContextoTanda $contexto, ?string $modelo = null): Decision
    {
        if ($decision = $this->reglas->evaluar($tanda, $contexto)) {
            return $decision;
        }

        self::verificarConfiguracion();

        $r = $this->clasificador->clasificar($tanda, $contexto, $this->catalogo, $modelo);
        $base = ['confianza' => $r->confianza, 'costoUsd' => $r->costoUsd, 'modelo' => $r->modelo];

        if ($r->error !== null) {
            return new Decision(Decision::PERSONA, 'error de la IA', ...$base, error: $r->error);
        }

        $motivoIa = "IA: {$r->caso} ({$r->confianza})".($r->motivo !== '' ? " — {$r->motivo}" : '');

        if ($r->caso === 'otro') {
            return new Decision(Decision::PERSONA, $motivoIa, ...$base, casoDetectado: 'otro');
        }

        // El umbral depende del modo del caso: lo automático exige más confianza que lo
        // que sólo se sugiere (una persona lo revisa); los casos de persona no lo usan.
        $modoCaso = $this->catalogo->modo($r->caso);
        $umbral = $modoCaso === 'sugerencia'
            ? (float) config('bot_mensajeria.ia.umbral_sugerencia', 0.7)
            : (float) config('bot_mensajeria.ia.umbral_confianza', 0.8);
        if ($modoCaso !== 'persona' && $r->confianza < $umbral) {
            return new Decision(Decision::PERSONA, "{$motivoIa} — confianza menor a {$umbral}", ...$base, casoDetectado: $r->caso);
        }

        if (in_array($r->caso, $contexto->atendidos, true)) {
            return new Decision(Decision::NO_INTERVIENE, "{$motivoIa} — el caso ya se atendió en esta conversación", ...$base, casoDetectado: $r->caso);
        }

        $modo = $this->catalogo->modo($r->caso);

        if ($modo === 'persona') {
            return new Decision(Decision::PERSONA, $motivoIa, ...$base, casoDetectado: $r->caso,
                deriva: $this->catalogo->esAltoRiesgo($r->caso));
        }

        $texto = $this->catalogo->texto($r->caso, $contexto, $tanda);
        if ($texto === null) {
            return new Decision(Decision::PERSONA, "{$motivoIa} — sin texto para este contexto", ...$base, casoDetectado: $r->caso,
                faltaContexto: true);
        }

        return new Decision($modo, $motivoIa, ...$base, casoDetectado: $r->caso, texto: $texto,
            accion: $this->catalogo->caso($r->caso)['accion'] ?? null);
    }
}
