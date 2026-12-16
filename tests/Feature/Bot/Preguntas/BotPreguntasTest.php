<?php

namespace Tests\Feature\Bot\Preguntas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 128 (US4): el laboratorio por comando no guarda ni envía nada. */
class BotPreguntasTest extends TestCase
{
    use PreparaPregunta, RefreshDatabase;

    private string $ruta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPregunta();
        $this->ruta = sys_get_temp_dir().'/bot-preguntas-'.uniqid();
        File::makeDirectory($this->ruta);
        File::put($this->ruta.'/publicaciones.jsonl', json_encode($this->leido([], [
            self::contestada('¿Ancho?', 'RESPUESTA-QUE-NO-PUEDE-VER', '2026-11-10T12:00:00.000Z'),
        ])));
        $fila = fn (string $id, string $texto, ?string $respuesta) => json_encode(['tipo' => 'pregunta', 'id' => $id, 'item_id' => 'MLA500',
            'comprador' => $id, 'texto' => $texto, 'respuesta' => $respuesta, 'fecha' => '2026-11-10T11:00:00.000Z']);
        File::put($this->ruta.'/historial.jsonl', implode("\n", [
            $fila('1', '¿Ancho?', 'RESPUESTA-QUE-NO-PUEDE-VER'), $fila('2', 'muchas gracias', 'A vos'), $fila('3', '¿Alto?', null),
        ]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->ruta);
        parent::tearDown();
    }

    public function test_el_examen_no_le_muestra_a_la_ia_la_respuesta_real_ni_guarda_nada(): void
    {
        $this->iaPropone(['resultado' => 'responde', 'respuesta' => 'Mide 20 cm.', 'citas' => [['fuente' => 'F1', 'texto' => 'Ancho: 20 cm']]]);

        $this->assertSame(0, Artisan::call('mensajeria:bot-preguntas', ['--examen' => true, '--ruta' => $this->ruta]));

        Http::assertSentCount(1); // el cierre y la que nadie contestó no se examinan
        Http::assertNotSent(fn ($r) => str_contains($r->body(), 'RESPUESTA-QUE-NO-PUEDE-VER'));
        $this->assertStringContainsString('RESPUESTA-QUE-NO-PUEDE-VER', File::get(File::glob($this->ruta.'/reportes/*.md')[0]));
        $this->assertDatabaseCount('ml_sugerencias', 0);
    }

    public function test_una_pregunta_suelta_y_los_datos_que_faltan(): void
    {
        $this->iaPropone(['resultado' => 'nada']);
        $this->assertSame(0, Artisan::call('mensajeria:bot-preguntas', ['--item' => 'MLA500', '--pregunta' => '¿ancho?', '--ruta' => $this->ruta]));
        $this->assertSame(1, Artisan::call('mensajeria:bot-preguntas', ['--item' => 'MLA500']));
        $this->assertSame(1, Artisan::call('mensajeria:bot-preguntas', ['--examen' => true, '--ruta' => '/no-existe']));
    }
}
