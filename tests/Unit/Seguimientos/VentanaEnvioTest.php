<?php

namespace Tests\Unit\Seguimientos;

use App\Models\Seguimientos\SeguimientoConfiguracion;
use App\Services\Seguimientos\VentanaEnvio;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

/** Spec 118 (R6) — ventana horaria en hora de Argentina aunque las fechas viajen en UTC. */
class VentanaEnvioTest extends TestCase
{
    private function ventana(array $config = []): VentanaEnvio
    {
        $c = new SeguimientoConfiguracion();
        $c->forceFill($config + [
            'ventana_desde' => '09:00:00', 'ventana_hasta' => '20:00:00', 'ventana_dias' => [1, 2, 3, 4, 5, 6], 'tope_diario' => 100,
        ]);

        return new VentanaEnvio($c);
    }

    private function ar(string $fecha): Carbon
    {
        return Carbon::parse($fecha, VentanaEnvio::ZONA)->utc();
    }

    public function test_bordes_de_la_ventana(): void
    {
        $v = $this->ventana();
        $this->assertFalse($v->abierta($this->ar('2026-12-09 08:59')));
        $this->assertTrue($v->abierta($this->ar('2026-12-09 09:00')));
        $this->assertTrue($v->abierta($this->ar('2026-12-09 19:59')));
        $this->assertFalse($v->abierta($this->ar('2026-12-09 20:00')));
    }

    public function test_domingo_cerrado_por_defecto(): void
    {
        $this->assertFalse($this->ventana()->abierta($this->ar('2026-12-13 12:00')));
    }

    /** 21:30 en Argentina ya es el día siguiente en UTC: la decisión es en hora local. */
    public function test_la_noche_argentina_no_se_confunde_con_el_dia_utc(): void
    {
        $v = $this->ventana();
        $noche = $this->ar('2026-12-09 21:30');
        $this->assertSame('2026-12-10', $noche->format('Y-m-d'));
        $this->assertFalse($v->abierta($noche));
        $this->assertSame('2026-12-10 09:00', $v->proximaApertura($noche)->setTimezone(VentanaEnvio::ZONA)->format('Y-m-d H:i'));
    }

    public function test_sabado_a_la_noche_abre_el_lunes(): void
    {
        $this->assertSame('2026-12-14 09:00', $this->ventana()->proximaApertura($this->ar('2026-12-12 22:00'))->setTimezone(VentanaEnvio::ZONA)->format('Y-m-d H:i'));
    }

    public function test_fecha_desde_dia_es_a_las_diez_de_argentina(): void
    {
        $this->assertSame('2026-12-09 13:00:00', VentanaEnvio::fechaDesdeDia('2026-12-09')->format('Y-m-d H:i:s'));
    }
}
