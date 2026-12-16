<?php

namespace App\Services\MercadoLibre\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreOrden;
use App\Models\Integraciones\MercadoLibreOrdenItem;
use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros, búsqueda y orden de la bandeja (spec 129, contracts/listado.md). Un valor
 * desconocido se ignora: nunca deja la lista vacía sin explicación.
 */
class FiltrosBandeja
{
    private function __construct(
        private readonly ?string $estado,
        private readonly ?string $tipo,
        private readonly ?string $gestion,
    ) {}

    public static function desde(Request $request): self
    {
        $valido = function (string $campo, array $valores) use ($request): ?string {
            $valor = $request->input($campo);

            return is_string($valor) && in_array($valor, $valores, true) ? $valor : null;
        };

        return new self(
            $valido('estado', ['pendiente', 'respondida']),
            $valido('tipo', ['pregunta', 'post_venta']),
            $valido('gestion', ['1', ...array_keys(config('bot_mensajeria.gestiones', []))]),
        );
    }

    public function aplicar(Builder $query): void
    {
        $this->porTipoYGestion($query);

        match ($this->estado) {
            'pendiente' => $query->pendientes()->orderBy($this->esperaDesde()),
            // "Cerrada" existe en los datos: no está pendiente, así que va con las respondidas.
            'respondida' => $query->where('ml_conversaciones.estado', '!=', 'pendiente'),
            default => null,
        };

        $this->estado === 'pendiente'
            ? $query->orderBy('ml_conversaciones.ultimo_mensaje_en')
            : $query->orderByDesc('ml_conversaciones.ultimo_mensaje_en');
    }

    /** Cuántas hay para contestar con el tipo y la gestión elegidos. */
    public function pendientes(): int
    {
        $query = MercadoLibreConversacion::query()->pendientes();
        $this->porTipoYGestion($query);

        return $query->count();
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

    private function porTipoYGestion(Builder $query): void
    {
        $query
            ->when($this->tipo, fn ($q) => $q->where('ml_conversaciones.tipo', $this->tipo))
            ->when($this->gestion, fn ($q) => $q->whereHas('gestionesAbiertas',
                fn ($g) => $this->gestion === '1' ? $g : $g->where('tipo', $this->gestion)));
    }

    /** "O alguna de sus órdenes cumple": en un carrito el pack del mensaje no es un número de orden. */
    private static function oDeSusOrdenes(Builder $q, \Closure $condicion): void
    {
        foreach ([['ml_orden_id', 'id'], ['pack_id_ml', 'ml_order_id'], ['pack_id_ml', 'ml_pack_id']] as [$propia, $deLaOrden]) {
            $q->orWhereIn("ml_conversaciones.{$propia}",
                MercadoLibreOrden::query()->select($deLaOrden)->whereNotNull($deLaOrden)->where($condicion));
        }
    }

    /** Primer mensaje del comprador sin contestar: insistir no lo manda al final (FR-002). */
    private function esperaDesde(): Builder
    {
        return MercadoLibreMensaje::query()->selectRaw('min(ml_mensajes.enviado_en)')
            ->whereColumn('ml_mensajes.ml_conversacion_id', 'ml_conversaciones.id')
            ->where('ml_mensajes.origen', '!=', 'negocio')
            ->whereNotExists(fn ($r) => $r->selectRaw('1')->from('ml_mensajes as r')
                ->whereColumn('r.ml_conversacion_id', 'ml_mensajes.ml_conversacion_id')
                ->where('r.origen', 'negocio')
                ->whereColumn('r.enviado_en', '>', 'ml_mensajes.enviado_en'));
    }
}
