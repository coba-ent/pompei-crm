<?php

namespace App\Services\MercadoLibre\Reclamos;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreOperacionLog;
use App\Models\Integraciones\MercadoLibreReclamo;
use App\Services\MercadoLibre\ZonaEnvio;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Spec 136, US4 (contracts/primer-contacto.md) — el bot escribe solo el primer mensaje de un reclamo nuevo, con un
 * texto fijo según el motivo y la zona. Sin IA y sin plata. Una sola vez por reclamo: lo que no sale queda anotado
 * con el motivo y el reclamo sigue "para responder". Antes de mandar relee el reclamo en Mercado Libre.
 */
class PrimerContactoReclamo
{
    public const ENVIADO = 'enviado';

    public const FALLIDO = 'fallido';

    public const NO_SALE = 'no_sale';

    private const TIPOS = ['mediations', 'returns'];

    public function __construct(
        private readonly SincronizadorReclamos $sincronizador,
        private readonly RespuestaReclamo $respuesta,
        private readonly ZonaEnvio $zonas,
    ) {}

    /** Reglas 1 y 2: sin esto no se toca el reclamo (puede salir si lo prenden y el reclamo es posterior). */
    public static function candidato(MercadoLibreReclamo $reclamo): bool
    {
        $config = MercadoLibreBotConfiguracion::actual();
        $corte = $config->reclamos_primer_contacto_en;

        return $config->primerContactoReclamos() && $corte && $reclamo->abierto_en && $reclamo->abierto_en->gte($corte)
            && $reclamo->abierto() && $reclamo->primer_contacto_estado === null;
    }

    /** @return string|null estado guardado (enviado / fallido / no_sale), o null si no se tocó */
    public function evaluar(MercadoLibreReclamo $reclamo): ?string
    {
        $candado = Cache::lock("ml:reclamo:primer-contacto:{$reclamo->id}", 300);

        if (! $candado->get()) {
            return null; // otra evaluación en curso (o la relectura de adentro volvió a disparar)
        }

        try {
            $reclamo->refresh();

            if (! self::candidato($reclamo)) {
                return null;
            }

            if ($motivo = $this->noSale($reclamo)) {
                return $this->guardar($reclamo, self::NO_SALE, $motivo);
            }

            // Regla 8: lo que habilita Mercado Libre pudo cambiar (pasó a mediación, contestó alguien desde allá).
            if (! $this->sincronizador->releer($reclamo)) {
                return $this->guardar($reclamo, self::FALLIDO, 'No se pudo leer el reclamo en Mercado Libre.');
            }
            $reclamo->refresh();

            if (! self::candidato($reclamo)) {
                return null;
            }
            if ($motivo = $this->noSale($reclamo)) {
                return $this->guardar($reclamo, self::NO_SALE, $motivo);
            }

            $texto = $this->texto($reclamo);
            $r = $this->respuesta->enviarComoBot($reclamo, $texto);

            return $r['ok']
                ? $this->guardar($reclamo, self::ENVIADO, null)
                : $this->guardar($reclamo, self::FALLIDO, mb_substr((string) ($r['message'] ?? 'Mercado Libre no aceptó el mensaje.'), 0, 255));
        } catch (Throwable $e) {
            return $this->guardar($reclamo, self::FALLIDO, 'No se pudo enviar: error inesperado.');
        } finally {
            $candado->release();
        }
    }

    /** Reglas 3 a 7. El motivo se lee en la ficha ("por qué no salió"). */
    private function noSale(MercadoLibreReclamo $reclamo): ?string
    {
        return match (true) {
            ! in_array($reclamo->tipo, self::TIPOS, true) => 'No es un reclamo ni una devolución ('.$reclamo->textoTipo().').',
            $reclamo->etapa !== 'claim' => 'El reclamo ya no está entre las partes ('.$reclamo->textoEtapa().').',
            ! $reclamo->tieneAccion('send_message_to_complainant') => 'Mercado Libre no habilita escribirle al comprador.',
            $reclamo->mensajes()->whereIn('remitente_rol', ['respondent', 'seller'])->exists() => 'Pompei ya había escrito en el reclamo.',
            $this->topeAlcanzado() => 'Tope del día: queda para responder a mano.',
            $reclamo->grupo === null => 'El motivo no tiene un texto del bot.',
            $this->texto($reclamo) === null => 'No se sabe si va por Flex o Mercado Envíos: queda para responder a mano.',
            default => null,
        };
    }

    private function texto(MercadoLibreReclamo $reclamo): ?string
    {
        $zona = $this->zonas->de($reclamo->orden)['clave'];

        return MercadoLibreBotConfiguracion::actual()->textoReclamo((string) $reclamo->grupo, $zona);
    }

    private function topeAlcanzado(): bool
    {
        $inicio = now()->setTimezone((string) config('app.display_timezone'))->startOfDay()->utc();

        return MercadoLibreReclamo::where('primer_contacto_estado', self::ENVIADO)->where('primer_contacto_en', '>=', $inicio)->count()
            >= (int) config('bot_mensajeria.reclamos.tope_por_dia', 30);
    }

    private function guardar(MercadoLibreReclamo $reclamo, string $estado, ?string $motivo): string
    {
        $reclamo->forceFill(['primer_contacto_estado' => $estado, 'primer_contacto_en' => now(), 'primer_contacto_motivo' => $motivo])->save();

        MercadoLibreOperacionLog::registrar([
            'operacion' => 'reclamo_primer_contacto',
            'metodo' => 'POST',
            'endpoint' => "/post-purchase/v1/claims/{$reclamo->ml_claim_id}/actions/send-message",
            'sentido' => 'escritura',
            'resultado' => $estado === self::ENVIADO ? 'exito' : ($estado === self::FALLIDO ? 'error' : 'omitida'),
            'mensaje_error' => $motivo,
        ]);

        return $estado;
    }
}
