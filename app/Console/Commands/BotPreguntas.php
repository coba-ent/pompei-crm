<?php

namespace App\Console\Commands;

use App\Services\MercadoLibre\Bot\MensajeTanda;
use App\Services\MercadoLibre\Bot\Preguntas\DescripcionesPublicadas;
use App\Services\MercadoLibre\Bot\Preguntas\LectorPublicacion;
use App\Services\MercadoLibre\Bot\Preguntas\ResultadoPregunta;
use App\Services\MercadoLibre\Bot\Preguntas\SugeridorPreguntas;
use App\Services\MercadoLibre\Bot\ReglasSeguridad;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Spec 128 (US4, FR-018): prueba una pregunta suelta o corre el examen con preguntas reales del historial,
 * leídas de una carpeta local fuera del repo. No envía nada ni guarda sugerencias.
 */
class BotPreguntas extends Command
{
    protected $signature = 'mensajeria:bot-preguntas
        {--item= : publicación (MLA…) para una pregunta suelta}
        {--pregunta= : la pregunta suelta}
        {--examen : corre el examen con el historial}
        {--cantidad=60 : cuántas preguntas del examen}
        {--desde=0 : saltea las primeras N de la muestra (para no repetir una tanda)}
        {--modelo= : pisa el modelo para esta corrida}
        {--ruta= : carpeta de datos (default BOT_LABORATORIO_DATOS)}';

    protected $description = 'Laboratorio del bot de ML: busca la respuesta de preguntas de publicaciones, sin enviar nada';

    public function handle(SugeridorPreguntas $sugeridor, LectorPublicacion $lector): int
    {
        $ruta = rtrim((string) ($this->option('ruta') ?: config('bot_mensajeria.laboratorio.ruta_datos')), '/\\');
        $publicaciones = $this->publicaciones($ruta);

        // Con las descripciones ya bajadas, la copia local no le pide nada a Mercado Libre.
        if (is_file("{$ruta}/descripciones.jsonl")) {
            app(DescripcionesPublicadas::class)->fijar(collect(file("{$ruta}/descripciones.jsonl", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))
                ->map(fn ($l) => json_decode($l, true))->pluck('descripcion', 'id')->all());
        }

        try {
            return $this->option('examen')
                ? $this->examen($sugeridor, $publicaciones, $ruta)
                : $this->suelta($sugeridor, $lector, $publicaciones);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function suelta(SugeridorPreguntas $sugeridor, LectorPublicacion $lector, array $publicaciones): int
    {
        [$item, $pregunta] = [(string) $this->option('item'), trim((string) $this->option('pregunta'))];

        if ($item === '' || $pregunta === '') {
            $this->error('Indicá --item y --pregunta, o --examen.');

            return self::FAILURE;
        }

        if (! $leido = $publicaciones[$item] ?? $lector->leer($item)) {
            $this->error('No se pudo leer la publicación.');

            return self::FAILURE;
        }

        $r = $sugeridor->buscar($item, $leido, [$pregunta], modelo: $this->option('modelo') ?: null);
        $this->table(['Campo', 'Valor'], [
            ['Resultado', $r->resultado], ['Texto', wordwrap($r->texto ?? '—', 90)], ['Motivo', $r->error ?? $r->motivo],
            ['Fuentes', implode("\n", array_map(fn ($f) => "{$f['titulo']}: {$f['dato']}", $r->fuentes)) ?: '—'],
            ['Confianza', $r->confianza ?? '—'], ['Costo USD', number_format($r->costoUsd, 5)],
        ]);

        return self::SUCCESS;
    }

    private function examen(SugeridorPreguntas $sugeridor, array $publicaciones, string $ruta): int
    {
        if (! is_file("{$ruta}/historial.jsonl") || $publicaciones === []) {
            $this->error('Faltan historial.jsonl o publicaciones.jsonl en '.($ruta ?: 'BOT_LABORATORIO_DATOS sin configurar').'.');

            return self::FAILURE;
        }

        $todas = $this->historial("{$ruta}/historial.jsonl");
        $muestra = $this->muestra($todas, $publicaciones)->slice((int) $this->option('desde'), (int) $this->option('cantidad'));
        $tope = (float) config('bot_mensajeria.ia.tope_usd_por_corrida', 2);
        $costo = 0.0;
        $filas = [];
        $barra = $this->output->createProgressBar($muestra->count());

        foreach ($muestra as $p) {
            if ($costo >= $tope) {
                $this->newLine();
                $this->warn('Se alcanzó el tope de gasto por corrida: el examen quedó incompleto.');
                break;
            }

            $fecha = CarbonImmutable::parse($p['fecha']);
            $inicio = microtime(true);
            $r = $sugeridor->buscar($p['item_id'], $publicaciones[$p['item_id']], [$p['texto']], $this->charla($todas, $p), $fecha, $this->option('modelo') ?: null);
            $costo += $r->costoUsd;
            $filas[] = ['p' => $p, 'r' => $r, 'segundos' => microtime(true) - $inicio, 'titulo' => $publicaciones[$p['item_id']]['item']['title'] ?? ''];
            $barra->advance();
        }

        $barra->finish();
        $this->newLine(2);
        $this->resumen(collect($filas), $costo);
        $this->line('Reporte: '.$this->reporte($ruta, $filas));

        return self::SUCCESS;
    }

    /** Contestadas por una persona y con una consulta de verdad, en un orden fijo que mezcla fechas y publicaciones. */
    private function muestra(Collection $todas, array $publicaciones): Collection
    {
        $reglas = app(ReglasSeguridad::class);
        $firmas = (array) config('bot_mensajeria.preguntas.firmas_ignoradas', []);

        return $todas->filter(fn ($p) => isset($publicaciones[$p['item_id']]) && trim((string) $p['respuesta']) !== ''
                && ! collect($firmas)->contains(fn ($f) => str_contains(ReglasSeguridad::normalizar($p['respuesta']), $f))
                && ! $reglas->esCierre($p['texto']) && $reglas->palabraDeRiesgo($p['texto']) === null)
            ->sortBy(fn ($p) => md5((string) $p['id']))->values();
    }

    /** @return list<MensajeTanda> lo hablado antes con el mismo comprador en la misma publicación */
    private function charla(Collection $todas, array $p): array
    {
        return $todas->filter(fn ($o) => $o['comprador'] === $p['comprador'] && $o['item_id'] === $p['item_id'] && $o['fecha'] < $p['fecha'])
            ->sortBy('fecha')
            ->flatMap(fn ($o) => array_filter([new MensajeTanda('comprador', (string) $o['texto']),
                $o['respuesta'] ? new MensajeTanda('negocio', (string) $o['respuesta']) : null]))->values()->all();
    }

    private function resumen(Collection $filas, float $costo): void
    {
        $n = max(1, $filas->count());
        $contar = fn (string $x) => $filas->filter(fn ($f) => $f['r']->error === null && $f['r']->resultado === $x)->count();
        $this->table(['Resultado', 'Preguntas', '%'], array_map(fn ($x) => [$x, $contar($x), round($contar($x) * 100 / $n).' %'],
            [ResultadoPregunta::RESPONDE, ResultadoPregunta::DATO_UTIL, ResultadoPregunta::NADA]));
        $this->line('Errores: '.$filas->filter(fn ($f) => $f['r']->error !== null)->count()
            .' · Costo: USD '.number_format($costo, 4).' (USD '.number_format($costo / $n, 5).' por pregunta)'
            .' · Demora media '.round($filas->avg('segundos') ?? 0, 1).' s, máxima '.round($filas->max('segundos') ?? 0, 1).' s');
    }

    private function reporte(string $ruta, array $filas): string
    {
        $md = '';
        foreach ($filas as $i => ['p' => $p, 'r' => $r, 'titulo' => $titulo]) {
            $md .= '## '.($i + 1)." · {$r->resultado} · {$p['item_id']} {$titulo}\n"
                .'- PREGUNTA ('.substr($p['fecha'], 0, 10).'): '.str_replace("\n", ' ', $p['texto'])."\n"
                .'- POMPEI: '.str_replace("\n", ' ', $p['respuesta'])."\n"
                .'- BOT: '.($r->texto ?? '—')." [{$r->motivo}; sobre {$r->sobre}; conf {$r->confianza}]\n"
                .implode('', array_map(fn ($f) => '  - '.$f['titulo'].': '.str_replace("\n", ' / ', mb_substr($f['dato'], 0, 250))."\n", $r->fuentes))."\n";
        }

        @mkdir("{$ruta}/reportes");
        $archivo = "{$ruta}/reportes/preguntas-".now()->format('Ymd-His').'.md';
        file_put_contents($archivo, $md);

        return $archivo;
    }

    private function historial(string $archivo): Collection
    {
        return collect(file($archivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))
            ->map(fn ($l) => json_decode($l, true))->where('tipo', 'pregunta')->values();
    }

    /** @return array<string, array{item: array, descripcion: string, preguntas: list<array>}> */
    private function publicaciones(string $ruta): array
    {
        $archivo = "{$ruta}/publicaciones.jsonl";

        return is_file($archivo)
            ? collect(file($archivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))->map(fn ($l) => json_decode($l, true))
                ->filter(fn ($p) => isset($p['item']['title']))->keyBy(fn ($p) => $p['item']['id'])->all()
            : [];
    }
}
