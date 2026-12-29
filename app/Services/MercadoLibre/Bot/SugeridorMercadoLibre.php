<?php

namespace App\Services\MercadoLibre\Bot;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreGestion;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Models\Integraciones\MercadoLibreOperacionLog;
use App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomaticaPostventa;
use App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomaticaPreguntas;
use App\Services\MercadoLibre\Bot\FueraHorario\RespuestaFueraHorario;
use App\Services\MercadoLibre\Bot\Preguntas\ResultadoPregunta;
use App\Services\MercadoLibre\Bot\Preguntas\SugeridorPreguntas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Decide la última tanda de una conversación y guarda el resultado como sugerencia (spec 126).
 * No envía nada por sí mismo: el envío es de una persona, por EnvioRespuestaMercadoLibre, salvo las
 * respuestas automáticas programadas (specs 131 y 133), que pasan por el mismo circuito.
 */
class SugeridorMercadoLibre
{
    public function __construct(
        private readonly ContextoReal $contextoReal,
        private readonly MotorDecision $motor,
        private readonly GestionesMercadoLibre $gestiones,
        private readonly FacturasDeLaCompra $facturas,
        private readonly ReglasSeguridad $reglas,
        private readonly SugeridorPreguntas $preguntas,
    ) {}

    /** @param MercadoLibreSugerencia|null $pedida fila "generando" creada al pedirla a mano */
    public function evaluar(MercadoLibreConversacion $conversacion, ?MercadoLibreSugerencia $pedida = null): ?MercadoLibreSugerencia
    {
        $ultimo = $conversacion->mensajes()->reorder('enviado_en', 'desc')->orderByDesc('id')->first();

        if ($ultimo?->origen !== 'comprador') {
            return $this->sinNada($conversacion, $pedida);
        }

        $sugerencia = $pedida ?? MercadoLibreSugerencia::create([
            'ml_conversacion_id' => $conversacion->id, 'ml_mensaje_id' => $ultimo->id,
            'estado' => MercadoLibreSugerencia::GENERANDO,
        ]);

        try {
            if ($this->topeDelDiaAlcanzado()) {
                return $this->fallo($sugerencia, 'Se alcanzó el tope de gasto de IA de hoy. Contestá a mano.');
            }

            if ($conversacion->tipo === 'pregunta') {
                return $this->evaluarPregunta($conversacion, $sugerencia, (string) $ultimo->texto);
            }

            $datos = $this->contextoReal->armar($conversacion, $pedida !== null);

            if ($datos === null) { // el negocio contestó mientras tanto
                return $this->sinNada($conversacion, $sugerencia);
            }

            return $this->guardar($conversacion, $sugerencia, $this->motor->decidir($datos['tanda'], $datos['contexto']), $datos);
        } catch (Throwable $e) {
            // Sólo la clase: el mensaje de una excepción puede traer el texto del comprador (FR-030).
            Log::warning('[bot-ml] no se pudo generar una sugerencia', ['sugerencia' => $sugerencia->id, 'error' => class_basename($e)]);

            return $this->fallo($sugerencia, 'No se pudo generar la sugerencia.');
        }
    }

    public function fallo(MercadoLibreSugerencia $sugerencia, string $mensaje, array $datos = []): MercadoLibreSugerencia
    {
        $sugerencia->update(['estado' => MercadoLibreSugerencia::ERROR, 'error_mensaje' => $mensaje, 'generada_en' => now()] + $datos);

        // Un intento fallido anterior del mismo mensaje ya no aporta nada.
        MercadoLibreSugerencia::where('ml_mensaje_id', $sugerencia->ml_mensaje_id)->whereKeyNot($sugerencia->id)
            ->where('estado', MercadoLibreSugerencia::ERROR)->whereNull('reemplazada_en')->update(['reemplazada_en' => now()]);

        $sugerencia->conversacion?->touch();

        return $sugerencia;
    }

    private function sinNada(MercadoLibreConversacion $conversacion, ?MercadoLibreSugerencia $sugerencia): null
    {
        if ($sugerencia) {
            $sugerencia->delete();
            $conversacion->touch();
        }

        return null;
    }

    private function guardar(MercadoLibreConversacion $conversacion, MercadoLibreSugerencia $sugerencia, Decision $d, array $datos): MercadoLibreSugerencia
    {
        $comunes = [
            'ml_mensaje_id' => end($datos['mensaje_ids']),
            'modo' => $d->modo, 'caso' => $d->casoDetectado, 'motivo' => $d->motivo, 'confianza' => $d->confianza,
            'modelo' => $d->modelo, 'costo_usd' => $d->costoUsd, 'deriva' => $d->deriva,
        ];

        if ($d->error !== null) {
            return $this->fallo($sugerencia, 'No se pudo generar la sugerencia: la IA no respondió bien.', $comunes);
        }

        $guardada = DB::transaction(function () use ($conversacion, $sugerencia, $d, $datos, $comunes) {
            $reemplazadas = $this->reemplazarAnteriores($sugerencia, $datos['mensaje_ids']);

            [$estado, $texto, $aviso] = $this->paraPantalla($d, $datos['estado_envio'], $sugerencia->pedida_por !== null);
            [$estado, $texto, $aviso, $adjuntos] = $this->conFactura($conversacion, $d, $estado, $texto, $aviso);
            $texto = SaludoInicial::ajustar($conversacion, $texto);

            $sugerencia->update([
                'estado' => $estado, 'texto_sugerido' => $texto, 'aviso' => $aviso, 'generada_en' => now(), 'adjuntos' => $adjuntos,
                'modo' => match (true) {
                    $adjuntos !== null => Decision::AUTOMATICO,
                    $d->atiende() && $texto === null => Decision::PERSONA,
                    default => $d->modo,
                },
            ] + $comunes);

            if ($tipo = $this->gestionDe($d)) {
                $detalle = trim($datos['tanda']->texto().($datos['tanda']->tieneAdjunto() ? "\n(mandó adjuntos)" : ''));
                $this->gestiones->abrir($sugerencia, $tipo, $detalle, $reemplazadas);
            }

            if ($estado === MercadoLibreSugerencia::LISTA) {
                $this->unificarRepetidas($sugerencia);
            }

            $conversacion->touch();

            return $sugerencia;
        });

        self::programarPostventa($guardada);

        // También el "gracias" que llega después de que contestó una persona (regla "ya atendido"): es el caso más común.
        $cierre = $d->modo === Decision::NO_CONTESTA
            || ($d->modo === Decision::NO_INTERVIENE && $this->reglas->esCierre($texto = $datos['tanda']->texto()) && $this->reglas->palabraDeRiesgo($texto) === null);
        if ($guardada->estado === MercadoLibreSugerencia::SIN_ACCION && $cierre
            && MercadoLibreBotConfiguracion::actual()->postventaAutomatica()) {
            $this->resolverCierre($conversacion, $guardada);
        }

        return $guardada;
    }

    /**
     * Spec 136 (US3): un "gracias" con la automática del área prendida no queda para responder: el bot
     * da la conversación por resuelta, sin usuario y sin tocar lo pendiente. No le escribe al comprador.
     * Si vuelve a escribir, recalcularEstado() la devuelve a pendiente y borra la marca.
     */
    private function resolverCierre(MercadoLibreConversacion $conversacion, MercadoLibreSugerencia $sugerencia): void
    {
        try {
            DB::transaction(function () use ($conversacion, $sugerencia) {
                $c = MercadoLibreConversacion::lockForUpdate()->find($conversacion->id);
                $ultimo = $c?->ultimoMensaje();

                if (! $c || $c->estado !== 'pendiente' || $ultimo?->id !== $sugerencia->ml_mensaje_id) {
                    return;
                }

                $c->fill(['resuelta_en' => now()->startOfSecond(), 'resuelta_por' => null, 'resuelta_mensaje_id' => $ultimo->id]);
                $c->recalcularEstado();
                $c->resuelta_por_bot = true;
                $c->save();

                MercadoLibreOperacionLog::registrar([
                    'operacion' => 'bot_resolvio_conversacion', 'metodo' => 'INTERNO', 'endpoint' => "conversacion/{$c->id}",
                    'sentido' => 'interno', 'resultado' => 'exito', 'mensaje_error' => "sugerencia {$sugerencia->id}: mensaje de cierre",
                ]);
            });
        } catch (Throwable $e) {
            Log::warning('[bot-ml] no se pudo resolver el mensaje de cierre', ['sugerencia' => $sugerencia->id, 'error' => class_basename($e)]);
        }
    }

    /** Spec 135: con el caso prendido, la sugerencia de post-venta sale sola. Una falla acá no toca la sugerencia. */
    public static function programarPostventa(MercadoLibreSugerencia $sugerencia): void
    {
        try {
            app(RespuestaAutomaticaPostventa::class)->programar($sugerencia);
        } catch (Throwable $e) {
            Log::warning('[bot-ml] no se pudo programar la respuesta automática de post-venta', ['sugerencia' => $sugerencia->id, 'error' => class_basename($e)]);
        }
    }

    /**
     * Decisiones anteriores sobre los mismos mensajes (R2). Las descartadas no se tocan: son errores
     * del bot marcados por una persona y el informe las tiene que contar (FR-023).
     *
     * @param  list<int>  $mensajeIds
     * @return list<int>
     */
    private function reemplazarAnteriores(MercadoLibreSugerencia $sugerencia, array $mensajeIds): array
    {
        $ids = MercadoLibreSugerencia::where('ml_conversacion_id', $sugerencia->ml_conversacion_id)
            ->whereKeyNot($sugerencia->id)->whereNull('reemplazada_en')->whereNull('descartada_en')
            ->whereIn('ml_mensaje_id', $mensajeIds)->pluck('id')->all();
        MercadoLibreSugerencia::whereKey($ids)->update(['reemplazada_en' => now()]);

        return $ids;
    }

    /**
     * Insistió con lo mismo en otro momento y todavía no se le contestó: alcanza con una respuesta, la
     * última. Las que tiene que ver una persona no se tocan: pueden decir algo distinto.
     */
    private function unificarRepetidas(MercadoLibreSugerencia $sugerencia): void
    {
        $ids = MercadoLibreSugerencia::where('ml_conversacion_id', $sugerencia->ml_conversacion_id)
            ->whereKeyNot($sugerencia->id)->vigentes()
            ->where('origen', MercadoLibreSugerencia::DE_MENSAJE)
            ->where('estado', MercadoLibreSugerencia::LISTA)
            ->where('caso', $sugerencia->caso)->pluck('id')->all();

        if ($ids === []) {
            return;
        }

        MercadoLibreSugerencia::whereKey($ids)->update(['reemplazada_en' => now()]);
        // La gestión sigue a la sugerencia que queda a la vista: "No corresponde" la tiene que cerrar.
        MercadoLibreGestion::abiertas()->whereIn('ml_sugerencia_id', $ids)->update(['ml_sugerencia_id' => $sugerencia->id]);
    }

    /**
     * Pregunta de una publicación (spec 128): no tiene texto fijo, se busca la respuesta. "Persona
     * reciente", "ya atendido" y "derivada" no valen acá: cada pregunta necesita su propia respuesta.
     */
    private function evaluarPregunta(MercadoLibreConversacion $conversacion, MercadoLibreSugerencia $sugerencia, string $texto): ?MercadoLibreSugerencia
    {
        $aMano = $sugerencia->pedida_por !== null;

        if ($this->reglas->palabraDeRiesgo($texto) !== null || $this->reglas->esCierre($texto)) {
            $riesgo = $this->reglas->palabraDeRiesgo($texto) !== null;
            $sugerencia->update([
                'estado' => $riesgo || $aMano ? MercadoLibreSugerencia::PERSONA : MercadoLibreSugerencia::SIN_ACCION,
                'modo' => $riesgo ? Decision::PERSONA : Decision::NO_CONTESTA, 'motivo' => $riesgo ? 'regla: riesgo' : 'regla: mensaje de cierre',
                'aviso' => $riesgo ? 'Tiene palabras de queja seria o reclamo.' : 'Parece un mensaje de cierre, no hace falta contestar.',
                'generada_en' => now(),
            ]);
            $conversacion->touch();

            if (! $riesgo && ! $aMano && MercadoLibreBotConfiguracion::actual()->preguntasAutomaticas()) {
                $this->resolverCierre($conversacion, $sugerencia);
            }

            return $sugerencia;
        }

        ['resultado' => $r, 'mensaje_ids' => $ids] = $this->preguntas->decidir($conversacion);
        $comunes = [
            'caso' => MercadoLibreSugerencia::PREGUNTA, 'motivo' => $r->motivo, 'confianza' => $r->confianza,
            'modelo' => $r->modelo, 'costo_usd' => $r->costoUsd,
        ];

        if ($r->error !== null) {
            return $this->fallo($sugerencia, $r->error, $comunes);
        }

        // La contestaron mientras se buscaba (el contestador de la cuenta o una persona).
        if ($conversacion->mensajes()->reorder('enviado_en', 'desc')->orderByDesc('id')->value('origen') !== 'comprador') {
            $sugerencia->update(['estado' => MercadoLibreSugerencia::SIN_ACCION, 'modo' => Decision::NO_INTERVIENE, 'generada_en' => now()] + $comunes);
            $conversacion->touch();

            return $sugerencia;
        }

        $guardada = DB::transaction(function () use ($conversacion, $sugerencia, $r, $ids, $comunes) {
            $this->reemplazarAnteriores($sugerencia, $ids);
            $responde = $r->resultado === ResultadoPregunta::RESPONDE;
            $sugerencia->update([
                'estado' => $responde ? MercadoLibreSugerencia::LISTA : MercadoLibreSugerencia::PERSONA,
                'modo' => $responde ? Decision::SUGERENCIA : Decision::PERSONA,
                'texto_sugerido' => SaludoInicial::ajustar($conversacion, $r->texto), 'fuentes' => $r->fuentes ?: null, 'generada_en' => now(),
            ] + $comunes);
            $conversacion->touch();

            return $sugerencia;
        });

        // Spec 131: si no supo contestar y es fuera de horario, queda programada la respuesta automática.
        // Una falla acá no puede tocar la sugerencia ya guardada (FR-008).
        try {
            app(RespuestaFueraHorario::class)->programar($guardada);
        } catch (Throwable $e) {
            Log::warning('[bot-ml] no se pudo programar la respuesta fuera de horario', ['sugerencia' => $guardada->id, 'error' => class_basename($e)]);
        }

        // Spec 133: con el interruptor de preguntas automáticas, la respuesta encontrada sale sola. Una
        // falla acá tampoco toca la sugerencia.
        try {
            app(RespuestaAutomaticaPreguntas::class)->programar($guardada);
        } catch (Throwable $e) {
            Log::warning('[bot-ml] no se pudo programar la respuesta automática', ['sugerencia' => $guardada->id, 'error' => class_basename($e)]);
        }

        return $guardada;
    }

    /** @return array{0: string, 1: ?string, 2: ?string} estado, texto y aviso */
    private function paraPantalla(Decision $d, ?string $estadoEnvio, bool $aMano): array
    {
        if ($d->atiende()) {
            $texto = $estadoEnvio !== null ? str_replace('{estado_envio}', $estadoEnvio, (string) $d->texto) : (string) $d->texto;

            // Una plantilla sin completar no puede llegar a la pantalla (R4).
            return str_contains($texto, '{')
                ? [MercadoLibreSugerencia::PERSONA, null, 'El envío figura entregado o con un problema, o no se pudo consultar en Mercado Libre.']
                : [MercadoLibreSugerencia::LISTA, $texto, null];
        }

        if ($d->modo === Decision::PERSONA) {
            return [MercadoLibreSugerencia::PERSONA, null, $this->avisoPersona($d)];
        }

        // Cierre, sólo foto o persona reciente: no se muestra, salvo que la hayan pedido a mano.
        return $aMano
            ? [MercadoLibreSugerencia::PERSONA, null, $d->modo === Decision::ESPERAR
                ? 'Sólo mandó adjuntos: hay que mirarlos en Mercado Libre.'
                : 'Parece un mensaje de cierre, no hace falta contestar.']
            : [MercadoLibreSugerencia::SIN_ACCION, null, null];
    }

    /**
     * Pidió la factura: si ya está y es la correcta va adjunta, con su texto (spec 127). Si el caso
     * ya se había atendido sólo interviene cuando la factura todavía no se le mandó (FR-019).
     *
     * @return array{0: string, 1: ?string, 2: ?string, 3: list<int>|null}
     */
    private function conFactura(MercadoLibreConversacion $conversacion, Decision $d, string $estado, ?string $texto, ?string $aviso): array
    {
        $yaAtendido = $d->modo === Decision::NO_INTERVIENE;

        if ($d->casoDetectado !== 'factura' || ! ($d->atiende() || $yaAtendido)) {
            return [$estado, $texto, $aviso, null];
        }

        $r = $this->facturas->para($conversacion);

        if ($yaAtendido && (! $r->ok() || array_diff($r->ids(), $this->facturas->enviadas($conversacion)) === [])) {
            return [$estado, $texto, $aviso, null];
        }

        if ($r->ok()) {
            return [MercadoLibreSugerencia::LISTA, $this->textoConFactura($r), null, $r->ids()];
        }

        return $r->motivo === ResultadoFacturas::ESTA_MAL
            ? [MercadoLibreSugerencia::PERSONA, null, $r->texto, null]
            : [$estado, $texto, $r->texto, null];
    }

    public function textoConFactura(ResultadoFacturas $r): string
    {
        return (string) $this->motor->catalogo()->caso('factura')['textos'][count($r->facturas) > 1 ? 'con_facturas' : 'con_factura'];
    }

    private function avisoPersona(Decision $d): string
    {
        return match (true) {
            $d->casoDetectado === null => 'Tiene palabras de queja seria o reclamo.',
            $d->faltaContexto && $d->casoDetectado === 'entrega' => 'No se pudo saber si va por cadetería o Mercado Envíos.',
            $d->faltaContexto => 'No hay un texto aprobado para este producto.',
            $d->casoDetectado === 'otro' => 'No es ninguno de los casos que el bot conoce.',
            $this->motor->catalogo()->modo($d->casoDetectado) === 'persona' => 'Este caso lo contesta siempre una persona.',
            default => 'El bot no está seguro de que sea este caso.',
        };
    }

    /**
     * El pedido del comprador existe aunque no haya texto para sugerir (falta el envío) o ya se
     * le haya contestado ese caso. Con confianza baja no: el caso no es seguro (FR-015).
     */
    private function gestionDe(Decision $d): ?string
    {
        $seguro = $d->atiende() || $d->faltaContexto || $d->modo === Decision::NO_INTERVIENE;

        return $seguro && $d->casoDetectado ? $this->motor->catalogo()->gestion($d->casoDetectado) : null;
    }

    private function topeDelDiaAlcanzado(): bool
    {
        $inicio = now()->setTimezone(config('app.display_timezone'))->startOfDay()->utc();

        return (float) MercadoLibreSugerencia::where('created_at', '>=', $inicio)->sum('costo_usd')
            >= (float) config('bot_mensajeria.ia.tope_usd_por_dia', 0.5);
    }
}
