<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreGestion;
use App\Models\Integraciones\MercadoLibreOrden;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Spec 126 (T026): las gestiones en la bandeja y en Ventas. */
class GestionesTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
    }

    private function gestion(string $pack = '555000111', string $tipo = 'factura', string $estado = 'abierta'): MercadoLibreGestion
    {
        $conversacion = MercadoLibreConversacion::firstOrCreate(['pack_id_ml' => $pack], [
            'tipo' => 'post_venta', 'comprador_ml_id' => '987', 'estado' => 'respondida', 'ultimo_mensaje_en' => now(),
        ]);

        return $conversacion->gestiones()->create(['tipo' => $tipo, 'detalle' => 'necesito <b>factura</b> A', 'estado' => $estado]);
    }

    private function usuarioCon(string ...$permisos): User
    {
        $rol = Rol::create(['nombre' => 'Rol '.implode(',', $permisos)]);
        foreach ($permisos as $codigo) {
            $rol->permisos()->attach(Permiso::updateOrCreate(['codigo' => $codigo], ['descripcion' => $codigo, 'modulo' => strtok($codigo, '.')])->id);
        }
        $usuario = User::factory()->create();
        $usuario->roles()->attach($rol->id);

        return $usuario;
    }

    /** Número propio: el de la factory es al azar y puede repetirse. */
    private function venta(): Venta
    {
        return Venta::factory()->create(['nro_comprobante' => sprintf('0001-%08d', Venta::count() + 1)]);
    }

    /** @return array<int, string> html de la columna N° por id de venta */
    private function listado(): array
    {
        return collect($this->getJson(route('ventas.data', ['draw' => 1, 'start' => 0, 'length' => 50]))->assertOk()->json('data'))
            ->mapWithKeys(fn ($f) => [(int) $f['id'] => $f['id']])->all();
    }

    public function test_resolver_y_reabrir_con_permiso_de_responder(): void
    {
        $g = $this->gestion();
        $url = route('mensajeria.gestiones.update', $g);

        $this->actingAs($this->usuarioCon('mensajeria.ver'));
        $this->patchJson($url, ['estado' => 'resuelta'])->assertForbidden();

        $this->actingAs($usuario = $this->usuarioCon('mensajeria.ver', 'mensajeria.responder'));
        $this->patchJson($url, ['estado' => 'descartada'])->assertStatus(422);
        $this->patchJson($url, ['estado' => 'resuelta'])->assertOk()
            ->assertJsonPath('gestion.estado', 'resuelta')->assertJsonPath('gestion.cerrada_por', $usuario->name);
        $this->patchJson($url, ['estado' => 'abierta'])->assertOk()->assertJsonPath('gestion.cerrada_por', null);

        $g->update(['estado' => 'descartada']);
        $this->patchJson($url, ['estado' => 'abierta'])->assertStatus(422)
            ->assertJsonPath('message', 'Esta gestión se descartó, no se puede cambiar.');
    }

    public function test_filtro_y_etiquetas_en_la_bandeja(): void
    {
        $this->gestion('1', 'factura');
        $this->gestion('1', 'cambio');
        $this->gestion('2', 'factura', 'resuelta');

        $filas = fn (array $q) => collect($this->getJson('/mensajeria/datatable?'.http_build_query(['pestana' => 'post_venta', 'draw' => 1, 'start' => 0, 'length' => 50] + $q))
            ->assertOk()->json('data'))->mapWithKeys(fn ($f) => [$f['pack_id_ml'] => array_column($f['gestiones'], 'tipo')])->all();

        $this->assertEquals(['1' => ['factura', 'cambio'], '2' => []], $filas([]));
        // Spec 136: ya no hay filtro de gestión, el parámetro se ignora.
        $this->assertEquals(['1' => ['factura', 'cambio'], '2' => []], $filas(['gestion' => 1]));
    }

    public function test_la_lista_muestra_el_ultimo_mensaje(): void
    {
        $c = $this->gestion()->conversacion;
        foreach (['Hola' => 5, 'necesito factura' => 1] as $texto => $minutos) {
            $c->mensajes()->create(['ml_id' => $texto, 'origen' => 'comprador', 'texto' => $texto, 'enviado_en' => now()->subMinutes($minutos)]);
        }

        $this->getJson('/mensajeria/datatable?pestana=post_venta&draw=1&start=0&length=10')->assertOk()->assertJsonPath('data.0.ultimo_mensaje', 'necesito factura');
    }

    public function test_la_venta_creada_despues_muestra_la_gestion_y_no_cambia(): void
    {
        $g = $this->gestion();
        $orden = $this->crearOrden(); // ml_order_id = pack de la conversación
        $this->listado();
        $venta = $this->venta();
        $orden->update(['venta_id' => $venta->id]);
        $antes = $venta->fresh()->getAttributes();

        $this->assertStringContainsString($g->etiqueta(), $this->listado()[$venta->id]);
        $this->get(route('ventas.show', $venta))->assertOk()
            ->assertSee($g->etiqueta())
            ->assertSee('necesito <b>factura</b> A') // escapado
            ->assertSee(route('mensajeria.gestiones.update', $g), false);

        $this->patchJson(route('mensajeria.gestiones.update', $g), ['estado' => 'resuelta'])->assertOk();
        $this->assertStringNotContainsString($g->etiqueta(), $this->listado()[$venta->id]);
        $this->get(route('ventas.show', $venta))->assertOk()->assertDontSee('js-gestion-ml', false);
        $this->assertSame($antes, $venta->fresh()->getAttributes());
    }

    public function test_un_carrito_avisa_en_todas_sus_ventas_y_en_ninguna_otra(): void
    {
        $g = $this->gestion('3000009', 'cambio');
        $ventas = collect([1, 2, 3])->map(fn () => $this->venta());
        foreach (['3000009', '3000009', '3000010'] as $i => $pack) {
            $this->crearOrden(['ml_order_id' => '200000'.$i, 'ml_pack_id' => $pack, 'venta_id' => $ventas[$i]->id]);
        }

        $con = array_keys(array_filter($this->listado(), fn ($html) => str_contains($html, $g->etiqueta())));
        $this->assertEqualsCanonicalizing([$ventas[0]->id, $ventas[1]->id], $con);
    }

    public function test_el_listado_de_ventas_no_consulta_gestiones_por_cada_fila(): void
    {
        $contar = function (int $ventas): int {
            for ($i = 0; $i < $ventas; $i++) {
                $n = MercadoLibreOrden::count() + 1;
                $this->gestion((string) (9000 + $n));
                $this->crearOrden(['ml_order_id' => (string) (9000 + $n), 'venta_id' => $this->venta()->id]);
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->listado();
            DB::disableQueryLog();

            return collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'ml_gestiones'))->count();
        };

        $this->assertSame(1, $contar(1));
        $this->assertSame(1, $contar(6));
    }
}
