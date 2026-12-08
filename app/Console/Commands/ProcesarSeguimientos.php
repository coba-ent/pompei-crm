<?php

namespace App\Console\Commands;

use App\Enums\Whatsapp\EstadoConexionWhatsapp;
use App\Models\FuncionAvanzada;
use App\Models\Integraciones\WhatsappConfiguracion;
use App\Models\Seguimientos\Seguimiento;
use App\Services\Seguimientos\EnviadorSeguimientos;
use App\Services\Seguimientos\ReconciliadorRecambio;
use App\Services\Seguimientos\ReconciliadorRegla;
use App\Services\Seguimientos\VentanaEnvio;
use Illuminate\Console\Command;

/**
 * Spec 118 (research R1) — corre cada minuto: reconcilia la regla de presupuestos y los recambios,
 * libera envíos interrumpidos y manda lo vencido dentro de la ventana horaria y del tope diario.
 *
 * Que no haya nada para hacer (función inactiva, integración caída, ventana cerrada) NO es un error:
 * devuelve SUCCESS para no llenar el log del scheduler (ver el comentario de
 * `mercadolibre:sincronizar-ordenes`).
 */
class ProcesarSeguimientos extends Command
{
    protected $signature = 'seguimientos:procesar {--sin-enviar : Reconcilia y cancela sin llamar a Meta}';

    protected $description = 'Programa, cancela y envía los seguimientos por WhatsApp (spec 118)';

    public function handle(
        ReconciliadorRegla $regla,
        ReconciliadorRecambio $recambio,
        EnviadorSeguimientos $enviador,
        VentanaEnvio $ventana,
    ): int {
        if (! FuncionAvanzada::activa('whatsapp')) {
            $this->info('La función WhatsApp está inactiva.');

            return self::SUCCESS;
        }

        $creados = $regla->reconciliar();
        $recambio->reconciliar();
        $interrumpidos = $enviador->liberarInterrumpidos();

        if ($this->option('sin-enviar')) {
            $this->info("Regla: {$creados} programado(s). Interrumpidos: {$interrumpidos}. Sin enviar (--sin-enviar).");

            return self::SUCCESS;
        }

        if (WhatsappConfiguracion::instancia()->estado !== EstadoConexionWhatsapp::Conectada) {
            $this->info('La integración con WhatsApp no está conectada: los seguimientos quedan programados.');

            return self::SUCCESS;
        }

        $ahora = now();
        if (! $ventana->abierta($ahora)) {
            $this->info('Fuera de la ventana horaria de envío.');

            return self::SUCCESS;
        }

        $cupo = $ventana->cupoRestanteHoy($ahora);
        $enviados = 0;
        $vencidos = Seguimiento::query()->vencidos($ahora)->orderBy('programado_para')->orderBy('id')->get();

        foreach ($vencidos as $seguimiento) {
            if ($cupo <= 0) {
                $this->info('Se alcanzó el tope diario: el resto sale mañana.');
                break;
            }

            $r = $enviador->enviar($seguimiento, true);
            if (in_array($r['resultado'], ['enviado', 'fallido'], true)) {
                $cupo--;
            }
            $enviados += $r['resultado'] === 'enviado' ? 1 : 0;
        }

        $this->info("Regla: {$creados} programado(s). Enviados: {$enviados}. Interrumpidos: {$interrumpidos}.");

        return self::SUCCESS;
    }
}
