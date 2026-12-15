<?php

namespace Tests\Feature\Bot;

use App\Models\Cliente;
use App\Models\ComprobanteFiscal;
use App\Models\Integraciones\MercadoLibreGestion;
use App\Models\Integraciones\MercadoLibreOrden;
use App\Models\PuntoVenta;
use App\Models\Venta;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Ventas facturadas de la compra de la conversación de prueba (spec 127). */
trait PreparaFactura
{
    use PreparaBot;

    protected bool $fallaSubida = false;

    protected bool $fallaMensaje = false;

    private int $llamadas = 0;

    /** Venta de la orden N del pack, con factura aprobada salvo que se diga otra cosa. */
    protected function facturar(int $n = 0, string $letra = 'B', ?string $cuit = null, string $estado = 'aprobado'): Venta
    {
        $orden = MercadoLibreOrden::where('ml_order_id', (string) (700 + $n))->firstOrFail();
        $venta = Venta::factory()->create([
            'cliente_id' => Cliente::factory()->create(['cuit' => $cuit])->id,
            'tipo_comprobante' => $letra, 'nro_comprobante' => sprintf('0001-%08d', 900 + $n),
        ]);
        $orden->update(['venta_id' => $venta->id]);
        $this->comprobante($venta, $letra, $estado);

        return $venta;
    }

    protected function comprobante(Venta $venta, string $letra = 'B', string $estado = 'aprobado'): ComprobanteFiscal
    {
        $pv = PuntoVenta::firstOrCreate(['numero' => 1], ['descripcion' => 'Central', 'por_defecto' => true, 'activo' => true]);

        return ComprobanteFiscal::create([
            'comprobantable_type' => Venta::class, 'comprobantable_id' => $venta->id, 'punto_venta_id' => $pv->id,
            'tipo_comprobante' => $letra, 'numero' => sprintf('0001-%08d', ComprobanteFiscal::withTrashed()->count() + 1), 'estado' => $estado,
            'cae' => $estado === 'aprobado' ? '71234567890000' : null, 'cae_vencimiento' => now()->addDays(10),
        ]);
    }

    /** Mercado Libre simulado: lectura del pack, subida y envío. */
    protected function simularEnvioMl(bool $agente = false): void
    {
        Http::fake(['api.mercadolibre.com/messages/*' => function (Request $r) use ($agente) {
            $n = ++$this->llamadas;

            return match (true) {
                $r->method() === 'GET' => Http::response(['conversation_status' => ['path' => '/packs/1/sellers/1'.($agente ? '/conversations/post_sale_agent' : '')]]),
                str_contains($r->url(), '/messages/attachments') => $this->fallaSubida
                    ? Http::response(['message' => 'archivo inválido'], 400) : Http::response(['id' => "adj-{$n}.pdf"], 201),
                default => $this->fallaMensaje
                    ? Http::response(['message' => 'bloqueada'], 400) : Http::response(['id' => "resp-{$n}"], 201),
            };
        }]);
    }

    /** @return list<Request> pedidos que escriben en Mercado Libre, en orden */
    protected function escrituras(): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'api.mercadolibre.com') && $r->method() !== 'GET')
            ->map(fn ($par) => $par[0])->values()->all();
    }

    protected function gestionFactura(): ?MercadoLibreGestion
    {
        return $this->conversacion->gestiones()->where('tipo', 'factura')->latest('id')->first();
    }
}
