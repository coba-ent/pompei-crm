<?php

namespace App\Services\MercadoLibre\Bot\Preguntas;

use App\Services\MercadoLibre\Bot\ReglasSeguridad;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Lee una publicación de Mercado Libre y la convierte en fuentes (spec 128, research R1 y R6). Sólo lecturas. */
class LectorPublicacion
{
    public function __construct(private readonly ClienteMercadoLibre $cliente) {}

    /** @return array{item: array, descripcion: string, preguntas: list<array>}|null null si no se pudo leer */
    public function leer(string $itemId): ?array
    {
        $item = $this->cliente->obtener('bot_publicacion', "/items/{$itemId}");

        if ($item->fallo() || ! isset($item->datos['title'])) {
            return null;
        }

        // Sin descripción o sin preguntas anteriores se puede contestar igual con la ficha.
        $descripcion = $this->cliente->obtener('bot_publicacion_descripcion', "/items/{$itemId}/description");
        $preguntas = $this->cliente->obtener('bot_publicacion_preguntas', '/questions/search', [
            'item' => $itemId, 'api_version' => 4, 'limit' => 50, 'sort_fields' => 'date_created', 'sort_types' => 'DESC',
        ]);

        return [
            'item' => $item->datos,
            'descripcion' => $descripcion->fallo() ? '' : (string) ($descripcion->datos['plain_text'] ?? ''),
            'preguntas' => $preguntas->fallo() ? [] : array_values((array) ($preguntas->datos['questions'] ?? [])),
        ];
    }

    /**
     * @param  array{item: array, descripcion: string, preguntas: list<array>}  $leido
     * @param  CarbonInterface|null  $antesDe  sólo respuestas anteriores a este momento (examen)
     * @return list<Fuente>
     */
    public function fuentes(array $leido, ?CarbonInterface $antesDe = null): array
    {
        $fuentes = [$this->ficha($leido['item'])];

        if (($descripcion = trim($leido['descripcion'])) !== '') {
            $fuentes[] = new Fuente(Fuente::PUBLICACION, 'Descripción de la publicación', mb_substr($descripcion, 0, 6000));
        }

        return array_merge($fuentes, $this->anteriores($leido['preguntas'], $antesDe));
    }

    private function ficha(array $item): Fuente
    {
        $stock = (int) ($item['available_quantity'] ?? 0);
        $hay = ($item['status'] ?? null) === 'active' && $stock > 0;
        $lineas = [
            'Título: '.($item['title'] ?? ''),
            'Precio publicado: '.self::precio($item['price'] ?? null),
            'Stock: '.($hay ? 'hay stock' : 'sin stock'),
        ];

        if (! empty($item['warranty'])) {
            $lineas[] = (string) $item['warranty'];
        }

        if (! empty($item['shipping']['free_shipping'])) {
            $lineas[] = 'Envío gratis: sí';
        }

        $excluidas = (array) config('bot_mensajeria.preguntas.ficha_excluida', []);

        foreach ((array) ($item['attributes'] ?? []) as $a) {
            $valor = trim((string) ($a['value_name'] ?? ''));
            $fuera = collect($excluidas)->contains(fn ($patron) => preg_match($patron, (string) ($a['id'] ?? '')) === 1);

            if ($valor !== '' && ! $fuera) {
                $lineas[] = ($a['name'] ?? $a['id'] ?? '').': '.$valor;
            }
        }

        foreach ((array) ($item['variations'] ?? []) as $v) {
            $nombre = implode(', ', array_map(fn ($c) => ($c['name'] ?? '').' '.($c['value_name'] ?? ''), (array) ($v['attribute_combinations'] ?? [])));
            $lineas[] = "Variante {$nombre}: ".self::precio($v['price'] ?? null).', '
                .(($v['available_quantity'] ?? 0) > 0 && $hay ? 'hay stock' : 'sin stock');
        }

        return new Fuente(Fuente::PUBLICACION, 'Publicación', implode("\n", $lineas), hayStock: $hay);
    }

    /** @return list<Fuente> */
    private function anteriores(array $preguntas, ?CarbonInterface $antesDe): array
    {
        $firmas = (array) config('bot_mensajeria.preguntas.firmas_ignoradas', []);
        $zona = config('app.display_timezone');

        return collect($preguntas)
            ->filter(function (array $p) use ($firmas, $antesDe) {
                $respuesta = trim((string) ($p['answer']['text'] ?? ''));
                $fecha = $p['answer']['date_created'] ?? null;
                $normal = ReglasSeguridad::normalizar($respuesta);

                return $respuesta !== '' && trim((string) ($p['text'] ?? '')) !== ''
                    && in_array($p['answer']['status'] ?? 'ACTIVE', ['ACTIVE', ''], true)
                    && ! collect($firmas)->contains(fn ($f) => str_contains($normal, $f))
                    && (! $antesDe || ($fecha && CarbonImmutable::parse($fecha)->lt($antesDe)));
            })
            ->sortByDesc(fn (array $p) => (string) ($p['answer']['date_created'] ?? ''))
            ->take((int) config('bot_mensajeria.preguntas.anteriores', 20))
            ->map(function (array $p) use ($zona) {
                $fecha = isset($p['answer']['date_created']) ? CarbonImmutable::parse($p['answer']['date_created'])->setTimezone($zona)->format('d/m/Y') : '';
                $texto = 'Preguntaron: '.trim($p['text'])."\nPompei contestó: ".trim($p['answer']['text']);

                return new Fuente(Fuente::ANTERIOR, trim("Ya contestado el {$fecha}"), $texto, $texto);
            })->values()->all();
    }

    public static function precio(int|float|string|null $valor): string
    {
        return $valor === null ? 'sin informar' : '$ '.number_format((float) $valor, 2, ',', '.');
    }
}
