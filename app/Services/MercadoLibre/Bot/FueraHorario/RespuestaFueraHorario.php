<?php

namespace App\Services\MercadoLibre\Bot\FueraHorario;

use App\Jobs\EnviarRespuestaFueraHorario;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use App\Services\MercadoLibre\Mensajeria\EnvioRespuestaMercadoLibre;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Respuesta automática a las preguntas que el bot no supo contestar, fuera del horario de atención
 * (spec 131). Es el primer envío del bot sin que una persona apriete enviar: gasta la única respuesta
 * que admite la pregunta, así que sale sólo si se cumple todo FR-001. Sale sólo con el modo Automático
 * del bot (spec 132); con Sugerencias anota "simulada".
 */
class RespuestaFueraHorario
{
    public function __construct(
        private HorarioAtencion $horario,
        private ClienteMercadoLibre $cliente,
        private EnvioRespuestaMercadoLibre $envio,
    ) {}

    /** Desde la decisión del bot sobre una pregunta sin respuesta encontrada (R1). */
    public function programar(S $s): void
    {
        $s->loadMissing(['conversacion', 'mensaje']);

        if ($s->caso !== S::PREGUNTA || $s->estado !== S::PERSONA || $s->pedida_por !== null || $s->reemplazada_en !== null
            || $s->conversacion?->tipo !== 'pregunta' || ! $s->mensaje
            || ! $this->horario->fueraDeHorario(CarbonImmutable::parse($s->mensaje->enviado_en))) {
            return;
        }

        $s->update(['fuera_horario' => S::FH_PROGRAMADA, 'fuera_horario_en' => now()]);

        EnviarRespuestaFueraHorario::dispatch($s->id)
            ->delay(now()->addMinutes(MercadoLibreBotConfiguracion::actual()->esperaFueraHorario()));
    }

    /** Pasada la espera: vuelve a comprobar todo y manda, simula o anota por qué no (FR-007). */
    public function resolver(S $s): void
    {
        if ($s->fuera_horario !== S::FH_PROGRAMADA) {
            return; // ya se resolvió: una sola vez por pregunta
        }

        $config = MercadoLibreBotConfiguracion::actual();
        $conversacion = $s->conversacion;

        if (! $config->activo) {
            $this->marcar($s, null); // con el bot apagado no se anota nada (US2-5)

            return;
        }

        $ultimo = $conversacion?->mensajes()->reorder('enviado_en', 'desc')->orderByDesc('id')->first();

        if ($s->reemplazada_en !== null || $s->descartada_en !== null || ! $ultimo
            || $ultimo->origen !== 'comprador' || (int) $ultimo->id !== (int) $s->ml_mensaje_id) {
            $this->marcar($s, S::FH_NO_HIZO_FALTA, 'Alguien contestó o el comprador volvió a escribir.');

            return;
        }

        if (! $this->horario->fueraDeHorario(now())) {
            $this->marcar($s, S::FH_EN_HORARIO);

            return;
        }

        $resueltas = [S::FH_ENVIADA, S::FH_SIMULADA];
        $hoy = CarbonImmutable::now((string) config('app.display_timezone'))->startOfDay()->utc();
        if (S::whereIn('fuera_horario', $resueltas)->where('fuera_horario_en', '>=', $hoy)->count() >= (int) config('bot_mensajeria.fuera_horario.tope_por_dia', 30)) {
            $this->marcar($s, S::FH_TOPE);

            return;
        }

        $ventana = now()->subHours((int) config('bot_mensajeria.fuera_horario.ventana_repeticion_horas', 12));
        if (S::where('ml_conversacion_id', $s->ml_conversacion_id)->whereKeyNot($s->id)->whereIn('fuera_horario', $resueltas)->where('fuera_horario_en', '>=', $ventana)->exists()) {
            $this->marcar($s, S::FH_REPETIDA);

            return;
        }

        $pregunta = $this->cliente->obtener('mensajeria_pregunta_detalle', '/questions/'.$s->mensaje->ml_id);
        if ($pregunta->fallo() || ! is_array($pregunta->datos) || ! isset($pregunta->datos['status'])) {
            $this->marcar($s, S::FH_FALLIDA, 'No se pudo consultar la pregunta en Mercado Libre.');

            return;
        }
        if ($pregunta->datos['status'] !== 'UNANSWERED') {
            $this->marcar($s, S::FH_NO_HIZO_FALTA, 'Mercado Libre la informa como '.$pregunta->datos['status'].'.');

            return;
        }

        if (! $config->automatico()) { // modo Sugerencias: modo prueba (spec 132)
            $this->marcar($s, S::FH_SIMULADA);

            return;
        }

        $resultado = $this->envio->enviar($conversacion, $this->texto(), null, null, false, true);

        $resultado['ok']
            ? $this->marcar($s, S::FH_ENVIADA)
            : $this->marcar($s, S::FH_FALLIDA, mb_substr((string) ($resultado['message'] ?? 'Mercado Libre rechazó el envío.'), 0, 255));

        if (! $resultado['ok']) {
            Log::warning('[bot-ml] no salió la respuesta fuera de horario', ['sugerencia' => $s->id, 'status' => $resultado['status'] ?? null]);
        }
    }

    /** El texto configurado con el horario en palabras (FR-004). */
    public function texto(?string $plantilla = null, ?HorarioAtencion $horario = null): string
    {
        $plantilla ??= MercadoLibreBotConfiguracion::actual()->textoFueraHorario();

        return str_replace('{horario}', ($horario ?? $this->horario)->enPalabras(), $plantilla);
    }

    private function marcar(S $s, ?string $estado, ?string $detalle = null): void
    {
        // Sólo desde "programada": si dos trabajos corren a la vez, uno solo gana.
        S::whereKey($s->id)->where('fuera_horario', S::FH_PROGRAMADA)->update([
            'fuera_horario' => $estado,
            'fuera_horario_en' => $estado === null ? null : now(),
            'fuera_horario_detalle' => $detalle,
        ]);
        $s->refresh();
    }
}
