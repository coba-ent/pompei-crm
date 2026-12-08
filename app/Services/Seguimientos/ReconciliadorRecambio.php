<?php

namespace App\Services\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Enums\Seguimientos\TipoSeguimiento;
use App\Models\Cliente;
use App\Models\Seguimientos\ProductoRecambio;
use App\Models\Seguimientos\RecambioCliente;
use App\Models\Seguimientos\Seguimiento;
use App\Services\Whatsapp\NombreCliente;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Spec 118 (research R8) — recordatorios de recambio a partir de las compras.
 *
 * Idempotente: por cada producto con recambio busca la última venta válida (no eliminada) de cada
 * cliente y la compara con la que el integrante ya tiene registrada. Sólo actúa cuando cambió (compra
 * nueva o venta eliminada), así que después de enviar un recordatorio no lo vuelve a generar. Una
 * fecha de recambio que ya pasó nunca se envía sola: queda "vencida" para que el admin decida.
 */
class ReconciliadorRecambio
{
    public function __construct(private readonly ProgramadorSeguimientos $programador) {}

    public function reconciliar(): void
    {
        ProductoRecambio::query()->where('activo', true)->with('producto')->get()
            ->each(fn (ProductoRecambio $p) => $this->reconciliarProducto($p));
    }

    public function reconciliarProducto(ProductoRecambio $producto, bool $incluirAnteriores = false): array
    {
        $resumen = ['programados' => 0, 'vencidos' => 0];
        $ventas = $this->ultimasVentas($producto);
        $integrantes = RecambioCliente::query()->where('producto_recambio_id', $producto->id)->get()->keyBy('cliente_id');
        $desde = $producto->desde;

        foreach ($ventas as $clienteId => $venta) {
            $integrante = $integrantes->get($clienteId);
            $esNueva = Carbon::parse($venta->created_at)->greaterThanOrEqualTo($desde);

            // Clientes que no están en la lista: sólo entran por compras nuevas (o al incluir anteriores).
            if (! $integrante && ! $esNueva && ! $incluirAnteriores) {
                continue;
            }
            if ($integrante && ($integrante->excluido || (int) $integrante->ultima_venta_id === (int) $venta->id)) {
                continue;
            }

            $cliente = Cliente::find($clienteId);
            if (! $cliente || NombreCliente::esComodin($cliente) || $cliente->no_enviar_seguimientos) {
                continue;
            }

            $integrante ??= new RecambioCliente([
                'producto_recambio_id' => $producto->id,
                'cliente_id' => $clienteId,
                'origen' => RecambioCliente::ORIGEN_COMPRA,
            ]);
            $resultado = $this->aplicarCompra($producto, $integrante, (int) $venta->id, Carbon::parse($venta->fecha_emision));
            $resumen[$resultado]++;
        }

        // Integrantes por compra cuya venta registrada ya no es válida y no quedó otra (eliminada).
        foreach ($integrantes as $clienteId => $integrante) {
            if ($integrante->excluido || $integrante->origen !== RecambioCliente::ORIGEN_COMPRA || ! $integrante->ultima_venta_id) {
                continue;
            }
            if (! $ventas->has($clienteId)) {
                $this->programador->cancelarTodos(
                    Seguimiento::query()->where('clave_programado', Seguimiento::claveRecambio($producto->id, $clienteId)),
                    MotivoSeguimiento::VentaEliminada,
                );
                $integrante->forceFill(['ultima_venta_id' => null, 'vencido_pendiente' => false])->save();
            }
        }

        if ($incluirAnteriores) {
            $producto->forceFill(['historicas_incluidas_en' => now()])->save();
        }

        return $resumen;
    }

    /** FR-021b: cambiar el intervalo recalcula los programados nacidos de una compra. */
    public function recalcularIntervalo(ProductoRecambio $producto): void
    {
        RecambioCliente::query()
            ->where('producto_recambio_id', $producto->id)
            ->where('origen', RecambioCliente::ORIGEN_COMPRA)
            ->where('excluido', false)
            ->whereNotNull('ultima_compra_en')
            ->whereNotNull('ultima_venta_id')
            ->get()
            ->each(fn (RecambioCliente $i) => $this->aplicarCompra($producto, $i, (int) $i->ultima_venta_id, Carbon::parse($i->ultima_compra_en)));
    }

    /** Acepta vencidos (FR-023): los programa en la fecha que eligió el admin. */
    public function aceptarVencidos(ProductoRecambio $producto, Collection $integrantes, Carbon $fecha, ?int $usuarioId): int
    {
        $n = 0;
        foreach ($integrantes as $integrante) {
            $integrante->forceFill(['vencido_pendiente' => false, 'proxima_fecha' => $fecha->format('Y-m-d')])->save();
            $n += $this->programarIntegrante($producto, $integrante, $fecha, OrigenSeguimiento::Compra, $usuarioId) ? 1 : 0;
        }

        return $n;
    }

    public function programarIntegrante(ProductoRecambio $producto, RecambioCliente $integrante, Carbon $fecha, OrigenSeguimiento $origen, ?int $usuarioId = null): bool
    {
        $cuando = VentanaEnvio::fechaDesdeDia($fecha);
        $existente = $this->programador->programadoPara(Seguimiento::claveRecambio($producto->id, $integrante->cliente_id));
        if ($existente) {
            if ($existente->estado === EstadoSeguimiento::Programado) {
                $existente->forceFill(['programado_para' => $cuando, 'venta_id' => $integrante->ultima_venta_id, 'origen' => $origen, 'telefono' => $integrante->telefono ?? $existente->telefono])->save();
            }

            return true;
        }

        return (bool) $this->programador->programar(TipoSeguimiento::Recambio, $origen, $cuando, [
            'cliente_id' => $integrante->cliente_id,
            'producto_recambio_id' => $producto->id,
            'venta_id' => $integrante->ultima_venta_id,
            'telefono' => $integrante->telefono,
            'creado_por_id' => $usuarioId,
        ]);
    }

    /** @return 'programados'|'vencidos' */
    private function aplicarCompra(ProductoRecambio $producto, RecambioCliente $integrante, int $ventaId, Carbon $fechaCompra): string
    {
        $proxima = Carbon::parse($fechaCompra->format('Y-m-d'), VentanaEnvio::ZONA)->addMonthsNoOverflow($producto->intervalo_meses);
        $vencida = VentanaEnvio::fechaDesdeDia($proxima)->lessThan(now());

        $integrante->forceFill([
            'ultima_compra_en' => $fechaCompra->format('Y-m-d'),
            'ultima_venta_id' => $ventaId,
            'proxima_fecha' => $vencida ? null : $proxima->format('Y-m-d'),
            'vencido_pendiente' => $vencida,
        ])->save();

        if ($vencida) {
            $this->programador->cancelarTodos(
                Seguimiento::query()->where('clave_programado', Seguimiento::claveRecambio($producto->id, $integrante->cliente_id)),
                MotivoSeguimiento::VentaEliminada,
            );

            return 'vencidos';
        }

        $this->programarIntegrante($producto, $integrante, $proxima, OrigenSeguimiento::Compra);

        return 'programados';
    }

    /** @return Collection<int, object{id:int, cliente_id:int, fecha_emision:string, created_at:string}> última venta válida por cliente */
    private function ultimasVentas(ProductoRecambio $producto): Collection
    {
        return DB::table('ventas')
            ->join('venta_items', 'venta_items.venta_id', '=', 'ventas.id')
            ->where('venta_items.producto_id', $producto->producto_id)
            ->whereNull('ventas.deleted_at')
            ->whereNotNull('ventas.cliente_id')
            ->select('ventas.id', 'ventas.cliente_id', 'ventas.fecha_emision', 'ventas.created_at')
            ->distinct()
            ->orderBy('ventas.fecha_emision')
            ->orderBy('ventas.id')
            ->get()
            ->keyBy('cliente_id');
    }
}
