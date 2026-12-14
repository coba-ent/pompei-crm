<?php

namespace Tests\Feature\Calendario;

use App\Models\Cliente;
use App\Models\Planificacion;
use App\Models\Rol;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 14/12/2026 (pedido de Tania): abrir el chat de WhatsApp del cliente desde el Calendario (link wa.me). */
class CalendarioWhatsappTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    private function planificar(Cliente ...$clientes): Planificacion
    {
        $p = Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-15', 'estado' => 'pendiente']);
        $p->ventas()->sync(collect($clientes)->map(fn ($c) => Venta::factory()->create(['cliente_id' => $c->id])->id));

        return $p;
    }

    private function chats(): array
    {
        return $this->getJson(route('calendario.eventos', ['start' => '2026-12-01', 'end' => '2027-01-01']))
            ->assertOk()->json('0.extendedProps.whatsapp');
    }

    public function test_toma_el_telefono_escrito_en_el_nombre(): void
    {
        $p = $this->planificar(Cliente::factory()->create(['nombre' => 'TANIA 1157822317', 'nombre_pila' => null, 'telefono' => null, 'telefono_celular' => null]));

        $esperado = ['nombre' => 'Tania', 'telefono' => '+5491157822317', 'url' => 'https://wa.me/5491157822317'];
        $this->assertSame([$esperado], $this->chats());
        $this->getJson(route('planificaciones.detalle', $p))->assertJsonPath('ventas.0.whatsapp', $esperado);
    }

    public function test_un_chat_por_cliente_aunque_tenga_varias_ventas(): void
    {
        $ana = Cliente::factory()->create(['telefono_celular' => '11 5555-6666']);
        $luis = Cliente::factory()->create(['telefono_celular' => '249 15 401-5745']);
        $this->planificar($ana, $ana, $luis);

        $this->assertEqualsCanonicalizing(
            ['https://wa.me/5491155556666', 'https://wa.me/5492494015745'],
            array_column($this->chats(), 'url'),
        );
    }

    public function test_sin_telefono_seguro_no_ofrece_link(): void
    {
        $p = $this->planificar(Cliente::factory()->create(['nombre' => 'Ana', 'telefono' => '15 5555-6666', 'telefono_celular' => null]));

        $this->assertSame([], $this->chats());
        $this->getJson(route('planificaciones.detalle', $p))->assertJsonPath('ventas.0.whatsapp', null);
    }
}
