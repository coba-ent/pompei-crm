<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use App\Models\Producto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Spec 129 (búsqueda) y spec 136 (pestañas, estado único y orden) de la bandeja. */
class FiltrosBandejaTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
    }

    /** @param array<int, array{0: string, 1: int, 2?: string}> $mensajes origen, hace cuántos minutos y texto */
    private function conversacion(string $apodo, array $mensajes, array $datos = []): MercadoLibreConversacion
    {
        $c = MercadoLibreConversacion::create($datos + [
            'tipo' => 'post_venta', 'comprador_ml_id' => '987', 'comprador_nickname' => $apodo, 'estado' => 'pendiente',
        ]);
        foreach ($mensajes as $i => $m) {
            $c->mensajes()->create(['ml_id' => "$apodo-$i", 'origen' => $m[0], 'texto' => $m[2] ?? 'hola', 'enviado_en' => now()->subMinutes($m[1])]);
        }
        $c->recalcularEstado();
        $c->save();

        return $c;
    }

    private function pedir(array $filtros = [], string $buscar = ''): \Illuminate\Testing\TestResponse
    {
        return $this->getJson('/mensajeria/datatable?'.http_build_query($filtros + [
            'draw' => 1, 'start' => 0, 'length' => 50, 'search' => ['value' => $buscar, 'regex' => 'false'],
            'order' => [['column' => 2, 'dir' => 'desc']],
            'columns' => [
                ['data' => '', 'name' => 'comprador', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'estado', 'name' => 'estado', 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'ultimo_mensaje_en', 'name' => 'ultimo_mensaje_en', 'searchable' => 'false', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ],
        ]))->assertOk();
    }

    /** @return list<string> */
    private function apodos(array $filtros = [], string $buscar = ''): array
    {
        return array_column($this->pedir($filtros, $buscar)->json('data'), 'comprador_nickname');
    }

    public function test_para_responder_primero_y_despues_la_mas_reciente(): void
    {
        // Spec 136: lo que espera a una persona arriba; dentro de cada grupo, el último mensaje manda.
        $this->conversacion('INSISTE', [['negocio', 900], ['comprador', 600], ['comprador', 100]]);
        $this->conversacion('NUEVA', [['comprador', 30]]);
        $this->conversacion('LISTA', [['comprador', 20], ['negocio', 10]]);
        $this->conversacion('VIEJA', [['comprador', 50], ['negocio', 40]]);

        $this->assertSame(['NUEVA', 'INSISTE', 'LISTA', 'VIEJA'], $this->apodos(['pestana' => 'post_venta']));
        $fila = $this->pedir(['pestana' => 'post_venta'])->json('data.0');
        $this->assertSame('para_responder', $fila['estado_bandeja']['clave']);
        $this->assertSame('Te toca responder', $fila['estado_bandeja']['motivo']);
    }

    public function test_pestanas_contadores_y_eleccion(): void
    {
        $this->conversacion('PREGUNTA', [['comprador', 5]], ['tipo' => 'pregunta']);
        $this->conversacion('CONTESTADA', [['comprador', 9], ['negocio', 8]]);
        $this->conversacion('COMPRA', [['comprador', 7]], ['tipo' => 'compra']);

        $this->assertSame(['PREGUNTA'], $this->apodos(['pestana' => 'preguntas']));
        $this->assertSame(['COMPRA', 'CONTESTADA'], $this->apodos(['pestana' => 'post_venta']));
        $this->pedir(['pestana' => 'preguntas'])
            ->assertJsonPath('contadores', ['preguntas' => 1, 'post_venta' => 1, 'reclamos' => 0])
            ->assertJsonPath('pestana_elegida', 'preguntas');

        // Sin pestaña elige la primera con algo para responder: reclamos → post-venta → preguntas.
        $this->pedir()->assertJsonPath('pestana_elegida', 'post_venta');
        // Lo viejo se ignora; una pestaña inválida es como no mandar ninguna.
        $this->pedir(['pestana' => 'x', 'estado' => 'pendiente', 'tipo' => 'pregunta'])->assertJsonPath('pestana_elegida', 'post_venta');
        $this->pedir(['pestana' => 'reclamos'])->assertJsonPath('pestana_elegida', 'reclamos')->assertJsonCount(0, 'data');
    }

    public function test_con_respuesta_del_bot_en_camino_no_queda_para_responder(): void
    {
        $c = $this->conversacion('BOT', [['comprador', 5]]);
        $s = $c->sugerencias()->create(['ml_mensaje_id' => $c->mensajes()->value('id'), 'estado' => 'lista', 'automatica' => 'programada', 'caso' => 'entrega']);

        $this->pedir(['pestana' => 'post_venta'])->assertJsonPath('data.0.estado_bandeja.clave', 'bot_respondiendo')
            ->assertJsonPath('contadores.post_venta', 0);

        $s->update(['automatica' => 'enviada']);
        $c->mensajes()->create(['ml_id' => 'r1', 'origen' => 'negocio', 'texto' => 'listo', 'enviado_en' => now(), 'automatica' => true]);
        $c->recalcularEstado();
        $c->save();
        $this->pedir(['pestana' => 'post_venta'])->assertJsonPath('data.0.estado_bandeja.clave', 'respondio_bot');
    }

    public function test_el_motivo_sale_de_lo_que_decidio_el_bot(): void
    {
        $c = $this->conversacion('PERSONA', [['comprador', 5]]);
        $c->sugerencias()->create(['ml_mensaje_id' => $c->mensajes()->value('id'), 'estado' => 'persona', 'aviso' => 'Este caso lo contesta siempre una persona.']);

        $this->pedir(['pestana' => 'post_venta'])->assertJsonPath('data.0.estado_bandeja.motivo', 'Lo ve una persona: este caso lo contesta siempre una persona');
    }

    public function test_busca_por_orden_carrito_producto_y_texto(): void
    {
        $orden = $this->crearOrden(['ml_order_id' => '2000011111111', 'comprador_nombre' => 'Laura Gómez']);
        $orden->items()->create(['ml_item_id' => 'MLA1', 'titulo' => 'Vanitory 60 blanco', 'cantidad' => 1, 'precio_unitario' => 1, 'total_linea' => 1]);
        $this->conversacion('SIMPLE', [['comprador', 5, 'llega el martes?']], ['ml_orden_id' => $orden->id, 'pack_id_ml' => '2000011111111']);
        $this->crearOrden(['ml_order_id' => '2000022222222', 'ml_pack_id' => '2000099999999']);
        $this->conversacion('CARRITO', [['comprador', 9, 'quiero un cambio'], ['comprador', 4, 'gracias']], ['pack_id_ml' => '2000099999999']);
        $producto = Producto::factory()->create(['nombre' => 'Botiquin triptico 60']);
        $vinculo = MercadoLibrePublicacionProducto::create(['ml_item_id' => 'MLA1353195019', 'producto_id' => $producto->id, 'titulo_ml' => 'Espejo con luz']);
        $this->conversacion('DUDA', [['comprador', 3, 'que medidas tiene?']], ['tipo' => 'pregunta', 'publicacion_id_ml' => 'MLA1353195019', 'ml_publicacion_producto_id' => $vinculo->id]);

        foreach ([
            '2000011111111' => ['SIMPLE'], '#2000011111111' => ['SIMPLE'], 'laura' => ['SIMPLE'], 'vanitory blanco' => ['SIMPLE'],
            '2000022222222' => ['CARRITO'], '2000099999999' => ['CARRITO'], 'cambio' => ['CARRITO'],
            'botiquin' => ['DUDA'], 'luz medidas' => ['DUDA'], 'MLA1353195019' => ['DUDA'], 'duda' => ['DUDA'],
            '60' => ['DUDA', 'SIMPLE'], '2222' => [], 'vanitory luz' => [],
        ] as $texto => $esperado) {
            $pestana = in_array('DUDA', $esperado, true) && ! in_array('SIMPLE', $esperado, true) ? 'preguntas' : 'post_venta';
            $this->assertSame(array_values(array_diff($esperado, $pestana === 'post_venta' ? ['DUDA'] : [])), $this->apodos(['pestana' => $pestana], (string) $texto), "Buscando: $texto");
        }
        // Spec 136: la búsqueda es dentro de la pestaña.
        $this->assertSame([], $this->apodos(['pestana' => 'post_venta'], 'botiquin'));
        $this->assertSame(['DUDA'], $this->apodos(['pestana' => 'preguntas'], '60'));
    }

    public function test_la_pantalla_tiene_tres_pestanas_y_ningun_filtro(): void
    {
        $this->get('/mensajeria')->assertOk()->assertSee('data-pestana="preguntas"', false)->assertSee('data-pestana="post_venta"', false)
            ->assertSee('data-pestana="reclamos"', false)->assertDontSee('Filtros')->assertDontSee('Respondidas')
            ->assertDontSee('Lo que había encontrado el bot');
    }
}
