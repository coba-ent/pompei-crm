<?php

namespace Tests\Feature\Bot\Preguntas;

use App\Models\Deposito;
use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use App\Models\Producto;
use App\Models\Stock;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Bot\PreparaBot;

/** Pregunta de una publicación con Mercado Libre y la IA simuladas (spec 128). */
trait PreparaPregunta
{
    use PreparaBot;

    protected function prepararPregunta(): void
    {
        $this->prepararBot();
        $this->conversacion->update(['tipo' => 'pregunta', 'publicacion_id_ml' => 'MLA500', 'pack_id_ml' => null]);
    }

    protected function leido(array $item = [], array $preguntas = []): array
    {
        return [
            'item' => $item + [
                'id' => 'MLA500', 'title' => 'Cajonera De Baño Blanca', 'price' => 1234.5, 'available_quantity' => 37, 'status' => 'active',
                'attributes' => [
                    ['id' => 'WIDTH', 'name' => 'Ancho', 'value_name' => '20 cm'],
                    ['id' => 'SELLER_PACKAGE_WIDTH', 'name' => 'Ancho del paquete', 'value_name' => '99 cm'],
                ],
            ],
            'descripcion' => 'Cajonera con ruedas. Medidas 20x30x80.',
            'preguntas' => $preguntas,
        ];
    }

    protected static function contestada(string $pregunta, string $respuesta, string $fecha): array
    {
        return ['id' => 1, 'text' => $pregunta, 'from' => ['id' => 4321, 'nickname' => 'APODO-COMPRADOR'],
            'answer' => ['text' => $respuesta, 'status' => 'ACTIVE', 'date_created' => $fecha]];
    }

    protected function simularPublicacion(?array $leido = null): void
    {
        $leido ??= $this->leido();
        Http::fake([
            'api.mercadolibre.com/items/MLA500/description*' => Http::response(['plain_text' => $leido['descripcion']]),
            'api.mercadolibre.com/items/MLA500*' => Http::response($leido['item']),
            'api.mercadolibre.com/questions/search*' => Http::response(['questions' => $leido['preguntas']]),
        ]);
    }

    /** @param array<string, mixed> $propuesta */
    protected function iaPropone(array $propuesta, ?array $leido = null): void
    {
        $this->iaConContenido(json_encode($propuesta + ['respuesta' => '', 'citas' => [], 'sobre' => 'producto', 'confianza' => 0.9]));
        $this->simularPublicacion($leido);
    }

    protected function producto(string $nombre, float $stock, ?string $item = null, ?string $titulo = null, array $extra = []): Producto
    {
        $p = Producto::factory()->create($extra + ['nombre' => $nombre, 'activo' => true, 'mostrar_en_ventas' => true, 'tipo' => 'producto']);
        $deposito = Deposito::first() ?? Deposito::create(['nombre' => 'Central']);
        Stock::updateOrCreate(['producto_id' => $p->id, 'deposito_id' => $deposito->id], ['cantidad' => $stock]);

        if ($item) {
            MercadoLibrePublicacionProducto::create(['ml_item_id' => $item, 'producto_id' => $p->id, 'titulo_ml' => $titulo ?? $nombre, 'precio_publicado' => 5000]);
        }

        return $p;
    }
}
