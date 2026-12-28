<?php

namespace Tests\Feature\Reclamos;

use App\Models\Integraciones\MercadoLibreReclamo;
use App\Services\MercadoLibre\Reclamos\ReglaEsperaAPompei;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Spec 134, FR-009/FR-011 — cuándo un reclamo espera a Pompei y en qué orden se muestran. */
class EsperaAPompeiTest extends TestCase
{
    use RefreshDatabase;

    private function reclamo(array $a = []): MercadoLibreReclamo
    {
        static $id = 1000;

        return new MercadoLibreReclamo($a + ['ml_claim_id' => ++$id, 'tipo' => 'mediations', 'estado' => 'opened', 'etapa' => 'claim']);
    }

    public function test_le_toca_a_pompei_por_responsable_obligatoria_o_mediacion(): void
    {
        $this->assertTrue(ReglaEsperaAPompei::espera($this->reclamo(['responsable_accion' => 'seller'])));
        $this->assertTrue(ReglaEsperaAPompei::espera($this->reclamo(['responsable_accion' => 'respondent'])));
        $this->assertTrue(ReglaEsperaAPompei::espera($this->reclamo(['responsable_accion' => 'complainant', 'accion_obligatoria' => 'send_message_to_complainant'])));
        $this->assertTrue(ReglaEsperaAPompei::espera($this->reclamo(['responsable_accion' => 'complainant', 'etapa' => 'dispute'])));
    }

    public function test_no_espera_cancelaciones_cerrados_ni_si_le_toca_al_comprador(): void
    {
        $this->assertFalse(ReglaEsperaAPompei::espera($this->reclamo(['responsable_accion' => 'complainant'])));
        $this->assertFalse(ReglaEsperaAPompei::espera($this->reclamo(['tipo' => 'cancel_purchase', 'responsable_accion' => 'seller'])));
        $this->assertFalse(ReglaEsperaAPompei::espera($this->reclamo(['tipo' => 'cancel_sale', 'accion_obligatoria' => 'x'])));
        $this->assertFalse(ReglaEsperaAPompei::espera($this->reclamo(['estado' => 'closed', 'responsable_accion' => 'seller'])));
    }

    public function test_orden_de_urgencia(): void
    {
        $resto = $this->reclamo(['abierto_en' => now()->subDays(5)]);
        $resto->save();
        $reputacion = $this->reclamo(['afecta_reputacion' => 'affected']);
        $reputacion->save();
        $venceTarde = $this->reclamo(['accion_obligatoria_vence_en' => now()->addDays(3)]);
        $venceTarde->save();
        $venceAntes = $this->reclamo(['accion_obligatoria_vence_en' => now()->addHours(5)]);
        $venceAntes->save();

        $this->assertSame([$venceAntes->id, $venceTarde->id, $reputacion->id, $resto->id], MercadoLibreReclamo::urgencia()->pluck('id')->all());
    }
}
