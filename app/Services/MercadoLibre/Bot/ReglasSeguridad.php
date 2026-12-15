<?php

namespace App\Services\MercadoLibre\Bot;

use Illuminate\Support\Str;

/**
 * Reglas fijas que se aplican ANTES de consultar a la IA (spec 125, FR-003,
 * research R1). Devuelven una Decision cuando deciden, o null para seguir.
 */
class ReglasSeguridad
{
    /** @var list<string> */
    private array $riesgo;

    /** @var list<string> */
    private array $cierre;

    public function __construct(?array $riesgo = null, ?array $cierre = null)
    {
        $this->riesgo = array_map([self::class, 'normalizar'], $riesgo ?? (array) config('bot_mensajeria.reglas.riesgo', []));
        $cierre = array_map([self::class, 'normalizar'], $cierre ?? (array) config('bot_mensajeria.reglas.cierre', []));
        usort($cierre, fn ($a, $b) => strlen($b) <=> strlen($a)); // las frases largas primero
        $this->cierre = $cierre;
    }

    public function evaluar(Tanda $tanda, ContextoTanda $contexto): ?Decision
    {
        if ($contexto->derivada) {
            return new Decision(Decision::NO_INTERVIENE, 'regla: la conversación ya se pasó a una persona');
        }

        if ($contexto->humanoReciente) {
            return new Decision(Decision::NO_INTERVIENE, 'regla: una persona contestó en las últimas '.config('bot_mensajeria.ventana_humano_horas', 24).' h');
        }

        if ($tanda->soloAdjuntos()) {
            return new Decision(Decision::ESPERAR, 'regla: sólo adjuntos, se espera el texto');
        }

        if ($palabra = $this->palabraDeRiesgo($tanda->texto())) {
            return new Decision(Decision::PERSONA, "regla: riesgo ('{$palabra}')", deriva: true);
        }

        if ($this->esCierre($tanda->texto())) {
            return new Decision(Decision::NO_CONTESTA, 'regla: mensaje de cierre');
        }

        return null;
    }

    public function palabraDeRiesgo(string $texto): ?string
    {
        $t = ' '.self::normalizar($texto).' ';
        foreach ($this->riesgo as $palabra) {
            if ($palabra !== '' && str_contains($t, $palabra)) {
                return $palabra;
            }
        }

        return null;
    }

    public function esCierre(string $texto): bool
    {
        if (str_contains($texto, '?')) {
            return false;
        }

        $t = ' '.self::normalizar($texto).' ';
        foreach ($this->cierre as $frase) {
            $t = preg_replace('/(?<=\s)'.preg_quote($frase, '/').'(?=\s)/u', ' ', $t);
        }

        return trim($t) === '';
    }

    /** minúsculas, sin tildes, sin signos ni emojis, espacios simples. */
    public static function normalizar(string $texto): string
    {
        $t = Str::lower(Str::ascii($texto));
        $t = preg_replace('/[^a-z0-9\s]+/u', ' ', $t);

        return trim(preg_replace('/\s+/', ' ', $t));
    }
}
