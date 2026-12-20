<?php

namespace App\Services\MercadoLibre\Bot\Preguntas;

use App\Services\MercadoLibre\Bot\CatalogoCasos;
use App\Services\MercadoLibre\Bot\ReglasSeguridad;

/**
 * Revisa lo que redactó la IA antes de que llegue a la pantalla (spec 128, FR-008). No depende de la IA:
 * las citas y los números tienen que estar en las fuentes. Ante la duda, no hay texto propuesto.
 */
class ComprobadorRespuesta
{
    private const SOBRE_HOY = ['stock', 'precio', 'ingreso'];

    private const DICE_QUE_NO_HAY = '/\b(sin stock|no hay|no (lo |la |los |las )?tenemos|no nos queda|agotad|no contamos|no esta disponible|no disponible)/';

    private const MAX_FUENTES = 5;

    /**
     * @param  array<string, mixed>  $propuesta  ya validada en su forma por RedactorRespuestas
     * @param  list<Fuente>  $fuentes  en el mismo orden en que se numeraron
     * @param  list<string>  $delComprador  lo que escribió: puede repetir sus números
     * @param  array{costoUsd?: float, modelo?: string}  $datos
     */
    public function revisar(array $propuesta, array $fuentes, array $delComprador, array $datos = []): ResultadoPregunta
    {
        $datos += ['confianza' => (float) $propuesta['confianza'], 'sobre' => (string) ($propuesta['sobre'] ?? 'otro')];
        [$citadas, $comprobadas] = $this->citas((array) ($propuesta['citas'] ?? []), $fuentes);

        if ($propuesta['resultado'] === ResultadoPregunta::NADA || $comprobadas === []) {
            return new ResultadoPregunta(ResultadoPregunta::NADA, $propuesta['resultado'] === ResultadoPregunta::NADA
                ? 'no encontró nada' : 'ninguna cita está en las fuentes', ...$datos);
        }

        if ($propuesta['resultado'] === ResultadoPregunta::DATO_UTIL) {
            return new ResultadoPregunta(ResultadoPregunta::DATO_UTIL, 'no alcanza para contestar', null, $comprobadas, ...$datos);
        }

        $cuerpo = trim((string) $propuesta['respuesta']);
        $texto = config('bot_mensajeria.preguntas.saludo').$cuerpo.config('bot_mensajeria.preguntas.cierre');
        $falla = $this->falla($cuerpo, $texto, $datos, $citadas, $delComprador);

        return $falla === null
            ? new ResultadoPregunta(ResultadoPregunta::RESPONDE, 'encontrada', $texto, $comprobadas, ...$datos)
            : new ResultadoPregunta(ResultadoPregunta::DATO_UTIL, 'texto descartado: '.$falla, null, $comprobadas, ...$datos);
    }

    /** @param list<Fuente> $citadas */
    private function falla(string $cuerpo, string $texto, array $datos, array $citadas, array $delComprador): ?string
    {
        $normal = ReglasSeguridad::normalizar($cuerpo);
        $tipos = array_unique(array_map(fn (Fuente $f) => $f->tipo, $citadas));
        $conStock = array_filter($citadas, fn (Fuente $f) => $f->hayStock !== null);
        $prohibida = collect((array) config('bot_mensajeria.preguntas.frases_prohibidas', []))->first(fn ($f) => str_contains($normal, $f));

        return match (true) {
            $cuerpo === '' => 'vino vacío',
            $datos['confianza'] < (float) config('bot_mensajeria.preguntas.umbral', 0.7) => 'confianza baja',
            mb_strlen($texto) > (int) config('bot_mensajeria.preguntas.max_caracteres', 500) => 'demasiado largo',
            CatalogoCasos::tieneContacto($this->sinPrecios($cuerpo)) => 'tiene un dato de contacto',
            $prohibida !== null => "promete algo ('{$prohibida}')",
            in_array(Fuente::SIN_PUBLICAR, $tipos, true) => 'usa un producto sin publicar',
            in_array(Fuente::PARECIDO_DESCRIPCION, $tipos, true) => 'usa la descripción de otro producto',
            in_array($datos['sobre'], self::SOBRE_HOY, true) && $tipos === [Fuente::ANTERIOR] => 'stock o precio de una respuesta vieja',
            $this->numeroSinRespaldo($cuerpo, $citadas, $delComprador) => 'un número no está en las fuentes',
            // En el examen, la mitad de estas medidas contradecía otra respuesta de Pompei: el vendedor ve la vieja y decide.
            $this->numeroSinRespaldo($cuerpo, array_filter($citadas, fn (Fuente $f) => $f->tipo !== Fuente::ANTERIOR), $delComprador) => 'el número sale sólo de una respuesta vieja',
            ($datos['sobre'] === 'stock' || in_array(Fuente::PARECIDO, $tipos, true)) && $conStock !== []
                && ! array_filter($conStock, fn (Fuente $f) => $f->hayStock) && ! preg_match(self::DICE_QUE_NO_HAY, $normal) => 'no aclara que no hay stock',
            default => null,
        };
    }

    /** @return array{0: list<Fuente>, 1: list<array{tipo: string, titulo: string, dato: string, url: ?string}>} */
    private function citas(array $citas, array $fuentes): array
    {
        $porFuente = [];

        foreach ($citas as $cita) {
            $n = (int) ltrim(is_array($cita) && is_scalar($cita['fuente'] ?? null) ? (string) $cita['fuente'] : '', '[Ff') - 1;
            $texto = is_array($cita) && is_string($cita['texto'] ?? null) ? trim($cita['texto']) : '';
            $buscado = ReglasSeguridad::normalizar($texto);

            if (isset($fuentes[$n]) && $buscado !== ''
                && str_contains(' '.ReglasSeguridad::normalizar($fuentes[$n]->contenido).' ', " {$buscado} ")) {
                $porFuente[$n][] = $texto;
            }
        }

        $porFuente = array_slice($porFuente, 0, self::MAX_FUENTES, true);
        $citadas = array_values(array_map(fn (int $n) => $fuentes[$n], array_keys($porFuente)));

        return [$citadas, array_values(array_map(fn (int $n) => [
            'tipo' => $fuentes[$n]->tipo,
            'titulo' => $fuentes[$n]->titulo,
            'dato' => $fuentes[$n]->detalle ?? implode(' · ', array_unique($porFuente[$n])),
            'url' => $fuentes[$n]->url,
        ], array_keys($porFuente)))];
    }

    private function numeroSinRespaldo(string $cuerpo, array $citadas, array $delComprador): bool
    {
        $validos = self::numeros(implode("\n", [...array_map(fn (Fuente $f) => $f->contenido, $citadas), ...$delComprador]));

        foreach (self::numerosPorAparicion($cuerpo) as $lecturas) {
            if (array_intersect($lecturas, $validos) === []) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function numeros(string $texto): array
    {
        return array_merge([], ...self::numerosPorAparicion($texto));
    }

    /**
     * Cada número con sus lecturas posibles: "1.200" puede ser mil doscientos o uno con dos décimas.
     *
     * @return list<list<string>>
     */
    private static function numerosPorAparicion(string $texto): array
    {
        preg_match_all('/\d+(?:[.,]\d+)*/', $texto, $m);

        return array_map(function (string $n) {
            $lecturas = [];
            if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $n)) {
                $lecturas[] = (float) str_replace(['.', ','], ['', '.'], $n);
            }
            if (preg_match('/^\d+(?:[.,]\d+)?$/', $n)) {
                $lecturas[] = (float) str_replace(',', '.', $n);
            }

            return array_map(fn ($v) => (string) $v, $lecturas ?: [$n]);
        }, $m[0]);
    }

    /** Un precio largo ("$ 251.672,38") parece un teléfono. */
    private function sinPrecios(string $texto): string
    {
        return preg_replace('/\$\s*\d[\d.,]*/', '$', $texto);
    }
}
