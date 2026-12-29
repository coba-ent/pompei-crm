<?php

namespace App\Services\MercadoLibre\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreOrden;
use App\Models\Integraciones\MercadoLibreOrdenItem;
use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Pestañas, búsqueda y orden de la bandeja (spec 136, contracts/bandeja.md; búsqueda de la spec 129).
 * Tres pestañas —Preguntas, Post-venta, Reclamos— y nada más: sin filtros de estado, tipo ni gestión.
 */
class FiltrosBandeja
{
    public const PESTANAS = ['preguntas', 'post_venta', 'reclamos'];

    /** Orden en que se elige la pestaña cuando no viene ninguna: lo más urgente primero. */
    private const PRIORIDAD = ['reclamos', 'post_venta', 'preguntas'];

    private ?array $contadores = null;

    private function __construct(private readonly ?string $pedida) {}

    public static function desde(Request $request): self
    {
        $valor = $request->input('pestana');

        return new self(is_string($valor) && in_array($valor, self::PESTANAS, true) ? $valor : null);
    }

    /** La pestaña pedida, o la primera con algo para responder (reclamos → post-venta → preguntas). */
    public function elegida(): string
    {
        if ($this->pedida !== null) {
            return $this->pedida;
        }

        foreach (self::PRIORIDAD as $pestana) {
            if (($this->contadores()[$pestana] ?? 0) > 0) {
                return $pestana;
            }
        }

        return 'preguntas';
    }

    /** @return array{preguntas: int, post_venta: int, reclamos: int} lo que espera a una persona en cada pestaña */
    public function contadores(): array
    {
        return $this->contadores ??= self::contar();
    }

    /** @return array{preguntas: int, post_venta: int, reclamos: int} */
    public static function contar(): array
    {
        $porTipo = EstadoBandeja::soloParaResponder(MercadoLibreConversacion::query())
            ->selectRaw("CASE WHEN ml_conversaciones.tipo = 'pregunta' THEN 'preguntas' ELSE 'post_venta' END as pestana, COUNT(*) as total")
            ->groupByRaw("CASE WHEN ml_conversaciones.tipo = 'pregunta' THEN 'preguntas' ELSE 'post_venta' END")
            ->toBase()->pluck('total', 'pestana');

        return [
            'preguntas' => (int) ($porTipo['preguntas'] ?? 0),
            'post_venta' => (int) ($porTipo['post_venta'] ?? 0),
            'reclamos' => MercadoLibreReclamo::visiblesPorDefecto()->esperanAPompei()->count(),
        ];
    }

    public function aplicar(Builder $query): void
    {
        $this->dePestana($query, $this->elegida());
        EstadoBandeja::ordenar($query);
    }

    public static function dePestana(Builder $query, string $pestana): void
    {
        match ($pestana) {
            'preguntas' => $query->where('ml_conversaciones.tipo', 'pregunta'),
            'post_venta' => $query->where('ml_conversaciones.tipo', '!=', 'pregunta'),
            // Los reclamos tienen su propia fuente (ReclamoController::bandeja): acá no trae nada.
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** Una palabra de la búsqueda; DataTables llama una vez por palabra y exige todas. */
    public static function buscar(Builder $query, string $palabra): void
    {
        $palabra = ltrim($palabra, '#');
        $como = "%{$palabra}%";

        // Subconsultas sueltas (`in`), no una por conversación: con 2.000 conversaciones tardaba más de 1 s.
        $query->where(function (Builder $q) use ($como, $palabra) {
            $q->where('ml_conversaciones.comprador_nickname', 'like', $como)
                ->orWhereIn('ml_conversaciones.id', MercadoLibreMensaje::query()->select('ml_conversacion_id')->where('texto', 'like', $como))
                ->orWhereIn('ml_conversaciones.ml_publicacion_producto_id', MercadoLibrePublicacionProducto::query()->select('id')
                    ->where('titulo_ml', 'like', $como)
                    ->orWhereIn('producto_id', Producto::query()->select('id')
                        ->where(fn ($p) => $p->where('nombre', 'like', $como)->orWhere('codigo', 'like', $como))));
            self::oDeSusOrdenes($q, fn (Builder $o) => $o->where('comprador_nombre', 'like', $como)
                ->orWhereIn('id', MercadoLibreOrdenItem::query()->select('ml_orden_id')->where('titulo', 'like', $como)));

            // Con menos cifras, "60" traería cualquier número que contenga 60 (FR-006).
            if (preg_match('/\d{5}/', $palabra)) {
                $q->orWhere('ml_conversaciones.comprador_ml_id', 'like', $como)
                    ->orWhere('ml_conversaciones.pack_id_ml', 'like', $como)
                    ->orWhere('ml_conversaciones.publicacion_id_ml', 'like', $como);
                self::oDeSusOrdenes($q, fn (Builder $o) => $o->where('ml_order_id', 'like', $como));
            }
        });
    }

    /** "O alguna de sus órdenes cumple": en un carrito el pack del mensaje no es un número de orden. */
    private static function oDeSusOrdenes(Builder $q, \Closure $condicion): void
    {
        foreach ([['ml_orden_id', 'id'], ['pack_id_ml', 'ml_order_id'], ['pack_id_ml', 'ml_pack_id']] as [$propia, $deLaOrden]) {
            $q->orWhereIn("ml_conversaciones.{$propia}",
                MercadoLibreOrden::query()->select($deLaOrden)->whereNotNull($deLaOrden)->where($condicion));
        }
    }
}
