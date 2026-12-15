<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreCuenta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 124, US4 (FR-017, SC-005, SC-006): importación de los últimos N días. */
class ImportarHistorialTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    protected bool $autenticado = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria(admin: false);
    }

    private function fakeMl(): void
    {
        Http::fake([
            'api.mercadolibre.com/questions/search*' => Http::response(['questions' => [
                ['id' => 11, 'item_id' => 'MLA111', 'from' => ['id' => 987], 'text' => '¿Medidas?', 'status' => 'ANSWERED',
                    'date_created' => now()->subDays(2)->toIso8601String(),
                    'answer' => ['text' => '60 x 45 cm.', 'status' => 'ACTIVE', 'date_created' => now()->subDays(2)->addMinutes(5)->toIso8601String()]],
                ['id' => 12, 'item_id' => 'MLA222', 'from' => ['id' => 988], 'text' => '¿Viene en negro?', 'status' => 'UNANSWERED',
                    'date_created' => now()->subDays(5)->toIso8601String()],
                ['id' => 13, 'item_id' => 'MLA333', 'from' => ['id' => 989], 'text' => 'Vieja', 'status' => 'ANSWERED',
                    'date_created' => now()->subDays(40)->toIso8601String()],
            ]]),
            'api.mercadolibre.com/users/*' => Http::response(['nickname' => 'COMPRADOR']),
            'api.mercadolibre.com/messages/packs/3000009/*' => Http::response(['paging' => ['total' => 1], 'messages' => [[
                'id' => 'pm1', 'from' => ['user_id' => 987], 'to' => ['user_id' => 1], 'text' => '¿Cuándo llega?',
                'message_date' => ['created' => now()->subDay()->toIso8601String()],
            ]]]),
            'api.mercadolibre.com/messages/packs/2000005/*' => Http::response(['message' => 'error'], 403),
        ]);
    }

    public function test_importa_preguntas_con_respuestas_y_mensajes_sin_marcar_leidos(): void
    {
        $this->crearOrden(['ml_order_id' => '2000001', 'ml_pack_id' => '3000009', 'fecha_creada' => now()->subDays(3)]);
        $this->crearOrden(['ml_order_id' => '2000002', 'ml_pack_id' => '3000009', 'fecha_creada' => now()->subDays(3)]);
        $this->crearOrden(['ml_order_id' => '2000005', 'fecha_creada' => now()->subDays(4)]);
        $this->crearOrden(['ml_order_id' => '2000009', 'fecha_creada' => now()->subDays(60)]);
        $this->fakeMl();

        $this->artisan('mensajeria:importar-historial', ['--dias' => 30])
            ->expectsOutput('Preguntas: 2 conversaciones / 3 mensajes nuevos. Post-venta: 1 / 1. Consultas fallidas: 1.')
            ->assertSuccessful();

        $this->assertSame('respondida', MercadoLibreConversacion::where('publicacion_id_ml', 'MLA111')->value('estado'));
        $this->assertSame('pendiente', MercadoLibreConversacion::where('publicacion_id_ml', 'MLA222')->value('estado'));
        $this->assertDatabaseMissing('ml_conversaciones', ['publicacion_id_ml' => 'MLA333']);

        // El pack del carrito se lee una sola vez, nunca la orden de hace 60 días, y siempre sin marcar leído.
        $lecturasPack = Http::recorded(fn (Request $r) => str_contains($r->url(), '/messages/packs/'));
        $this->assertCount(2, $lecturasPack);
        foreach ($lecturasPack as [$request]) {
            $this->assertStringContainsString('mark_as_read=false', $request->url());
            $this->assertStringNotContainsString('2000009', $request->url());
        }
    }

    public function test_segunda_corrida_no_crea_nada(): void
    {
        $this->crearOrden(['ml_order_id' => '2000001', 'ml_pack_id' => '3000009', 'fecha_creada' => now()->subDays(3)]);
        $this->fakeMl();

        $this->artisan('mensajeria:importar-historial')->assertSuccessful();

        $this->artisan('mensajeria:importar-historial')
            ->expectsOutput('Preguntas: 0 conversaciones / 0 mensajes nuevos. Post-venta: 0 / 0. Consultas fallidas: 0.')
            ->assertSuccessful();
    }

    public function test_sin_cuenta_conectada_falla(): void
    {
        MercadoLibreCuenta::query()->delete();

        $this->artisan('mensajeria:importar-historial')
            ->expectsOutput('No hay ninguna cuenta de Mercado Libre conectada.')
            ->assertFailed();
    }
}
