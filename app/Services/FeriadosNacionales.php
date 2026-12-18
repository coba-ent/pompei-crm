<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Feriados nacionales desde la API pública ArgentinaDatos, cacheados un día (spec 123). Los usa la
 * Agenda para ofrecer "Cargar feriados nacionales" y el bot de ML para saber si se está fuera del
 * horario de atención (spec 131).
 */
class FeriadosNacionales
{
    private const FUENTE = 'https://api.argentinadatos.com/v1/feriados/';

    /** Los puentes turísticos no cuentan como feriado para el horario de atención. */
    private const TIPOS_FERIADO = ['inamovible', 'trasladable'];

    /**
     * @return list<array{fecha: string, nombre: string, tipo: string}>
     *
     * @throws RuntimeException si la fuente no responde bien
     */
    public function delAnio(int $anio): array
    {
        try {
            return Cache::remember('feriados_ar_'.$anio, now()->addDay(), function () use ($anio) {
                $resp = Http::timeout(10)->connectTimeout(5)->acceptJson()->get(self::FUENTE.$anio);
                if (! $resp->successful() || ! is_array($resp->json())) {
                    throw new RuntimeException('respuesta inválida');
                }

                return collect($resp->json())
                    ->filter(fn ($f) => is_array($f) && ! empty($f['fecha']) && ! empty($f['nombre']))
                    ->map(fn ($f) => ['fecha' => substr((string) $f['fecha'], 0, 10), 'nombre' => (string) $f['nombre'], 'tipo' => (string) ($f['tipo'] ?? '')])
                    ->values()->all();
            });
        } catch (Throwable $e) {
            Cache::forget('feriados_ar_'.$anio);

            throw new RuntimeException('No se pudo obtener la lista de feriados.', 0, $e);
        }
    }

    /**
     * ¿Es feriado nacional (inamovible o trasladable)? Si la fuente no responde, el día cuenta como
     * normal, y la falla se recuerda una hora para no consultarla en cada pregunta.
     */
    public function esFeriado(CarbonInterface $dia): bool
    {
        $anio = (int) $dia->year;
        $marcaFalla = 'feriados_ar_falla_'.$anio;

        if (Cache::has($marcaFalla)) {
            return false;
        }

        try {
            $lista = $this->delAnio($anio);
        } catch (RuntimeException) {
            Cache::put($marcaFalla, true, now()->addHour());

            return false;
        }

        $fecha = $dia->toDateString();

        return collect($lista)->contains(fn ($f) => $f['fecha'] === $fecha && in_array($f['tipo'], self::TIPOS_FERIADO, true));
    }
}
