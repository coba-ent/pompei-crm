<?php

namespace App\Http\Controllers\Integraciones;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mensajeria\GuardarConfiguracionBotMercadoLibreRequest;
use App\Http\Requests\Mensajeria\GuardarFueraHorarioBotRequest;
use App\Http\Requests\Mensajeria\GuardarPostventaAutomaticaRequest;
use App\Http\Requests\Mensajeria\GuardarPreguntasAutomaticasRequest;
use App\Http\Requests\Mensajeria\GuardarPrimerContactoReclamosRequest;
use App\Http\Requests\Mensajeria\GuardarTextosReclamosRequest;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Services\MercadoLibre\Bot\CatalogoCasos;
use App\Services\MercadoLibre\Bot\DatosConfiguracionBot;
use App\Services\MercadoLibre\Bot\FueraHorario\HorarioAtencion;
use App\Services\MercadoLibre\Bot\FueraHorario\RespuestaFueraHorario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * Configuración & Ajustes → pestaña Bot de Mercado Libre (la arma DatosConfiguracionBot): encendido (spec 119) y los casos con sus
 * textos, de sólo lectura (spec 126), y lo único que el bot manda sin que una persona apriete enviar,
 * cada cosa con su interruptor: la respuesta fuera de horario (spec 131), las preguntas con respuesta
 * encontrada (spec 133) y la post-venta, con un interruptor general y uno por caso (spec 135).
 */
class MercadoLibreBotConfiguracionController extends Controller
{
    /** La configuración vive en su pestaña de Configuración & Ajustes; esta dirección vieja lleva ahí. */
    public function index(): RedirectResponse
    {
        return redirect()->route('configuracion.index', ['tab' => 'bot_mercadolibre']);
    }

    public function guardar(GuardarConfiguracionBotMercadoLibreRequest $request): JsonResponse
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $configuracion->update([
            'activo' => $request->boolean('activo'),
            'actualizada_por' => $request->user()->id,
            'actualizada_en' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'mensaje' => $configuracion->activo ? 'Bot encendido.' : 'Bot apagado.',
        ]);
    }

    public function guardarFueraHorario(GuardarFueraHorarioBotRequest $request, RespuestaFueraHorario $respuesta, HorarioAtencion $horario): JsonResponse
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $texto = trim((string) $request->input('texto'));
        $configuracion->update([
            'fuera_horario_activa' => $request->boolean('activa'),
            'fuera_horario_espera_minutos' => (int) $request->input('espera_minutos'),
            'horario_atencion' => $request->horario(),
            // Igual al de config = sin personalizar: si se mejora el texto por defecto, le llega.
            'fuera_horario_texto' => $texto === config('bot_mensajeria.fuera_horario.texto') ? null : $texto,
            'actualizada_por' => $request->user()->id,
            'actualizada_en' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'mensaje' => $configuracion->fuera_horario_activa ? 'Respuesta fuera de horario guardada y encendida.' : 'Respuesta fuera de horario guardada (apagada: sólo anota cuándo habría salido).',
            'vista_previa' => $respuesta->texto($texto, $horario->con($request->horario())),
            'aviso' => $configuracion->fuera_horario_activa && ! $configuracion->activo ? 'El bot está apagado: no va a salir nada hasta encenderlo.' : null,
        ]);
    }

    /** Spec 133: prender o apagar las preguntas automáticas. Queda anotado quién y cuándo. */
    public function guardarPreguntasAutomaticas(GuardarPreguntasAutomaticasRequest $request): JsonResponse
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $configuracion->cambiarPreguntasAutomaticas($request->boolean('activa'), $request->user()->id);
        $configuracion->refresh();
        $activa = (bool) $configuracion->preguntas_automaticas;

        return response()->json(array_filter([
            'ok' => true,
            'activa' => $activa,
            'mensaje' => $activa
                ? 'Preguntas automáticas prendidas: el bot responde solo las que sabe.'
                : 'Preguntas automáticas apagadas: vuelven a quedar como sugerencia.',
            'cambiado' => DatosConfiguracionBot::cambiadoPreguntas($configuracion),
            'aviso' => $activa && ! $configuracion->activo ? 'El bot está apagado: no va a salir nada hasta encenderlo.' : null,
        ], fn ($v) => $v !== null));
    }

    /** Spec 136: prender o apagar el primer contacto del bot en los reclamos. Vale para los reclamos que se abran después. */
    public function guardarPrimerContactoReclamos(GuardarPrimerContactoReclamosRequest $request): JsonResponse
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $configuracion->cambiarPrimerContactoReclamos($request->boolean('activa'), $request->user()->id);
        $configuracion->refresh();
        $activa = (bool) $configuracion->reclamos_primer_contacto;

        return response()->json(array_filter([
            'ok' => true,
            'activa' => $activa,
            'mensaje' => $activa
                ? 'Primer contacto prendido: el bot le escribe al comprador en los reclamos nuevos.'
                : 'Primer contacto apagado: los reclamos nuevos quedan para responder a mano.',
            'cambiado' => DatosConfiguracionBot::cambiadoReclamos($configuracion),
            'aviso' => $activa && ! $configuracion->activo ? 'El bot está apagado: no va a salir nada hasta encenderlo.' : null,
        ], fn ($v) => $v !== null));
    }

    /** Spec 136: los textos del primer contacto. */
    public function guardarTextosReclamos(GuardarTextosReclamosRequest $request): JsonResponse
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $textos = [];
        foreach ((array) config('bot_mensajeria.reclamos.textos', []) as $grupo => $zonas) {
            foreach (array_keys((array) $zonas) as $zona) {
                $textos[$grupo][$zona] = trim((string) $request->input("textos.{$grupo}.{$zona}"));
            }
        }
        $configuracion->update(['reclamos_textos' => $textos]);

        return response()->json(['ok' => true, 'mensaje' => 'Textos de los reclamos guardados.']);
    }

    /** Spec 135: prender o apagar la post-venta automática (el general). Queda anotado quién y cuándo. */
    public function guardarPostventaAutomatica(GuardarPostventaAutomaticaRequest $request): JsonResponse
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $configuracion->cambiarPostventaAutomatica($request->boolean('activa'), $request->user()->id);
        $configuracion->refresh();
        $activa = (bool) $configuracion->postventa_automatica;

        return response()->json(array_filter([
            'ok' => true,
            'activa' => $activa,
            'mensaje' => $activa
                ? 'Post-venta automática prendida: salen solos los casos prendidos.'
                : 'Post-venta automática apagada: todo vuelve a quedar como sugerencia.',
            'cambiado' => DatosConfiguracionBot::cambiadoPostventa($configuracion),
            'aviso' => $activa && ! $configuracion->activo ? 'El bot está apagado: no va a salir nada hasta encenderlo.' : null,
        ], fn ($v) => $v !== null));
    }

    /** Spec 135: prender o apagar un caso de post-venta para que salga solo. */
    public function guardarCasoAutomatico(GuardarPostventaAutomaticaRequest $request, string $caso, CatalogoCasos $catalogo): JsonResponse
    {
        abort_unless($catalogo->existe($caso) && $catalogo->modo($caso) !== 'persona', 404);

        $configuracion = MercadoLibreBotConfiguracion::actual();
        $configuracion->cambiarCasoAutomatico($caso, $request->boolean('activa'), $request->user()->id);
        $configuracion->refresh();
        $activa = $configuracion->casoAutomatico($caso);
        $nombre = $catalogo->caso($caso)['nombre'];

        return response()->json(array_filter([
            'ok' => true,
            'caso' => $caso,
            'activa' => $activa,
            'mensaje' => $activa ? "«{$nombre}» sale solo." : "«{$nombre}» vuelve a quedar como sugerencia.",
            'cambiado' => DatosConfiguracionBot::cambiadoCaso($configuracion, $caso),
            'aviso' => match (true) {
                ! $activa => null,
                ! $configuracion->activo => 'El bot está apagado: no va a salir nada hasta encenderlo.',
                ! $configuracion->postventa_automatica => 'La post-venta automática está apagada: no sale nada hasta prenderla.',
                default => null,
            },
        ], fn ($v) => $v !== null));
    }
}
