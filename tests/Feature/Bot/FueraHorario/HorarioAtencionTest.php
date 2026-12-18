<?php

namespace Tests\Feature\Bot\FueraHorario;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Services\MercadoLibre\Bot\FueraHorario\HorarioAtencion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 131 (T007): cuándo se está fuera del horario de atención y cómo se dice en palabras. */
class HorarioAtencionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        if ($this->name() === 'test_fuente_de_feriados_caida_cuenta_como_dia_normal') {
            Http::fake(['api.argentinadatos.com/*' => Http::response('caído', 500)]);

            return;
        }
        Http::fake(['api.argentinadatos.com/*' => Http::response([
            ['fecha' => '2026-12-25', 'tipo' => 'inamovible', 'nombre' => 'Navidad'],
            ['fecha' => '2026-12-07', 'tipo' => 'puente', 'nombre' => 'Puente turístico'],
        ])]);
    }

    private function fuera(string $momentoArgentina, ?array $horario = null): bool
    {
        $h = app(HorarioAtencion::class);

        return ($horario ? $h->con($horario) : $h)->fueraDeHorario(CarbonImmutable::parse($momentoArgentina, 'America/Argentina/Buenos_Aires'));
    }

    public function test_horario_por_defecto_y_bordes(): void
    {
        // 15/12/2026 es martes; 19/12 sábado; 20/12 domingo.
        $this->assertTrue($this->fuera('2026-12-15 08:59'));
        $this->assertFalse($this->fuera('2026-12-15 09:00'));
        $this->assertFalse($this->fuera('2026-12-15 18:59'));
        $this->assertTrue($this->fuera('2026-12-15 19:00'));
        $this->assertTrue($this->fuera('2026-12-15 23:45'));
        $this->assertFalse($this->fuera('2026-12-19 12:00'));
        $this->assertTrue($this->fuera('2026-12-19 13:00'));
        $this->assertTrue($this->fuera('2026-12-20 11:00'));
    }

    public function test_feriado_si_puente_no(): void
    {
        $this->assertTrue($this->fuera('2026-12-25 11:00'));   // viernes feriado
        $this->assertFalse($this->fuera('2026-12-07 11:00'));  // lunes puente: se atiende
    }

    public function test_fuente_de_feriados_caida_cuenta_como_dia_normal(): void
    {
        $this->assertFalse($this->fuera('2026-12-25 11:00'));
        $this->assertFalse($this->fuera('2026-12-25 12:00'));
        Http::assertSentCount(1); // la falla se recuerda una hora
    }

    public function test_un_momento_en_utc_se_mira_en_hora_argentina(): void
    {
        // 15/12 22:30 UTC = 19:30 en Argentina: fuera de horario.
        $this->assertTrue(app(HorarioAtencion::class)->fueraDeHorario(CarbonImmutable::parse('2026-12-15 22:30:00', 'UTC')));
        // 15/12 12:30 UTC = 9:30 en Argentina: en horario.
        $this->assertFalse(app(HorarioAtencion::class)->fueraDeHorario(CarbonImmutable::parse('2026-12-15 12:30:00', 'UTC')));
    }

    public function test_franja_partida_y_horario_guardado(): void
    {
        $partido = [1 => [['09:00', '12:30'], ['15:00', '19:00']], 2 => [], 3 => [], 4 => [], 5 => [], 6 => [], 7 => []];
        $this->assertTrue($this->fuera('2026-12-14 13:00', $partido));
        $this->assertFalse($this->fuera('2026-12-14 15:00', $partido));

        MercadoLibreBotConfiguracion::actual()->update(['horario_atencion' => $partido]);
        $this->assertTrue($this->fuera('2026-12-15 11:00')); // martes sin franjas
    }

    public function test_en_palabras(): void
    {
        $this->assertSame('lunes a viernes de 9 a 19 y sábados de 9 a 13', app(HorarioAtencion::class)->enPalabras());

        $this->assertSame(
            'lunes a jueves de 9 a 12:30 y de 15 a 19, viernes de 9 a 18 y sábado y domingo de 10 a 13',
            app(HorarioAtencion::class)->con([
                1 => [['09:00', '12:30'], ['15:00', '19:00']], 2 => [['09:00', '12:30'], ['15:00', '19:00']],
                3 => [['09:00', '12:30'], ['15:00', '19:00']], 4 => [['09:00', '12:30'], ['15:00', '19:00']],
                5 => [['09:00', '18:00']], 6 => [['10:00', '13:00']], 7 => [['10:00', '13:00']],
            ])->enPalabras()
        );
    }
}
