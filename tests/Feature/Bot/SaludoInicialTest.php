<?php

namespace Tests\Feature\Bot;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Services\MercadoLibre\Bot\SaludoInicial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El bot saluda sólo en el primer mensaje del negocio en la conversación (28/12/2026). */
class SaludoInicialTest extends TestCase
{
    use RefreshDatabase;

    private function conversacion(bool $yaContestoElNegocio): MercadoLibreConversacion
    {
        $c = MercadoLibreConversacion::create(['tipo' => 'pregunta', 'comprador_ml_id' => '987', 'publicacion_id_ml' => 'MLA1', 'estado' => 'pendiente']);
        MercadoLibreMensaje::create(['ml_conversacion_id' => $c->id, 'ml_id' => 'q1', 'origen' => 'comprador', 'texto' => '¿Tenés en negro?', 'enviado_en' => now()->subHour()]);
        if ($yaContestoElNegocio) {
            MercadoLibreMensaje::create(['ml_conversacion_id' => $c->id, 'ml_id' => 'q1-r', 'origen' => 'negocio', 'texto' => 'Llegan la semana que viene.', 'enviado_en' => now()->subMinutes(30)]);
            MercadoLibreMensaje::create(['ml_conversacion_id' => $c->id, 'ml_id' => 'q2', 'origen' => 'comprador', 'texto' => '¿Y en blanco?', 'enviado_en' => now()]);
        }

        return $c;
    }

    public function test_primer_mensaje_conserva_el_saludo(): void
    {
        $texto = 'Hola, ¿cómo estás? Sí, en blanco hay stock. ¡Saludos!';

        $this->assertSame($texto, SaludoInicial::ajustar($this->conversacion(false), $texto));
    }

    public function test_charla_ya_empezada_arranca_directo(): void
    {
        $this->assertSame('Sí, en blanco hay stock. ¡Saludos!',
            SaludoInicial::ajustar($this->conversacion(true), 'Hola, ¿cómo estás? Sí, en blanco hay stock. ¡Saludos!'));
    }

    public function test_variantes_del_saludo_y_casos_limite(): void
    {
        $this->assertSame('Tu pedido figura: en camino.', SaludoInicial::sinSaludo('¡Hola! Tu pedido figura: en camino.'));
        $this->assertSame('Te enviamos la factura.', SaludoInicial::sinSaludo('hola, ¿como estas? te enviamos la factura.'));
        $this->assertSame('Holanda no es un saludo.', SaludoInicial::sinSaludo('Holanda no es un saludo.'));
        $this->assertSame('Sin saludo.', SaludoInicial::sinSaludo('Sin saludo.'));
        $this->assertSame('Hola, ¿cómo estás?', SaludoInicial::sinSaludo('Hola, ¿cómo estás?'));
        $this->assertNull(SaludoInicial::ajustar($this->conversacion(true), null));
    }
}
