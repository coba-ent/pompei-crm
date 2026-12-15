<?php

namespace App\Services\MercadoLibre\Bot;

use InvalidArgumentException;

/**
 * Catálogo de casos del bot (spec 125, FR-001), leído de config/bot_mensajeria.php.
 * Valida al cargar que los modos y variantes existan y que ningún texto tenga
 * teléfonos, mails ni links (Mercado Libre los borra — estudio §3.1).
 */
class CatalogoCasos
{
    private const MODOS = ['automatico', 'sugerencia', 'persona'];

    private const REQUIERE = ['envio_conocido', 'botiquin'];

    /** @var array<string, array> */
    private array $casos;

    public function __construct(?array $casos = null)
    {
        $this->casos = $casos ?? (array) config('bot_mensajeria.casos', []);
        $this->validar();
    }

    /** @return array<string, array> */
    public function todos(): array
    {
        return $this->casos;
    }

    public function existe(string $codigo): bool
    {
        return isset($this->casos[$codigo]);
    }

    public function caso(string $codigo): array
    {
        return $this->casos[$codigo] ?? throw new InvalidArgumentException("Caso inexistente: {$codigo}");
    }

    public function modo(string $codigo): string
    {
        return $this->caso($codigo)['modo'];
    }

    public function esAltoRiesgo(string $codigo): bool
    {
        return (bool) ($this->casos[$codigo]['alto_riesgo'] ?? false);
    }

    /** Casos que el bot contesta o sugiere (los que cuentan para el puntaje). @return list<string> */
    public function casosAtendibles(): array
    {
        return array_keys(array_filter($this->casos, fn ($c) => $c['modo'] !== 'persona'));
    }

    /** @return list<string> */
    public function casosAltoRiesgo(): array
    {
        return array_keys(array_filter($this->casos, fn ($c) => (bool) ($c['alto_riesgo'] ?? false)));
    }

    /**
     * Texto a mandar según el contexto, o null si el contexto no tiene variante
     * definida (envío desconocido en entrega, instalación de algo que no es botiquín).
     */
    public function texto(string $codigo, ContextoTanda $contexto, Tanda $tanda): ?string
    {
        $caso = $this->caso($codigo);
        $textos = $caso['textos'] ?? [];

        if (($caso['requiere'] ?? null) === 'botiquin' && $contexto->botiquin !== true) {
            return null;
        }

        if (($caso['requiere'] ?? null) === 'envio_conocido') {
            return $contexto->envio !== null ? ($textos[$contexto->envio] ?? null) : null;
        }

        $texto = $textos['default'] ?? null;

        if ($texto !== null && isset($textos['agregado_sin_foto']) && ! $contexto->hayFoto($tanda)) {
            $texto .= ' '.$textos['agregado_sin_foto'];
        }

        return $texto;
    }

    private function validar(): void
    {
        if ($this->casos === []) {
            throw new InvalidArgumentException('El catálogo de casos del bot está vacío (config bot_mensajeria.casos).');
        }

        foreach ($this->casos as $codigo => $caso) {
            if (! in_array($caso['modo'] ?? null, self::MODOS, true)) {
                throw new InvalidArgumentException("Caso {$codigo}: modo inválido.");
            }
            if (isset($caso['requiere']) && ! in_array($caso['requiere'], self::REQUIERE, true)) {
                throw new InvalidArgumentException("Caso {$codigo}: 'requiere' inválido.");
            }
            if ($caso['modo'] !== 'persona' && empty($caso['textos'])) {
                throw new InvalidArgumentException("Caso {$codigo}: falta el texto.");
            }
            if (($caso['requiere'] ?? null) === 'envio_conocido'
                && array_diff(array_keys($caso['textos']), ['cadeteria', 'mercado_envios']) !== []) {
                throw new InvalidArgumentException("Caso {$codigo}: las variantes de envío son 'cadeteria' y 'mercado_envios'.");
            }
            foreach ($caso['textos'] ?? [] as $variante => $texto) {
                if (self::tieneContacto((string) $texto)) {
                    throw new InvalidArgumentException("Caso {$codigo} ({$variante}): el texto no puede tener teléfonos, mails ni links.");
                }
            }
        }
    }

    public static function tieneContacto(string $texto): bool
    {
        return (bool) preg_match('/https?:\/\/|www\.|\.com\b|[\w.+-]+@[\w-]+\.\w+|(\d[\s.\-()]*){8,}/iu', $texto);
    }
}
