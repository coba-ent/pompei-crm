<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\User;
use App\Services\MercadoLibre\Mensajeria\NotificacionesMensajes;
use App\Support\Monitoreo\Alertas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Campanita de mensajes de Mercado Libre (15/12/2026). */
class NotificacionesMensajesTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
        $this->prepararMensajeria();
    }

    private function conversacion(string $comprador, string $texto = 'hola', string $fecha = '2026-12-15 14:00:00', string $tipo = 'post_venta'): MercadoLibreConversacion
    {
        $c = MercadoLibreConversacion::create([
            'tipo' => $tipo, 'comprador_ml_id' => $comprador, 'comprador_nickname' => $comprador,
            'pack_id_ml' => 'P'.$comprador, 'estado' => 'pendiente',
        ]);
        $this->escribe($c, $texto, $fecha);

        return $c;
    }

    private function escribe(MercadoLibreConversacion $c, string $texto, string $fecha, string $origen = 'comprador'): MercadoLibreMensaje
    {
        $m = $c->mensajes()->create(['ml_id' => uniqid('n', true), 'origen' => $origen, 'texto' => $texto, 'enviado_en' => $fecha]);
        $c->recalcularEstado();
        $c->save();

        return $m;
    }

    private function campanita(): array
    {
        return $this->getJson('/mensajeria/notificaciones')->assertOk()->json();
    }

    public function test_una_por_conversacion_pendiente_con_el_ultimo_mensaje_y_la_mas_nueva_primero(): void
    {
        $ana = $this->conversacion('ANA', 'hola', '2026-12-15 13:00:00');
        $this->conversacion('BETO', '¿tenés stock?', '2026-12-15 14:00:00', 'pregunta');
        $this->escribe($ana, "me pasás\nla factura?", '2026-12-15 14:30:00');

        $d = $this->campanita();
        $this->assertSame(2, $d['sinLeer']);
        $this->assertSame([['ANA', 'me pasás la factura?', 'post_venta'], ['BETO', '¿tenés stock?', 'pregunta']],
            array_map(fn ($i) => [$i['comprador'], $i['texto'], $i['tipo']], $d['items']));
        $this->assertSame('2026-12-15T14:30:00.000000Z', $d['items'][0]['enviado_en']);
    }

    public function test_lo_viejo_y_lo_contestado_no_avisan(): void
    {
        $this->conversacion('VIEJO', fecha: '2026-11-01 10:00:00');
        $c = $this->conversacion('ANA');
        $this->escribe($c, 'sí', '2026-12-15 14:10:00', 'negocio');

        $this->assertSame([0, []], [$this->campanita()['sinLeer'], $this->campanita()['items']]);
    }

    public function test_lo_que_ya_habia_llegado_al_activarla_no_avisa(): void
    {
        MercadoLibreConfiguracion::actual()->update(['avisar_mensajes_desde' => '2026-12-15 14:30:00']);
        $ana = $this->conversacion('ANA', fecha: '2026-12-15 14:00:00');
        $this->assertSame([], $this->campanita()['items']);

        $this->escribe($ana, '¿me contestan?', '2026-12-15 14:40:00');
        $this->assertSame(1, $this->campanita()['sinLeer']);
    }

    public function test_abrir_la_conversacion_la_deja_leida_y_un_mensaje_nuevo_la_vuelve_a_avisar(): void
    {
        $ana = $this->conversacion('ANA');
        $this->conversacion('BETO');

        $this->postJson('/mensajeria/notificaciones/leer', ['conversacion' => $ana->id])->assertOk()->assertJson(['sinLeer' => 1]);
        $this->assertSame(['ANA' => true, 'BETO' => false], collect($this->campanita()['items'])->pluck('leida', 'comprador')->sortKeys()->all());

        $this->escribe($ana, '¿y?', '2026-12-15 14:50:00');
        $this->assertSame(2, $this->campanita()['sinLeer']);
    }

    public function test_marcar_todas_no_da_por_leido_lo_que_entro_despues_y_es_por_usuario(): void
    {
        $this->conversacion('ANA');
        $claves = array_column($this->campanita()['items'], 'clave');
        $this->conversacion('BETO');

        $this->postJson('/mensajeria/notificaciones/leer', ['claves' => [...$claves, 'mensaje:999999', 'reposicion:1']])->assertJson(['sinLeer' => 1]);
        $this->assertDatabaseCount('notificaciones_leidas', 1);

        $this->assertSame(2, app(NotificacionesMensajes::class)->para(User::factory()->create()->id)['sinLeer']);
    }

    public function test_al_contestar_se_va_y_su_marca_se_limpia_sin_tocar_las_de_monitoreo(): void
    {
        $ana = $this->conversacion('ANA');
        DB::table('notificaciones_leidas')->insert(['user_id' => auth()->id(), 'clave' => 'reposicion:1', 'leida_en' => now()]);
        $this->postJson('/mensajeria/notificaciones/leer', ['conversacion' => $ana->id]);
        $this->escribe($ana, 'listo', '2026-12-15 14:50:00', 'negocio');

        $beto = $this->conversacion('BETO');
        $this->postJson('/mensajeria/notificaciones/leer', ['conversacion' => $beto->id])->assertJson(['sinLeer' => 0]);
        $this->assertCount(2, $marcas = DB::table('notificaciones_leidas')->pluck('clave'));
        $this->assertContains('reposicion:1', $marcas);

        // Y Monitoreo limpia las suyas sin borrar las de los mensajes.
        app(Alertas::class)->notificaciones((int) auth()->id());
        $this->assertSame(0, $this->campanita()['sinLeer']);
    }

    public function test_exige_permiso_y_la_campanita_sale_en_todas_las_pantallas(): void
    {
        $this->get('/mensajeria')->assertOk()->assertSee('notif-mensajes-toggle')->assertSee('MensajesTopbarConfig', false);

        auth()->user()->roles()->detach();
        auth()->user()->refresh();
        $this->getJson('/mensajeria/notificaciones')->assertForbidden();
        $this->postJson('/mensajeria/notificaciones/leer', ['claves' => []])->assertForbidden();
    }
}
