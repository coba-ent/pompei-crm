<?php

namespace Tests\Feature\Bot\FueraHorario;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Rol;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 131 (US3): configurar la respuesta fuera de horario. Sin interruptor propio: sale con el modo Automático (spec 132). */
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
            'espera_minutos' => 15, 'texto' => self::TEXTO,
            'horario' => [1 => [['desde' => '08:30', 'hasta' => '12:00'], ['desde' => '14:00', 'hasta' => '18:00']], 6 => [['desde' => '09:00', 'hasta' => '13:00']]],
        ]);
    }

    public function test_la_pantalla_muestra_la_tarjeta_sin_interruptor_con_los_valores_por_defecto(): void
    {
        $this->get(route('configuracion.mercadolibre.bot'))->assertOk()
            ->assertSee('Respuesta automática fuera de horario')
            ->assertSee('lunes a viernes de 9 a 19 y sábados de 9 a 13')
            ->assertSee('Esa pregunta ya no la puede')
            ->assertSee('Sale sólo con el modo automático')
            ->assertDontSee('id="fh-activa"', false);
    }

    public function test_guarda_y_devuelve_la_vista_previa_sin_tocar_el_modo(): void
    {
        $this->guardar(['activa' => 1])->assertOk() // un "activa" viejo se ignora
            ->assertJsonPath('vista_previa', 'Hola, estamos fuera de horario (lunes de 8:30 a 12 y de 14 a 18 y sábados de 9 a 13). Volvé a preguntar y te contestamos.')
            ->assertJsonPath('mensaje', 'Respuesta fuera de horario guardada (sale sólo con el modo automático; mientras, anota cuándo habría salido).');

        $c = MercadoLibreBotConfiguracion::actual();
        $this->assertSame(MercadoLibreBotConfiguracion::APAGADO, $c->modo());
        $this->assertNull($c->actualizada_en); // no es un cambio de modo
        $this->assertSame(15, $c->esperaFueraHorario());
        $this->assertSame(self::TEXTO, $c->textoFueraHorario());
        $this->assertSame([['08:30', '12:00'], ['14:00', '18:00']], $c->horarioAtencion()[1]);
        $this->assertSame([], $c->horarioAtencion()[2]);

        $c->cambiarModo(MercadoLibreBotConfiguracion::AUTOMATICO, null);
        $this->guardar()->assertJsonPath('mensaje', 'Respuesta fuera de horario guardada.');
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

        $this->assertNull(MercadoLibreBotConfiguracion::actual()->fuera_horario_texto);
    }

    public function test_sin_ser_admin_no_puede(): void
    {
        auth()->user()->roles()->detach();
        $this->guardar()->assertForbidden();
    }
}
