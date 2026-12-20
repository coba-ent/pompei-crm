<?php

namespace App\Services\MercadoLibre\Bot\Preguntas;

use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use App\Models\Producto;
use App\Models\Stock;
use App\Services\MercadoLibre\Bot\ReglasSeguridad;
use Illuminate\Support\Collection;

/**
 * Otros productos del CRM que pueden contestar "¿lo tenés en negro?" (spec 128, research R3): puntúa los
 * nombres por palabras en común con la publicación y la pregunta, pesando más las poco frecuentes.
 */
class ProductosParecidos
{
    private const SIN_VALOR = ['de', 'la', 'el', 'los', 'las', 'con', 'sin', 'para', 'por', 'en', 'un', 'una', 'que', 'se', 'lo', 'es', 'su', 'y', 'o', 'a',
        'hola', 'buenas', 'buenos', 'buen', 'dia', 'dias', 'tardes', 'noches', 'gracias', 'tenes', 'tienen', 'tiene', 'esta', 'este', 'esto', 'queria', 'saber',
        'como', 'cuanto', 'cual', 'sale', 'mas', 'muy', 'pero', 'si', 'no', 'me', 'te', 'color', 'producto', 'modelo', 'misma', 'mismo', 'medidas', 'mide', 'cm', 'x'];

    public function __construct(private readonly DescripcionesPublicadas $descripciones) {}

    /** @return list<Fuente> */
    public function buscar(string $publicacion, string $pregunta, ?Producto $propio = null): array
    {
        $publicados = MercadoLibrePublicacionProducto::query()
            ->get(['id', 'producto_id', 'ml_item_id', 'titulo_ml', 'precio_publicado', 'precio_pendiente'])->groupBy('producto_id');

        $productos = Producto::query()->where('activo', true)->where('mostrar_en_ventas', true)->where('tipo', 'producto')
            ->when($propio, fn ($q) => $q->whereKeyNot($propio->id))
            ->toBase()->get(['id', 'nombre', 'codigo', 'tipo_producto_id', 'proveedor_id']);

        $frecuencia = [];
        $palabras = [];
        foreach ($productos as $p) {
            $titulos = implode(' ', ($publicados[$p->id] ?? collect())->pluck('titulo_ml')->all());
            $palabras[$p->id] = self::palabras("{$p->nombre} {$p->codigo} {$titulos}");
            foreach ($palabras[$p->id] as $palabra => $_) {
                $frecuencia[$palabra] = ($frecuencia[$palabra] ?? 0) + 1;
            }
        }

        $total = max(1, $productos->count());
        $peso = fn (string $palabra) => log(1 + $total / ($frecuencia[$palabra] ?? $total));
        // Los números del título (medidas, modelo) no dicen que otro producto sea parecido; los de la pregunta sí.
        $base = array_filter(self::palabras($publicacion.' '.($propio?->nombre ?? '')), fn ($p) => ! is_numeric($p), ARRAY_FILTER_USE_KEY);
        $pedido = self::palabras($pregunta);

        $mejores = $productos->map(function ($p) use ($palabras, $base, $pedido, $peso, $propio, $publicados) {
            $propias = $palabras[$p->id];
            $puntos = $this->puntaje($base, $propias, $peso);
            $puntosPedido = $this->puntaje($pedido, $propias, $peso);

            return $puntos + $puntosPedido <= 0 ? null : ['p' => $p, 'puntos' => $puntos + 1.5 * $puntosPedido
                + ($propio?->tipo_producto_id && $p->tipo_producto_id == $propio->tipo_producto_id ? 2 : 0)
                + (isset($publicados[$p->id]) ? 1.5 : 0)];
        })->filter()->sortByDesc('puntos')->take((int) config('bot_mensajeria.preguntas.parecidos', 30));

        $ids = $mejores->pluck('p.id');
        $stocks = Stock::whereIn('producto_id', $ids)->groupBy('producto_id')->selectRaw('producto_id, SUM(cantidad) as total')->pluck('total', 'producto_id');
        $proveedores = \App\Models\Proveedor::whereKey($mejores->pluck('p.proveedor_id')->filter()->unique())->pluck('nombre', 'id');

        $fuentes = $mejores->map(fn ($m) => $this->fuente(
            $m['p'], (float) ($stocks[$m['p']->id] ?? 0), $publicados[$m['p']->id] ?? collect(), (string) ($proveedores[$m['p']->proveedor_id] ?? '')
        ))->values()->all();

        return [...$fuentes, ...$this->descripcionesDe($mejores->pluck('p.id')->map(fn ($id) => ($publicados[$id] ?? collect())->first())->filter())];
    }

    /** Lo que dice la publicación de los más parecidos. @return list<Fuente> */
    private function descripcionesDe(Collection $publicaciones): array
    {
        return $publicaciones->take((int) config('bot_mensajeria.preguntas.descripciones.cuantas', 5))
            ->map(function ($p) {
                $texto = $this->descripciones->de((string) $p->ml_item_id);

                return $texto === '' ? null : new Fuente(Fuente::PARECIDO_DESCRIPCION, "Descripción de otro producto publicado: {$p->titulo_ml}",
                    $texto, url: self::url((string) $p->ml_item_id));
            })->filter()->values()->all();
    }

    /** El producto vinculado a la publicación, con su stock en el CRM. */
    public function propio(Producto $producto): Fuente
    {
        $stock = $producto->stockTotal();

        return new Fuente(Fuente::PRODUCTO, 'Producto en el CRM',
            'Producto: '.self::nombreLimpio($producto->nombre, (string) $producto->codigo, (string) $producto->proveedor?->nombre)."\nStock: ".($stock > 0 ? 'hay stock' : 'sin stock'),
            "{$producto->nombre} — stock ".self::cantidad($stock), $stock > 0);
    }

    private function fuente(object $p, float $stock, Collection $publicaciones, string $proveedor): Fuente
    {
        $nombre = self::nombreLimpio($p->nombre, (string) $p->codigo, $proveedor);
        $hay = $stock > 0 ? 'hay stock' : 'sin stock';

        if ($publicaciones->isEmpty()) {
            return new Fuente(Fuente::SIN_PUBLICAR, 'En el CRM, sin publicar en Mercado Libre',
                "{$nombre} — {$hay}", "{$p->nombre} — stock ".self::cantidad($stock), $stock > 0);
        }

        $primera = $publicaciones->first();
        $precio = $primera->precio_publicado !== null && ! $primera->precio_pendiente
            ? ' — '.LectorPublicacion::precio($primera->precio_publicado) : '';
        return new Fuente(Fuente::PARECIDO, 'Otro producto publicado',
            "{$primera->titulo_ml}{$precio} — {$hay} (nombre interno: {$nombre})",
            "{$primera->titulo_ml}{$precio} — stock ".self::cantidad($stock), $stock > 0, self::url((string) $primera->ml_item_id));
    }

    private static function url(string $itemId): ?string
    {
        return preg_match('/^([A-Z]{3})(\d+)$/', $itemId, $m) ? "https://articulo.mercadolibre.com.ar/{$m[1]}-{$m[2]}" : null;
    }

    /** @param array<string, true> $buscadas @param array<string, true> $propias */
    private function puntaje(array $buscadas, array $propias, callable $peso): float
    {
        $puntos = 0.0;
        $equivalencias = (array) config('bot_mensajeria.preguntas.equivalencias', []);

        foreach ($buscadas as $palabra => $_) {
            foreach ([$palabra, ...($equivalencias[$palabra] ?? [])] as $opcion) {
                if (isset($propias[$opcion])) {
                    $puntos += $peso((string) $opcion);
                    break;
                }
            }
        }

        return $puntos;
    }

    /** Letras y números por separado ("BL50x70" → bl, 50, 70), sin palabras vacías. @return array<string, true> */
    private static function palabras(string $texto): array
    {
        preg_match_all('/[a-z]+|\d+/', ReglasSeguridad::normalizar($texto), $m);

        return array_fill_keys(array_map('strval', array_diff($m[0], self::SIN_VALOR)), true);
    }

    /** El nombre trae pegados el proveedor y el código: no salen hacia la IA (FR-004). */
    private static function nombreLimpio(string $nombre, string $codigo, string $proveedor): string
    {
        return trim(preg_replace('/\s+/', ' ', str_ireplace(array_filter([$codigo, $proveedor], fn ($t) => mb_strlen($t) > 2), ' ', $nombre)));
    }

    private static function cantidad(float $stock): string
    {
        return rtrim(rtrim(number_format($stock, 2, ',', '.'), '0'), ',');
    }
}
