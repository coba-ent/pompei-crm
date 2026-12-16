<?php

namespace App\Services\MercadoLibre\Bot\Preguntas;

use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use Carbon\CarbonInterface;

/** Junta todo lo que el bot puede usar para contestar una pregunta (spec 128, FR-003 y FR-004). */
class FuentesDeLaPregunta
{
    public function __construct(
        private readonly LectorPublicacion $lector,
        private readonly ProductosParecidos $parecidos,
    ) {}

    /**
     * @param  array{item: array, descripcion: string, preguntas: list<array>}  $leido
     * @return list<Fuente>
     */
    public function armar(string $itemId, array $leido, string $loQuePregunta, ?CarbonInterface $antesDe = null): array
    {
        $producto = MercadoLibrePublicacionProducto::with('producto.proveedor')->where('ml_item_id', $itemId)->first()?->producto;

        return [
            ...$this->lector->fuentes($leido, $antesDe),
            ...($producto ? [$this->parecidos->propio($producto)] : []),
            ...$this->parecidos->buscar((string) ($leido['item']['title'] ?? ''), $loQuePregunta, $producto),
        ];
    }
}
