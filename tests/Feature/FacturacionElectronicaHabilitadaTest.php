<?php

namespace Tests\Feature;

use App\Models\CertificadoFiscal;
use App\Models\ComprobanteFiscal;
use App\Models\NotaCreditoDebito;
use App\Models\Venta;
use App\Support\FacturacionElectronica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 119 (FR-007): sin el switch de "Funciones Avanzadas", "Enviar a ARCA" depende de que haya un
 * certificado fiscal activo cargado.
 */
class FacturacionElectronicaHabilitadaTest extends TestCase
{
    use RefreshDatabase;

    private function certificadoActivo(bool $activo = true): CertificadoFiscal
    {
        return CertificadoFiscal::create([
            'cuit' => '20111111112',
            'ambiente' => 'homologacion',
            'ruta_certificado' => 'arca/test.crt',
            'ruta_clave_privada' => 'arca/test.key',
            'activo' => $activo,
        ]);
    }

    private function olvidarMemo(): void
    {
        request()->attributes->remove('facturacion_electronica_habilitada');
    }

    public function test_habilitada_solo_con_un_certificado_activo(): void
    {
        $this->assertFalse(FacturacionElectronica::habilitada());

        $this->olvidarMemo();
        $this->certificadoActivo(false);
        $this->assertFalse(FacturacionElectronica::habilitada());

        $this->olvidarMemo();
        $this->certificadoActivo();
        $this->assertTrue(FacturacionElectronica::habilitada());
    }

    public function test_venta_sin_cae_se_puede_enviar_a_arca_solo_con_certificado(): void
    {
        $venta = Venta::factory()->create(['tipo_comprobante' => 'B']);

        $this->assertFalse($venta->puedeEnviarseAArca());

        $this->olvidarMemo();
        $this->certificadoActivo();
        $this->assertTrue($venta->fresh()->puedeEnviarseAArca());
    }

    public function test_nota_de_credito_sobre_venta_aprobada_se_puede_enviar_solo_con_certificado(): void
    {
        $venta = Venta::factory()->create(['tipo_comprobante' => 'B']);
        $venta->comprobanteFiscal()->create([
            'tipo_comprobante' => 'B',
            'numero' => 1,
            'cae' => '71234567890000',
            'cae_vencimiento' => now()->addDays(10),
            'estado' => 'aprobado',
        ]);
        $nota = NotaCreditoDebito::factory()->create(['tipo_comprobante' => 'B']);
        $venta->load('comprobanteFiscal');

        $this->assertFalse($nota->puedeEnviarseAArca($venta));

        $this->olvidarMemo();
        $this->certificadoActivo();
        $this->assertTrue($nota->puedeEnviarseAArca($venta));
    }
}
