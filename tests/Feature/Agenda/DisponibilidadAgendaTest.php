<?php

namespace Tests\Feature\Agenda;

use App\Models\AgendaBloqueo;
use App\Models\AgendaFranja;
use App\Services\Planificaciones\DisponibilidadAgenda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 123 — regla de disponibilidad (DisponibilidadAgenda). Horario sembrado: lun–sáb 08:00–13:30.
 * Diciembre 2026: 21 lunes … 25 viernes, 26 sábado, 27 domingo.
 */
class DisponibilidadAgendaTest extends TestCase
{
    use RefreshDatabase;

    private function problemas(string $fecha, ?string $hasta = null, ?string $hora = null, ?string $horaHasta = null): array
    {
        AgendaFranja::olvidarHorario();

        return app(DisponibilidadAgenda::class)->problemas($fecha, $hasta, $hora, $horaHasta);
    }

    private function mensajes(array $problemas): array
    {
        return array_column($problemas, 'mensaje');
    }

    public function test_dentro_del_horario_esta_disponible(): void
    {
        $this->assertSame([], $this->problemas('2026-12-22', null, '09:00', '12:00'));
        $this->assertSame([], $this->problemas('2026-12-22', null, '08:00', '13:30'));
        $this->assertSame([], $this->problemas('2026-12-22')); // todo el día
        $this->assertSame([], $this->problemas('2026-12-22', null, '13:00')); // sin hora hasta
    }

    public function test_fuera_del_horario_informa_en_hora(): void
    {
        $p = $this->problemas('2026-12-22', null, '15:00');
        $this->assertSame('hora', $p[0]['campo']);
        $this->assertSame('Martes 22/12/2026: fuera del horario de trabajo (de 08:00 a 13:30).', $p[0]['mensaje']);

        $this->assertNotEmpty($this->problemas('2026-12-22', null, '12:00', '14:00'));
        $this->assertNotEmpty($this->problemas('2026-12-22', null, '13:30')); // la franja termina 13:30
    }

    public function test_domingo_no_se_trabaja(): void
    {
        $this->assertSame(['El domingo 27/12/2026 no se trabaja.'], $this->mensajes($this->problemas('2026-12-27')));
    }

    public function test_dos_franjas_no_se_puede_cruzar_el_corte(): void
    {
        AgendaFranja::query()->where('dia_semana', 1)->delete();
        AgendaFranja::create(['dia_semana' => 1, 'hora_desde' => '08:00', 'hora_hasta' => '12:00']);
        AgendaFranja::create(['dia_semana' => 1, 'hora_desde' => '14:00', 'hora_hasta' => '18:00']);

        $this->assertSame([], $this->problemas('2026-12-21', null, '15:00', '17:00'));
        $p = $this->mensajes($this->problemas('2026-12-21', null, '11:00', '15:00'));
        $this->assertSame(['Lunes 21/12/2026: fuera del horario de trabajo (de 08:00 a 12:00 y de 14:00 a 18:00).'], $p);
        $this->assertNotEmpty($this->problemas('2026-12-21', null, '13:00'));
    }

    public function test_bloqueo_de_dia_entero(): void
    {
        AgendaBloqueo::create(['fecha_desde' => '2026-12-25', 'fecha_hasta' => '2026-12-25', 'motivo' => 'Navidad']);

        $p = $this->problemas('2026-12-25', null, '09:00', '10:00');
        $this->assertSame('fecha', $p[0]['campo']);
        $this->assertSame('El 25/12/2026 está bloqueado: Navidad.', $p[0]['mensaje']);
        $this->assertNotEmpty($this->problemas('2026-12-25'));
    }

    public function test_bloqueo_de_franja(): void
    {
        AgendaBloqueo::create(['fecha_desde' => '2026-12-24', 'fecha_hasta' => '2026-12-24', 'hora_desde' => '10:00', 'hora_hasta' => '13:30', 'motivo' => 'Víspera']);

        $this->assertSame([], $this->problemas('2026-12-24', null, '08:00', '10:00'));
        $this->assertSame(['El 24/12/2026 está bloqueado de 10:00 a 13:30: Víspera.'], $this->mensajes($this->problemas('2026-12-24', null, '09:00', '11:00')));
        $this->assertNotEmpty($this->problemas('2026-12-24')); // todo el día = toda la jornada
    }

    public function test_rango_de_varios_dias(): void
    {
        AgendaBloqueo::create(['fecha_desde' => '2026-12-23', 'fecha_hasta' => '2026-12-23', 'motivo' => 'Inventario']);

        $this->assertSame(['El 23/12/2026 está bloqueado: Inventario.'], $this->mensajes($this->problemas('2026-12-22', '2026-12-24')));
        // Viernes a lunes: el domingo del medio no se trabaja pero no impide.
        $this->assertSame([], $this->problemas('2026-12-25', '2026-12-28'));
        // Pero el último día no puede ser domingo.
        $this->assertNotEmpty($this->problemas('2026-12-25', '2026-12-27'));
    }

    public function test_sin_horario_configurado_solo_cuentan_los_bloqueos(): void
    {
        AgendaFranja::query()->delete();

        $this->assertSame([], $this->problemas('2026-12-27', null, '22:00'));
        AgendaBloqueo::create(['fecha_desde' => '2026-12-27', 'fecha_hasta' => '2026-12-27', 'hora_desde' => '21:00', 'hora_hasta' => '23:00', 'motivo' => 'X']);
        $this->assertNotEmpty($this->problemas('2026-12-27', null, '22:00'));
        $this->assertNotEmpty($this->problemas('2026-12-27'));
    }
}
