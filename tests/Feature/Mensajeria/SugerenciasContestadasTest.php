<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreRespuestaEnviada;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lo que el bot había encontrado sigue a la vista después de contestar, sólo para consultar. */
class SugerenciasContestadasTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    private MercadoLibreConversacion $conversacion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
        MercadoLibreBotConfiguracion::actual()->update(['activo' => true]);
        $this->conversacion = MercadoLibreConversacion::create([
            'tipo' => 'pregunta', 'comprador_ml_id' => '987', 'comprador_nickname' => 'JUAN', 'estado' => 'pendiente',
        ]);
    }

    private function mensaje(string $origen, int $haceMinutos, string $texto = 'hola')
    {
        return $this->conversacion->mensajes()->create([
            'ml_id' => uniqid(), 'origen' => $origen, 'texto' => $texto, 'enviado_en' => now()->subMinutes($haceMinutos),
        ]);
    }

    private function sugerencia(int $mensajeId, array $datos = [])
    {
        return $this->conversacion->sugerencias()->create($datos + [
            'ml_mensaje_id' => $mensajeId, 'estado' => 'persona', 'caso' => 'pregunta', 'generada_en' => now(),
        ]);
    }

    private function ver(): \Illuminate\Testing\TestResponse
    {
        return $this->getJson("/mensajeria/{$this->conversacion->id}")->assertOk();
    }

    public function test_al_contestar_pasa_de_vigente_a_consulta(): void
    {
        $pregunta = $this->mensaje('comprador', 30, '¿Viene en negro?');
        $this->sugerencia($pregunta->id, ['fuentes' => [['tipo' => 'parecido', 'titulo' => 'Otro', 'dato' => 'Columna negra', 'url' => null]]]);

        $this->ver()->assertJsonCount(1, 'conversacion.sugerencias')->assertJsonCount(0, 'conversacion.sugerencias_contestadas');

        // Contestada directo en Mercado Libre: no hay registro de envío del CRM.
        $this->mensaje('negocio', 20);
        $this->ver()->assertJsonCount(0, 'conversacion.sugerencias')
            ->assertJsonCount(1, 'conversacion.sugerencias_contestadas')
            ->assertJsonPath('conversacion.sugerencias_contestadas.0.mensaje', '¿Viene en negro?')
            ->assertJsonPath('conversacion.sugerencias_contestadas.0.caso_nombre', 'Dato útil')
            ->assertJsonPath('conversacion.sugerencias_contestadas.0.fuentes.0.dato', 'Columna negra')
            ->assertJsonPath('conversacion.sugerencias_contestadas.0.usada', false);

        // Vuelve a preguntar: la nueva está vigente y la anterior sigue para consultar.
        $this->sugerencia($this->mensaje('comprador', 10)->id, ['estado' => 'lista', 'texto_sugerido' => 'Sí']);
        $this->ver()->assertJsonCount(1, 'conversacion.sugerencias')->assertJsonCount(1, 'conversacion.sugerencias_contestadas');
    }

    public function test_dice_si_se_uso_y_oculta_las_que_no_van(): void
    {
        $m = $this->mensaje('comprador', 30);
        $this->sugerencia($m->id, ['descartada_en' => now()]);
        $this->sugerencia($m->id, ['reemplazada_en' => now()]);
        $this->sugerencia($m->id, ['estado' => 'error']);
        $this->sugerencia($m->id, ['estado' => 'sin_accion']);
        $usada = $this->sugerencia($m->id, ['estado' => 'lista', 'texto_sugerido' => 'Sí, hay']);
        $this->mensaje('negocio', 20);
        MercadoLibreRespuestaEnviada::create([
            'ml_mensaje_id' => $m->id, 'texto_enviado' => 'Sí', 'usuario_id' => auth()->id(), 'enviado_en' => now(),
            'resultado' => 'exito', 'ml_sugerencia_id' => $usada->id, 'sugerencia_editada' => true,
        ]);

        $this->ver()->assertJsonCount(1, 'conversacion.sugerencias_contestadas')
            ->assertJsonPath('conversacion.sugerencias_contestadas.0.id', $usada->id)
            ->assertJsonPath('conversacion.sugerencias_contestadas.0.usada', true)
            ->assertJsonPath('conversacion.sugerencias_contestadas.0.usada_con_cambios', true);

        MercadoLibreBotConfiguracion::actual()->update(['activo' => false]);
        $this->ver()->assertJsonCount(0, 'conversacion.sugerencias_contestadas');
    }
}
