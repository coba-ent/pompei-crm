<?php

namespace Tests\Feature\Bot;

use App\Services\MercadoLibre\Bot\Laboratorio\ArmadorDeTandas;
use App\Services\MercadoLibre\Bot\Laboratorio\DatosExamen;
use App\Services\MercadoLibre\Bot\Laboratorio\ExamenBot;
use App\Services\MercadoLibre\Bot\MensajeTanda;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 125 — tandas, examen y comandos del laboratorio con datos inventados (T013, T019, T022, T023). */
class ExamenBotTest extends TestCase
{
    use IaFalsa;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarBot();
        $this->iaQueResponde(['factura' => ['factura', 0.95], 'timbre' => ['entrega', 0.9], 'blanco' => ['equivocado', 0.9], 'lo quiero cambiar' => ['factura', 0.95]]);
        $this->dir = storage_path('framework/testing/bot-'.uniqid());
        File::ensureDirectoryExists($this->dir);
        config(['bot_mensajeria.laboratorio.ruta_datos' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function m(string $de, string $texto, string $hora, bool $adjunto = false): MensajeTanda
    {
        return new MensajeTanda($de, $texto, $adjunto, CarbonImmutable::parse("2026-10-01 {$hora}"));
    }

    public function test_armado_de_tandas(): void
    {
        $tandas = (new ArmadorDeTandas())->armar([
            $this->m('comprador', '', '10:00', true),
            $this->m('comprador', 'llegó roto', '10:01'),
            $this->m('comprador', 'cómo hacemos', '10:05'),
            $this->m('comprador', 'aguardo', '10:20'),          // 15 min después: otra tanda
            $this->m('negocio', 'confirmanos la dirección', '11:00'),
            $this->m('comprador', 'calle falsa 123', '11:02'), // después de Pompei: otra tanda
        ]);

        $this->assertCount(3, $tandas);
        $this->assertCount(3, $tandas[0]['tanda']->mensajes);
        $this->assertFalse($tandas[0]['humano_reciente']);
        $this->assertTrue($tandas[1]['foto_previa']);
        $this->assertTrue($tandas[2]['humano_reciente']);
        $this->assertCount(5, $tandas[2]['previos']);
        $this->assertSame([], (new ArmadorDeTandas())->armar([$this->m('negocio', 'gracias por tu compra', '09:00')]));
    }

    private function escribirDatos(array $conversaciones, array $contexto = []): void
    {
        $lineas = [];
        $etiquetas = [];
        foreach ($conversaciones as $pack => [$etqs, $mensajes]) {
            $lineas[] = json_encode(['tipo' => 'post_venta', 'pack' => (string) $pack, 'mensajes' => array_map(
                fn ($m) => ['de' => $m[0], 'texto' => $m[1], 'fecha' => "2026-10-01T{$m[2]}:00Z", 'adjunto' => false], $mensajes)]);
            $etiquetas[$pack] = $etqs;
        }
        array_unshift($lineas, json_encode(['tipo' => 'pregunta', 'texto' => 'se ignora']));
        File::put($this->dir.'/historial.jsonl', implode("\n", $lineas));
        File::put($this->dir.'/etiquetas.json', json_encode($etiquetas));
        if ($contexto) {
            File::put($this->dir.'/contexto.json', json_encode($contexto));
        }
    }

    public function test_examen_puntua_aciertos_y_errores_graves(): void
    {
        $this->escribirDatos([
            '1' => [['factura'], [['comprador', 'necesito factura A', '10:00']]],
            '2' => [['entrega'], [['comprador', 'no anda el timbre', '10:00']]],
            '3' => [['aviso_negocio'], [['negocio', 'gracias por tu compra', '10:00']]],
            '4' => [['equivocado'], [['comprador', 'me mandaron blanco', '10:00']]],
            '5' => [['cambio_modelo'], [['comprador', 'lo quiero cambiar', '10:00']]], // la IA (fake) dice factura → GRAVE
        ], ['1' => ['envio' => 'cadeteria'], '2' => ['envio' => null]]);

        $r = app(ExamenBot::class)->correr(DatosExamen::cargar($this->dir));

        $this->assertSame(5, $r['conversaciones']);
        $this->assertSame(4, $r['aciertos']);   // 2 cuenta como detectada sin contexto
        $this->assertSame(1, $r['graves']);
        $this->assertSame(1, $r['sin_contexto']);
        $this->assertFalse($r['aprobado']);
        $this->assertTrue(collect($r['resultados'])->firstWhere('numero', 5)['grave']);
    }

    public function test_un_solo_grave_desaprueba_aunque_el_porcentaje_sea_alto(): void
    {
        $convs = [];
        for ($i = 1; $i <= 30; $i++) {
            $convs[(string) $i] = [['factura'], [['comprador', 'necesito factura', '10:00']]];
        }
        $convs['31'] = [['cambio_modelo', 'factura'], [['comprador', 'necesito factura', '10:00']]]; // acierto
        $convs['32'] = [['cambio_modelo'], [['comprador', 'lo quiero cambiar', '10:00']]];          // grave
        $this->escribirDatos($convs);

        $r = app(ExamenBot::class)->correr(DatosExamen::cargar($this->dir));

        $this->assertGreaterThanOrEqual(95, $r['porcentaje']);
        $this->assertSame(1, $r['graves']);
        $this->assertFalse($r['aprobado']);
    }

    public function test_tope_de_costo_corta_la_corrida(): void
    {
        $convs = [];
        for ($i = 1; $i <= 5; $i++) {
            $convs[(string) $i] = [['factura'], [['comprador', 'necesito factura', '10:00']]];
        }
        $this->escribirDatos($convs);

        $r = app(ExamenBot::class)->correr(DatosExamen::cargar($this->dir), tope: 0.002);

        $this->assertTrue($r['cortado_por_tope']);
        $this->assertSame(2, $r['conversaciones']);
        $this->assertFalse($r['aprobado']);
    }

    public function test_comando_sin_datos_no_gasta(): void
    {
        $this->artisan('mensajeria:bot-examen', ['--ruta' => $this->dir.'/vacia'])->assertExitCode(1);
        $this->artisan('mensajeria:bot-examen')->expectsOutputToContain('historial.jsonl')->assertExitCode(1);

        Http::assertNothingSent();
    }

    public function test_comando_examen_guarda_reporte_y_fallidas(): void
    {
        $this->escribirDatos([
            '1' => [['factura'], [['comprador', 'necesito factura', '10:00']]],
            '2' => [['cambio_modelo'], [['comprador', 'lo quiero cambiar', '10:00']]],
        ]);

        $this->artisan('mensajeria:bot-examen')->expectsOutputToContain('NO APROBADO')->assertExitCode(2);
        $this->assertCount(1, File::glob($this->dir.'/reportes/examen-*.json'));

        $this->travel(2)->seconds();
        $this->artisan('mensajeria:bot-examen', ['--fallidas' => true])->expectsOutputToContain('1 conversaciones')->assertExitCode(2);
    }

    public function test_comando_probar(): void
    {
        $this->artisan('mensajeria:bot-probar', ['mensaje' => ['necesito factura A'], '--json' => true])
            ->expectsOutputToContain('"caso_detectado": "factura"')->assertExitCode(0);

        $this->artisan('mensajeria:bot-probar', ['mensaje' => ['estoy hasta las 17, no anda el timbre'], '--envio' => 'cadeteria'])
            ->expectsOutputToContain('cadetería')->assertExitCode(0);

        config(['bot_mensajeria.ia.api_key' => '']);
        Http::fake();
        $this->artisan('mensajeria:bot-probar', ['mensaje' => ['necesito factura']])
            ->expectsOutputToContain('OPENROUTER_API_KEY')->assertExitCode(1);
    }
}
