<?php

namespace App\Console\Commands;

use App\Services\MercadoLibre\Bot\Laboratorio\DatosExamen;
use App\Services\MercadoLibre\Bot\Laboratorio\ExamenBot;
use App\Services\MercadoLibre\Bot\Laboratorio\ReporteExamen;
use App\Services\MercadoLibre\Bot\MotorDecision;
use Illuminate\Console\Command;
use Throwable;

/**
 * Spec 125 (US2, FR-008…FR-012): examen del bot sobre las conversaciones
 * reales del estudio, leídas de una carpeta local fuera del repo. No envía
 * nada a Mercado Libre ni escribe datos de negocio.
 * Salida: 0 aprobado, 2 no aprobado, 1 error de datos/configuración o tope.
 */
class BotExamen extends Command
{
    protected $signature = 'mensajeria:bot-examen
        {--ruta= : carpeta de datos (default BOT_LABORATORIO_DATOS)}
        {--solo=* : números de conversación a evaluar}
        {--fallidas : sólo las que fallaron en el último reporte}
        {--modelo= : pisa el modelo para esta corrida}
        {--tope= : pisa el tope de USD para esta corrida}
        {--umbral= : pisa el umbral de confianza para esta corrida}';

    protected $description = 'Laboratorio del bot de ML: corre el examen sobre las conversaciones reales y da la nota';

    public function handle(): int
    {
        $ruta = $this->option('ruta') ?: config('bot_mensajeria.laboratorio.ruta_datos');

        if ($faltan = DatosExamen::faltantes($ruta)) {
            $this->error('No se puede correr el examen. Falta: '.implode(', ', $faltan).'.');
            $this->line('Se buscan en: '.($ruta ?: '(BOT_LABORATORIO_DATOS sin configurar)'));

            return self::FAILURE;
        }

        try {
            $motor = app(MotorDecision::class);
            MotorDecision::verificarConfiguracion();
            $datos = DatosExamen::cargar($ruta);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $datos->hayContexto) {
            $this->warn('No hay contexto.json: el tipo de envío y el producto quedan como desconocidos.');
        }

        $solo = array_map('intval', (array) $this->option('solo')) ?: null;
        if ($this->option('fallidas')) {
            $solo = ReporteExamen::fallidasDelUltimo($ruta);
            if ($solo === null) {
                $this->error('No hay reportes anteriores para tomar las fallidas.');

                return self::FAILURE;
            }
            if ($solo === []) {
                $this->info('El último reporte no tiene fallas.');

                return self::SUCCESS;
            }
        }

        if ($this->option('umbral') !== null) {
            config(['bot_mensajeria.ia.umbral_confianza' => (float) $this->option('umbral')]);
        }

        $barra = null;
        $resultado = app(ExamenBot::class)->correr(
            $datos, $solo, $this->option('modelo') ?: null,
            $this->option('tope') !== null ? (float) $this->option('tope') : null,
            function (int $hechas, int $total) use (&$barra) {
                $barra ??= tap($this->output->createProgressBar($total))->start();
                $barra->setProgress($hechas);
            },
        );
        $barra?->finish();
        $this->newLine(2);

        $archivo = ReporteExamen::guardar($ruta, $resultado + ['solo' => $solo]);
        foreach (ReporteExamen::resumen($resultado) as $linea) {
            $this->line($linea);
        }
        $this->line('Reporte: '.$archivo);

        if ($resultado['cortado_por_tope']) {
            return self::FAILURE;
        }

        return $resultado['aprobado'] ? self::SUCCESS : 2;
    }
}
