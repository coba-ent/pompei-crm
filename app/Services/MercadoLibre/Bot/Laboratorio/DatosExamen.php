<?php

namespace App\Services\MercadoLibre\Bot\Laboratorio;

use App\Services\MercadoLibre\Bot\MensajeTanda;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Datos reales del examen (spec 125, FR-012), leídos de una carpeta local FUERA
 * del repo: historial.jsonl (del estudio), etiquetas.json y contexto.json (opcional).
 * Las conversaciones post-venta se numeran 1..N en el orden del historial.
 */
class DatosExamen
{
    /** @var list<array{numero:int, pack:string, mensajes:list<MensajeTanda>, etiquetas:list<string>, contexto:?array}> */
    public readonly array $conversaciones;

    public readonly bool $hayContexto;

    private function __construct(array $conversaciones, bool $hayContexto)
    {
        $this->conversaciones = $conversaciones;
        $this->hayContexto = $hayContexto;
    }

    /** @return list<string> archivos obligatorios que faltan */
    public static function faltantes(?string $ruta): array
    {
        if ($ruta === null || trim($ruta) === '' || ! is_dir($ruta)) {
            return ['la carpeta de datos ('.($ruta ?: 'BOT_LABORATORIO_DATOS sin configurar').')'];
        }

        return array_values(array_filter(['historial.jsonl', 'etiquetas.json'],
            fn ($f) => ! is_file(rtrim($ruta, '/\\').DIRECTORY_SEPARATOR.$f)));
    }

    public static function cargar(string $ruta): self
    {
        if ($faltan = self::faltantes($ruta)) {
            throw new RuntimeException('Faltan datos del examen: '.implode(', ', $faltan));
        }

        $ruta = rtrim($ruta, '/\\').DIRECTORY_SEPARATOR;
        $etiquetas = json_decode((string) file_get_contents($ruta.'etiquetas.json'), true);
        if (! is_array($etiquetas)) {
            throw new RuntimeException('etiquetas.json no es un JSON válido.');
        }

        $contexto = [];
        if (is_file($ruta.'contexto.json')) {
            $contexto = json_decode((string) file_get_contents($ruta.'contexto.json'), true) ?: [];
        }

        $conversaciones = [];
        $numero = 0;
        foreach (file($ruta.'historial.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
            $fila = json_decode($linea, true);
            if (($fila['tipo'] ?? null) !== 'post_venta') {
                continue;
            }
            $numero++;
            $pack = (string) $fila['pack'];

            $mensajes = array_map(fn (array $m) => new MensajeTanda(
                $m['de'] === 'negocio' ? 'negocio' : 'comprador',
                (string) ($m['texto'] ?? ''),
                (bool) ($m['adjunto'] ?? false),
                isset($m['fecha']) ? CarbonImmutable::parse($m['fecha'])->utc() : null,
            ), $fila['mensajes'] ?? []);

            usort($mensajes, fn (MensajeTanda $a, MensajeTanda $b) => $a->fecha <=> $b->fecha);

            $conversaciones[] = [
                'numero' => $numero,
                'pack' => $pack,
                'mensajes' => $mensajes,
                'etiquetas' => array_values((array) ($etiquetas[$pack] ?? [])),
                'contexto' => $contexto[$pack] ?? null,
            ];
        }

        return new self($conversaciones, $contexto !== []);
    }
}
