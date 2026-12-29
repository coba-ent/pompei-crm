<?php

namespace App\Services\MercadoLibre\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\Integraciones\MercadoLibreSugerencia;
use Illuminate\Database\Eloquent\Builder;

/**
 * Spec 136 (US1, data-model "Estado único") — un solo estado por fila de la bandeja. "Para responder" es lo único
 * que pide a una persona: pendiente, sin bloqueo de Mercado Libre y sin una respuesta del bot en camino.
 */
class EstadoBandeja
{
    public const PARA_RESPONDER = 'para_responder';

    /** Respuesta del bot en camino: generándose, o automática / fuera de horario programada. */
    public static function enCamino($sugerencias)
    {
        return $sugerencias->whereNull('ml_sugerencias.reemplazada_en')->whereNull('ml_sugerencias.descartada_en')
            ->where(fn ($w) => $w
                ->where(fn ($g) => $g->where('ml_sugerencias.estado', MercadoLibreSugerencia::GENERANDO)
                    ->where('ml_sugerencias.created_at', '>=', now()->subSeconds((int) config('bot_mensajeria.sugerencia_vencida_segundos', 120))))
                ->orWhere('ml_sugerencias.automatica', MercadoLibreSugerencia::AUTO_PROGRAMADA)
                ->orWhere('ml_sugerencias.fuera_horario', MercadoLibreSugerencia::FH_PROGRAMADA));
    }

    /** Condición SQL de "para responder" (sirve para contar y para ordenar sin traer todo). */
    public static function soloParaResponder(Builder $conversaciones): Builder
    {
        return $conversaciones->where('ml_conversaciones.estado', 'pendiente')
            ->where(fn ($b) => $b->whereNull('ml_conversaciones.bloqueo_ml')->orWhere('ml_conversaciones.bloqueo_ml', ''))
            ->whereNotExists(fn ($q) => self::enCamino($q->from('ml_sugerencias')->selectRaw('1')
                ->whereColumn('ml_sugerencias.ml_conversacion_id', 'ml_conversaciones.id')));
    }

    /**
     * Ordena "para responder" primero. Se hace con un id IN (subconsulta) para no repetir bindings en un CASE.
     */
    public static function ordenar(Builder $conversaciones): void
    {
        $ids = self::soloParaResponder(MercadoLibreConversacion::query()->select('ml_conversaciones.id'));
        $sql = $ids->toBase();
        $conversaciones->orderByRaw('CASE WHEN ml_conversaciones.id IN ('.$sql->toSql().') THEN 0 ELSE 1 END', $sql->getBindings())
            ->orderByDesc('ml_conversaciones.ultimo_mensaje_en')->orderByDesc('ml_conversaciones.id');
    }

    /**
     * @param  bool  $enCamino  hay una respuesta del bot en camino (withExists `en_camino`)
     * @param  bool|null  $ultimoAutomatico  el último mensaje del negocio lo mandó el bot
     * @return array{clave: string, etiqueta: string, motivo: ?string}
     */
    public static function de(MercadoLibreConversacion $c, bool $enCamino, ?bool $ultimoAutomatico = null): array
    {
        if ($etiqueta = BloqueoConversacionMercadoLibre::etiqueta($c->bloqueo_ml)) {
            return ['clave' => 'bloqueada', 'etiqueta' => $etiqueta, 'motivo' => null];
        }

        return match ($c->estado) {
            'resuelta' => $c->resuelta_por_bot
                ? ['clave' => 'resuelta_bot', 'etiqueta' => 'Resuelta por el bot', 'motivo' => null]
                : ['clave' => 'resuelta', 'etiqueta' => 'Resuelta', 'motivo' => null],
            'respondida', 'cerrada' => ($ultimoAutomatico ?? (bool) $c->mensajes()->where('origen', 'negocio')->reorder('enviado_en', 'desc')->orderByDesc('id')->value('automatica'))
                ? ['clave' => 'respondio_bot', 'etiqueta' => 'Respondió el bot', 'motivo' => null]
                : ['clave' => 'respondida', 'etiqueta' => 'Respondida', 'motivo' => null],
            default => $enCamino
                ? ['clave' => 'bot_respondiendo', 'etiqueta' => 'El bot está respondiendo', 'motivo' => null]
                : ['clave' => self::PARA_RESPONDER, 'etiqueta' => 'Para responder', 'motivo' => self::motivo($c)],
        };
    }

    /** Por qué le toca a una persona, según lo último que decidió el bot. */
    public static function motivo(MercadoLibreConversacion $c): string
    {
        $s = $c->sugerencias()->whereNull('reemplazada_en')->whereNull('descartada_en')->orderByDesc('id')->first();

        return match (true) {
            $s === null => 'Te toca responder',
            $s->estado === MercadoLibreSugerencia::PERSONA => 'Lo ve una persona'.($s->aviso ? ': '.rtrim(lcfirst($s->aviso), '.') : ''),
            $s->estado === MercadoLibreSugerencia::LISTA => 'El bot preparó una respuesta: revisala y mandala',
            $s->estado === MercadoLibreSugerencia::ERROR => (string) ($s->error_mensaje ?: 'El bot no pudo preparar una respuesta'),
            default => 'Te toca responder',
        };
    }

    /**
     * Estado de un reclamo en la pestaña Reclamos.
     *
     * @return array{clave: string, etiqueta: string, motivo: ?string}
     */
    public static function deReclamo(MercadoLibreReclamo $r): array
    {
        if (! $r->abierto()) {
            $benef = (array) ($r->resolucion['benefited'] ?? []);
            $aFavor = in_array('respondent', $benef, true) ? ' · a favor de Pompei' : (in_array('complainant', $benef, true) ? ' · a favor del comprador' : '');

            return ['clave' => 'cerrado', 'etiqueta' => 'Cerrado'.$aFavor, 'motivo' => null];
        }

        if ($r->espera_a_pompei) {
            $vence = $r->accion_obligatoria_vence_en ?? $r->vence_en;
            $motivo = match (true) {
                $r->tieneAccion('return_review_ok', 'return_review_fail') => 'Revisá la devolución',
                $vence !== null && $vence->isFuture() && $vence->diffInHours(now(), true) < 48 => 'Vence en '.self::horas($vence),
                default => 'Te toca responder',
            };

            return ['clave' => self::PARA_RESPONDER, 'etiqueta' => 'Para responder', 'motivo' => $motivo];
        }

        return $r->etapa === 'dispute'
            ? ['clave' => 'mediacion', 'etiqueta' => 'En mediación', 'motivo' => null]
            : ['clave' => 'espera_comprador', 'etiqueta' => 'Espera al comprador', 'motivo' => null];
    }

    private static function horas(\Carbon\CarbonInterface $vence): string
    {
        $h = (int) floor(now()->diffInMinutes($vence, true) / 60);

        return $h < 1 ? 'menos de 1 h' : "{$h} h";
    }
}
