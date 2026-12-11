<?php

namespace Tests\Feature\Agenda;

use App\Models\AgendaBloqueo;
use App\Models\Rol;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 123, US3 — feriados nacionales vía la API pública (con Http::fake). */
class FeriadosNacionalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
        Cache::flush();
    }

    public function test_lista_con_tipos_y_ya_bloqueado(): void
    {
        Http::fake(['api.argentinadatos.com/*' => Http::response([
            ['fecha' => '2027-01-01', 'tipo' => 'inamovible', 'nombre' => 'Año nuevo'],
            ['fecha' => '2027-03-22', 'tipo' => 'puente', 'nombre' => 'Puente turístico no laborable'],
        ])]);
        AgendaBloqueo::create(['fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-01', 'motivo' => 'Año nuevo']);

        $resp = $this->getJson(route('calendario.feriados', ['anio' => 2027]))->assertOk();

        $this->assertSame(['2027-01-01', '2027-03-22'], array_column($resp->json('feriados'), 'fecha'));
        $this->assertTrue($resp->json('feriados.0.ya_bloqueado'));
        $this->assertFalse($resp->json('feriados.1.ya_bloqueado'));
        $this->assertSame('puente', $resp->json('feriados.1.tipo'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/feriados/2027'));
    }

    public function test_cargar_sin_duplicar(): void
    {
        AgendaBloqueo::create(['fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-01', 'motivo' => 'Año nuevo']);

        $this->postJson(route('calendario.bloqueos.feriados'), ['feriados' => [
            ['fecha' => '2027-01-01', 'nombre' => 'Año nuevo'],
            ['fecha' => '2027-02-08', 'nombre' => 'Carnaval'],
        ]])->assertOk()->assertJsonPath('creados', 1)->assertJsonPath('salteados', 1);

        $carnaval = AgendaBloqueo::where('motivo', 'Carnaval')->firstOrFail();
        $this->assertSame('feriado_nacional', $carnaval->origen);
        $this->assertTrue($carnaval->esTodoElDia());
    }

    public function test_si_la_fuente_falla_avisa(): void
    {
        Http::fake(['api.argentinadatos.com/*' => Http::response('caído', 500)]);

        $this->getJson(route('calendario.feriados', ['anio' => 2027]))->assertStatus(502)->assertJsonPath('ok', false);
    }
}
