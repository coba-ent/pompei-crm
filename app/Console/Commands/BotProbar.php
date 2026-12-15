<?php

namespace App\Console\Commands;

use App\Services\MercadoLibre\Bot\ContextoTanda;
use App\Services\MercadoLibre\Bot\MensajeTanda;
use App\Services\MercadoLibre\Bot\MotorDecision;
use App\Services\MercadoLibre\Bot\Tanda;
use Illuminate\Console\Command;
use Throwable;

/**
 * Spec 125 (US1, FR-007): prueba una tanda de mensajes de comprador contra el
 * bot con un contexto simulado y muestra la decisión. No envía nada a Mercado
 * Libre ni escribe datos.
 */
class BotProbar extends Command
{
    protected $signature = 'mensajeria:bot-probar
        {mensaje* : uno o más mensajes del comprador (una tanda)}
        {--previo=* : mensajes anteriores, con prefijo "C:" (comprador) o "V:" (vendedor)}
        {--envio= : cadeteria | mercado_envios (vacío = desconocido)}
        {--botiquin : el producto es un botiquín}
        {--foto : la tanda trae una foto}
        {--humano-reciente : una persona contestó en las últimas 24 h}
        {--atendido=* : códigos de casos ya atendidos por el bot}
        {--modelo= : pisa el modelo para esta prueba}
        {--json : salida JSON}';

    protected $description = 'Laboratorio del bot de ML: prueba mensajes de comprador y muestra qué decidiría el bot';

    public function handle(): int
    {
        try {
            $motor = app(MotorDecision::class);
        } catch (Throwable $e) {
            $this->error('Catálogo del bot inválido: '.$e->getMessage());

            return self::FAILURE;
        }

        $envio = $this->option('envio') ?: null;
        if ($envio !== null && ! in_array($envio, ['cadeteria', 'mercado_envios'], true)) {
            $this->error('--envio tiene que ser cadeteria o mercado_envios.');

            return self::FAILURE;
        }

        $mensajes = array_values(array_filter((array) $this->argument('mensaje'), fn ($m) => trim((string) $m) !== ''));
        $tanda = Tanda::deTextos($mensajes, (bool) $this->option('foto'));

        $previos = array_map(function (string $p) {
            $de = str_starts_with(strtoupper($p), 'V:') ? 'negocio' : 'comprador';

            return new MensajeTanda($de, trim(preg_replace('/^[CV]:/i', '', $p)));
        }, (array) $this->option('previo'));

        $contexto = new ContextoTanda(
            previos: $previos,
            envio: $envio,
            botiquin: $this->option('botiquin') ? true : null,
            humanoReciente: (bool) $this->option('humano-reciente'),
            atendidos: (array) $this->option('atendido'),
        );

        try {
            $decision = $motor->decidir($tanda, $contexto, $this->option('modelo') ?: null);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode($decision->toArray(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->table(['Campo', 'Valor'], [
            ['Caso detectado', $decision->casoDetectado ?? '—'],
            ['Modo', $decision->modo],
            ['Texto', $decision->texto ?? '—'],
            ['Acción en el CRM', $decision->accion ?? '—'],
            ['Motivo', $decision->motivo.($decision->error ? " ({$decision->error})" : '')],
            ['Confianza', $decision->confianza ?? '—'],
            ['Modelo', $decision->modelo ?? '— (decidió una regla)'],
            ['Costo USD', number_format($decision->costoUsd, 6)],
        ]);

        return self::SUCCESS;
    }
}
