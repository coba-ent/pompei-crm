<?php

namespace Tests\Unit;

use App\Models\Integraciones\MercadoLibreReclamo;
use App\Services\MercadoLibre\Reclamos\GruposReclamo;
use Tests\TestCase;

/** Spec 136 (FR-021, research R4) — grupo del motivo de un reclamo. */
class GruposReclamoTest extends TestCase
{
    private function grupo(?string $motivo, string $problema = '', string $texto = ''): ?string
    {
        return GruposReclamo::de(new MercadoLibreReclamo(['motivo_id' => $motivo, 'problema' => $problema, 'motivo_texto' => $texto]));
    }

    public function test_por_motivo_de_mercado_libre(): void
    {
        $this->assertSame('arrepentimiento', $this->grupo('PDD9939'));
        $this->assertSame('danado', $this->grupo('PDD9947'));
        $this->assertSame('diferente', $this->grupo('PDD9942'));
        $this->assertSame('diferente', $this->grupo('pdd9944'));
        $this->assertSame('no_recibido', $this->grupo('PNR9501'));
    }

    public function test_un_motivo_padre_se_clasifica_por_el_detalle(): void
    {
        $this->assertSame('danado', $this->grupo('PDD9946', 'Llegó con la caja rota'));
        $this->assertSame('diferente', $this->grupo('PDD9949', '', 'Es distinto al de la publicación'));
        $this->assertSame('no_recibido', $this->grupo(null, 'Todavía no llegó'));
    }

    public function test_lo_que_no_encaja_queda_sin_grupo(): void
    {
        $this->assertNull($this->grupo('PDD9999', 'Quiero factura A'));
        $this->assertNull($this->grupo(null));
    }
}
