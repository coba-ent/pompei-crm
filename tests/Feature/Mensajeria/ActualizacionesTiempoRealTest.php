<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Spec 124, FR-005b/FR-005c: la bandeja se entera de lo nuevo por el momento en que el CRM lo guardó,
 * no por la fecha del mensaje en ML.
 */
class ActualizacionesTiempoRealTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function conversacion(string $estado = 'pendiente', string $comprador = '987'): MercadoLibreConversacion
    {
        return MercadoLibreConversacion::create([
            'tipo' => 'pregunta', 'comprador_ml_id' => $comprador, 'comprador_nickname' => 'JUANPEREZ',
            'publicacion_id_ml' => 'MLA111', 'estado' => $estado,
        ]);
    }

    public function test_primera_consulta_sin_cursor_solo_devuelve_ahora_y_pendientes(): void
    {
        $this->conversacion();
        $this->conversacion('respondida', '988');

        $this->getJson('/mensajeria/actualizaciones')
            ->assertOk()
            ->assertJson(['ok' => true, 'pendientes' => 1, 'conversaciones' => [], 'mensajes' => []])
            ->assertJsonStructure(['ahora']);
    }

    public function test_mensaje_con_fecha_vieja_guardado_despues_del_cursor_aparece(): void
    {
        Carbon::setTestNow('2026-12-14 15:00:00');
        $cursor = now()->toJSON();
        $conversacion = $this->conversacion();

        // Llega al CRM 10 s después, pero su fecha en ML es de hace un minuto: con el cursor viejo
        // (por `enviado_en`) se perdía.
        Carbon::setTestNow('2026-12-14 15:00:10');
        MercadoLibreMensaje::create([
            'ml_conversacion_id' => $conversacion->id, 'ml_id' => 'q1', 'origen' => 'comprador',
            'texto' => '¿Hay stock?', 'enviado_en' => '2026-12-14 14:59:00',
        ]);

        $this->getJson('/mensajeria/actualizaciones?desde='.urlencode($cursor))
            ->assertOk()
            ->assertJsonPath('mensajes.0.texto', '¿Hay stock?')
            ->assertJsonPath('conversaciones.0.comprador', 'JUANPEREZ');
    }

    public function test_cambio_de_estado_sin_mensaje_nuevo_aparece(): void
    {
        Carbon::setTestNow('2026-12-14 15:00:00');
        $conversacion = $this->conversacion();

        Carbon::setTestNow('2026-12-14 15:01:00');
        $cursor = now()->toJSON();

        Carbon::setTestNow('2026-12-14 15:01:30');
        $conversacion->update(['estado' => 'respondida']);

        $this->getJson('/mensajeria/actualizaciones?desde='.urlencode($cursor))
            ->assertOk()
            ->assertJsonCount(0, 'mensajes')
            ->assertJsonPath('conversaciones.0.estado', 'respondida')
            ->assertJsonPath('pendientes', 0);
    }

    public function test_lo_anterior_al_cursor_no_se_repite(): void
    {
        Carbon::setTestNow('2026-12-14 15:00:00');
        $conversacion = $this->conversacion();
        MercadoLibreMensaje::create([
            'ml_conversacion_id' => $conversacion->id, 'ml_id' => 'q1', 'origen' => 'comprador',
            'texto' => 'Viejo', 'enviado_en' => now(),
        ]);

        Carbon::setTestNow('2026-12-14 15:05:00');

        $this->getJson('/mensajeria/actualizaciones?desde='.urlencode(now()->subMinute()->toJSON()))
            ->assertOk()
            ->assertJsonCount(0, 'mensajes')
            ->assertJsonCount(0, 'conversaciones');
    }
}
