<?php

namespace Tests\Feature\Bot\Preguntas;

use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Bot\Preguntas\DescripcionesPublicadas;
use App\Services\MercadoLibre\Bot\Preguntas\Fuente;
use App\Services\MercadoLibre\Bot\Preguntas\FuentesDeLaPregunta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** La descripción de otro producto es una pista para el vendedor, nunca una respuesta al comprador. */
class DescripcionesPublicadasTest extends TestCase
{
    use PreparaPregunta, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPregunta();
        $this->producto('Cajonera 4 cajones BL', 3, 'MLA500', 'Cajonera De Baño Blanca');
        $this->producto('Soporte para cajonera', 3, 'MLA501', 'Soporte Para Cajonera De Baño');
    }

    private function simularOtra(string $texto, int $estado = 200): void
    {
        Http::fake(['api.mercadolibre.com/items/MLA501/description*' => Http::response(['plain_text' => $texto], $estado)]);
    }

    private function descripciones(): array
    {
        return array_values(array_filter(app(FuentesDeLaPregunta::class)->armar('MLA500', $this->leido(), '¿el soporte es regulable?'),
            fn (Fuente $f) => $f->tipo === Fuente::PARECIDO_DESCRIPCION));
    }

    public function test_lee_la_descripcion_del_parecido_sin_lo_institucional_y_una_sola_vez(): void
    {
        $this->simularOtra("Soporte universal regulable.\n\n-.-.-.-.-.-.-\nPompei Sanitarios\nFORMAS DE ENVIO: flete propio");

        [$fuente] = $this->descripciones();
        $this->descripciones();

        $this->assertSame('Soporte universal regulable.', $fuente->contenido);
        $this->assertSame('Descripción de otro producto publicado: Soporte Para Cajonera De Baño', $fuente->titulo);
        $this->assertSame('https://articulo.mercadolibre.com.ar/MLA-501', $fuente->url);
        $this->assertCount(1, collect(Http::recorded())->filter(fn ($par) => str_contains($par[0]->url(), 'MLA501/description')));
    }

    public function test_si_no_se_puede_leer_sigue_sin_ese_dato(): void
    {
        $this->simularOtra('', 500);
        $this->assertSame([], $this->descripciones());
    }

    public function test_con_las_descripciones_fijas_no_sale_a_la_red(): void
    {
        app(DescripcionesPublicadas::class)->fijar(['MLA501' => 'Regulable.']);

        $this->assertSame('Regulable.', $this->descripciones()[0]->contenido);
        Http::assertNothingSent();
    }

    public function test_aunque_la_ia_quiera_contestar_con_ella_queda_como_dato_util_sin_texto(): void
    {
        app(DescripcionesPublicadas::class)->fijar(['MLA501' => 'Soporte universal regulable.']);
        $n = collect(app(FuentesDeLaPregunta::class)->armar('MLA500', $this->leido(), '¿el soporte es regulable?'))
            ->search(fn (Fuente $f) => $f->tipo === Fuente::PARECIDO_DESCRIPCION) + 1;

        $this->iaPropone(['resultado' => 'responde', 'respuesta' => 'Sí, el soporte es regulable.', 'citas' => [['fuente' => "F{$n}", 'texto' => 'Soporte universal regulable']]]);
        $this->mensaje('¿el soporte es regulable?');
        $this->evaluar();

        $s = MercadoLibreSugerencia::latest('id')->first();
        $this->assertSame(MercadoLibreSugerencia::PERSONA, $s->estado);
        $this->assertNull($s->texto_sugerido);
        $this->assertSame('texto descartado: usa la descripción de otro producto', $s->motivo);
        $this->assertSame('Soporte universal regulable', $s->fuentes[0]['dato']);
    }
}
