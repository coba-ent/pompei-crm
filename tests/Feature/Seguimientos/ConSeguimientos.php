<?php

namespace Tests\Feature\Seguimientos;

use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Enums\Seguimientos\TipoSeguimiento;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Cliente;
use App\Models\Presupuesto;
use App\Models\Seguimientos\Seguimiento;
use App\Services\Seguimientos\ProgramadorSeguimientos;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Whatsapp\ConWhatsapp;

/**
 * Spec 118 — escenario base: WhatsApp listo, los dos usos de Seguimientos con plantilla aprobada y un
 * reloj fijo un miércoles a las 12:00 de Argentina (15:00 UTC), dentro de la ventana por defecto.
 */
trait ConSeguimientos
{
    use ConWhatsapp;

    protected function prepararSeguimientos(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 15:00:00', 'UTC'));
        $this->hacerAdmin();
        $this->activarFuncion();
        $this->configurar();
        $this->usoListo(UsoPlantilla::SeguimientoPresupuesto, $this->plantilla([
            'nombre' => 'crm_seguimiento_presupuesto',
            'categoria' => 'MARKETING',
            'cuerpo' => 'Hola {{1}}, por el presupuesto N° {{2}} de hace {{3}} días.',
            'variables' => ['1', '2', '3'],
        ]));
        $this->usoListo(UsoPlantilla::RecordatorioRecambio, $this->plantilla([
            'nombre' => 'crm_recordatorio_recambio',
            'categoria' => 'MARKETING',
            'tipo_encabezado' => null,
            'cuerpo' => 'Hola {{1}}, cambiá {{2}} (comprado el {{3}}).',
            'variables' => ['1', '2', '3'],
        ]));
    }

    protected function fakeMeta(): void
    {
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA123']),
            'graph.facebook.com/*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid('', true), 'message_status' => 'accepted']]]),
        ]);
    }

    protected function cliente(array $atributos = []): Cliente
    {
        return Cliente::factory()->create($atributos + ['nombre' => 'Ferretería Zapata', 'nombre_pila' => 'Juan', 'telefono_celular' => '249 401-5745', 'telefono' => null]);
    }

    protected function presupuestoPendiente(array $atributos = [], ?Cliente $cliente = null): Presupuesto
    {
        return Presupuesto::factory()->create($atributos + [
            'cliente_id' => ($cliente ?? $this->cliente())->id,
            'estado' => 'pendiente',
            'venta_id' => null,
            'total' => 3000000,
            'fecha_emision' => '2026-12-02',
        ]);
    }

    protected function programarPresupuesto(Presupuesto $p, ?Carbon $cuando = null, OrigenSeguimiento $origen = OrigenSeguimiento::Boton, array $extra = []): Seguimiento
    {
        return app(ProgramadorSeguimientos::class)->programar(TipoSeguimiento::Presupuesto, $origen, $cuando ?? now()->subMinute(), $extra + [
            'cliente_id' => $p->cliente_id,
            'presupuesto_id' => $p->id,
        ]);
    }

    /** Usuario sin Admin con los permisos dados. */
    protected function usuarioCon(array $codigos): \App\Models\User
    {
        $rol = \App\Models\Rol::create(['nombre' => 'Vendedor '.uniqid()]);
        foreach ($codigos as $codigo) {
            $rol->permisos()->attach(\App\Models\Permiso::firstOrCreate(['codigo' => $codigo], ['descripcion' => $codigo, 'modulo' => explode('.', $codigo)[0]])->id);
        }
        $usuario = \App\Models\User::factory()->create();
        $usuario->roles()->attach($rol->id);

        return $usuario;
    }

    protected function mensajesEnviados(): int
    {
        return Http::recorded(fn ($r) => str_ends_with($r->url(), '/messages'))->count();
    }
}
