<?php

namespace Tests\Feature\Integraciones;

use App\Enums\MercadoLibre\EstadoConexion;
use App\Models\Deposito;
use App\Models\Integraciones\MercadoLibreConfiguracion;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use App\Models\Producto;
use App\Models\Rol;
use App\Services\MercadoLibre\SincronizadorStock;
use App\Support\Monitoreo\Alertas;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Publicaciones finalizadas en Mercado Libre (30/12/2026): ML no acepta cambios en una publicación
 * "closed". El CRM la marca como finalizada, deja de intentar y no la cuenta como error en Monitoreo.
 */
class PublicacionesFinalizadasMlTest extends TestCase
{
    use RefreshDatabase;

    protected Deposito $deposito;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true]);
        auth()->user()->roles()->attach($admin->id);


        MercadoLibreConfiguracion::actual()->update([
            'client_id' => '123456789012', 'client_secret' => 'clave-secreta-de-prueba-32chars', 'site_id' => 'MLA',
            'modo_solo_lectura' => false,
        ]);
        MercadoLibreCuenta::create([
            'ml_user_id' => 1, 'nickname' => 'CUENTA', 'site_id' => 'MLA',
            'estado' => EstadoConexion::Conectada->value, 'access_token' => 'atk', 'refresh_token' => 'rtk',
            'token_expira_en' => now()->addHours(3), 'vinculada_en' => now(),
        ]);

        $this->deposito = Deposito::create(['nombre' => 'Principal', 'activo' => true]);
    }

    private function crearVinculoConStock(string $mlItemId = 'MLA1'): array
    {
        $producto = Producto::factory()->create(['tipo' => 'producto']);
        $vinculo = MercadoLibrePublicacionProducto::create(['ml_item_id' => $mlItemId, 'producto_id' => $producto->id, 'stock_pendiente' => true]);
        app(StockService::class)->ajustar($producto, null, $this->deposito, 5, 'carga inicial');

        return [$vinculo, $producto];
    }

    private function fakeMl(string $mensaje): void
    {
        Http::fake(['api.mercadolibre.com/*' => Http::response(['message' => $mensaje, 'error' => 'bad_request', 'status' => 400], 400)]);
    }

    public function test_publicacion_cerrada_queda_finalizada_y_sin_error(): void
    {
        [$vinculo] = $this->crearVinculoConStock();
        $this->fakeMl('Cannot update item MLA1 [status:closed, has_bids:true]');

        app(SincronizadorStock::class)->ejecutar();

        $vinculo->refresh();
        $this->assertNotNull($vinculo->finalizada_en);
        $this->assertNull($vinculo->stock_error);
        $this->assertFalse($vinculo->stock_pendiente);
        $this->assertSame(0, app(Alertas::class)->queryPublicacionesFallando()->count());
    }

    public function test_publicacion_finalizada_no_se_vuelve_a_llamar(): void
    {
        [$vinculo] = $this->crearVinculoConStock();
        $vinculo->update(['finalizada_en' => now()->subDay(), 'stock_pendiente' => true]);
        Http::fake();

        app(SincronizadorStock::class)->ejecutar();
        app(SincronizadorStock::class)->sincronizarTodos();

        Http::assertNothingSent();
    }

    public function test_publicacion_inactiva_sigue_contando_como_error(): void
    {
        [$vinculo] = $this->crearVinculoConStock();
        $this->fakeMl('Cannot update item MLA1 [status:inactive, has_bids:true]');

        app(SincronizadorStock::class)->ejecutar();

        $vinculo->refresh();
        $this->assertNull($vinculo->finalizada_en);
        $this->assertNotNull($vinculo->stock_error);
        $this->assertSame(1, app(Alertas::class)->queryPublicacionesFallando()->count());
    }

    public function test_detecta_el_texto_de_finalizada(): void
    {
        $this->assertTrue(MercadoLibrePublicacionProducto::errorDeFinalizada('Cannot update item MLA761439243 [status:closed, has_bids:true]'));
        $this->assertTrue(MercadoLibrePublicacionProducto::errorDeFinalizada('Cannot update item MLA3979144436 [status:closed, has_bids:false]'));
        $this->assertFalse(MercadoLibrePublicacionProducto::errorDeFinalizada('Cannot update item MLA818520217 [status:inactive, has_bids:true]'));
        $this->assertFalse(MercadoLibrePublicacionProducto::errorDeFinalizada(null));
    }
}
