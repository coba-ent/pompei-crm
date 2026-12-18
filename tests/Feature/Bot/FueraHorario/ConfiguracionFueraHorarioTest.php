<?php

namespace Tests\Feature\Bot\FueraHorario;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Rol;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 131 (US3): configurar y encender la respuesta fuera de horario. */
class ConfiguracionFueraHorarioTest extends TestCase
{
    use RefreshDatabase;

    private const TEXTO = 'Hola, estamos fuera de horario ({horario}). Volvé a preguntar y te contestamos.';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake(['api.argentinadatos.com/*' => Http::response([])]);
        auth()->user()->roles()->attach(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    private function guardar(array $cambios = [])
    {
        return $this->putJson(route('configuracion.mercadolibre.bot.fuera-horario'), $cambios + [
            'activa' => 1, 'espera_minutos' => 15, 'texto' => self::TEXTO,
            'horario' => [1 => [['desde' => '08:30', 'hasta' => '12:00'], ['desde' => '14:00', 'hasta' => '18:00']], 6 => [['desde' => '09:00', 'hasta' => '13:00']]],
        ]);
    }

    public function test_la_pantalla_muestra_la_tarjeta_apagada_con_los_valores_por_defecto(): void
    {
        $this->get(route('configuracion.mercadolibre.bot'))->assertOk()
            ->assertSee('Respuesta automática fuera de horario')
            ->assertSee('lunes a viernes de 9 a 19 y sábados de 9 a 13')
            ->assertSee('Esa pregunta ya no la puede')
            ->assertDontSee('id="fh-activa" checked', false);
    }

    public function test_guarda_y_devuelve_la_vista_previa_y_avisa_si_el_bot_esta_apagado(): void
    {
        $this->guardar()->assertOk()
            ->assertJsonPath('vista_previa', 'Hola, estamos fuera de horario (lunes de 8:30 a 12 y de 14 a 18 y sábados de 9 a 13). Volvé a preguntar y te contestamos.')
            ->assertJsonPath('aviso', 'El bot está apagado: no va a salir nada hasta encenderlo.');

        $c = MercadoLibreBotConfiguracion::actual();
        $this->assertTrue($c->fuera_horario_activa);
        $this->assertSame(15, $c->esperaFueraHorario());
        $this->assertSame(self::TEXTO, $c->textoFueraHorario());
        $this->assertSame([['08:30', '12:00'], ['14:00', '18:00']], $c->horarioAtencion()[1]);
        $this->assertSame([], $c->horarioAtencion()[2]);

        $c->update(['activo' => true]);
        $this->guardar()->assertJsonPath('aviso', null);
    }

    public function test_el_texto_por_defecto_no_se_guarda_como_propio(): void
    {
        $this->guardar(['texto' => config('bot_mensajeria.fuera_horario.texto')])->assertOk();
        $this->assertNull(MercadoLibreBotConfiguracion::actual()->fuera_horario_texto);
    }

    public function test_rechazos(): void
    {
        $this->guardar(['horario' => [1 => [['desde' => '19:00', 'hasta' => '09:00']]]])->assertStatus(422)->assertJsonValidationErrors('horario.1.0.hasta');
        $this->guardar(['horario' => [1 => [['desde' => '09:00', 'hasta' => '13:00'], ['desde' => '12:00', 'hasta' => '18:00']]]])->assertStatus(422)->assertJsonValidationErrors('horario.1.1.desde');
        $this->guardar(['horario' => [1 => [['desde' => '9', 'hasta' => '13:00']]]])->assertStatus(422)->assertJsonValidationErrors('horario.1.0.desde');
        $this->guardar(['espera_minutos' => 0])->assertStatus(422)->assertJsonValidationErrors('espera_minutos');
        $this->guardar(['espera_minutos' => 121])->assertStatus(422)->assertJsonValidationErrors('espera_minutos');
        foreach (['Llamanos al 11 4444 5555', 'Escribinos a ventas@pompei.com', 'Mirá www.pompei.com.ar'] as $texto) {
            $this->guardar(['texto' => $texto])->assertStatus(422)->assertJsonValidationErrors('texto');
        }
        $this->guardar(['texto' => str_repeat('a', 2001)])->assertStatus(422)->assertJsonValidationErrors('texto');

        $this->assertFalse(MercadoLibreBotConfiguracion::actual()->fuera_horario_activa);
    }

    public function test_sin_ser_admin_no_puede(): void
    {
        auth()->user()->roles()->detach();
        $this->guardar()->assertForbidden();
    }
}
