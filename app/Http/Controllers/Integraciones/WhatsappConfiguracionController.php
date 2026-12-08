<?php

namespace App\Http\Controllers\Integraciones;

use App\Enums\Whatsapp\EstadoConexionWhatsapp;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Http\Controllers\Controller;
use App\Models\Integraciones\WhatsappConfiguracion;
use App\Models\Integraciones\WhatsappMensaje;
use App\Models\Integraciones\WhatsappPlantilla;
use App\Models\Integraciones\WhatsappUsoPlantilla;
use App\Services\Whatsapp\ClienteWhatsapp;
use App\Services\Whatsapp\Documentos\DocumentosEnviables;
use App\Services\Whatsapp\EnviadorDocumentos;
use App\Services\Whatsapp\NormalizadorTelefono;
use App\Services\Whatsapp\PlantillasSugeridas;
use App\Services\Whatsapp\RenderizadorPlantilla;
use App\Services\Whatsapp\SincronizadorPlantillas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Yajra\DataTables\Facades\DataTables;

/**
 * Spec 117 — Configuración & Ajustes → WhatsApp (sólo Admin: lo aplica el grupo de rutas).
 * Contrato: `specs/117-whatsapp-cloud-api/contracts/endpoints-crm.md`.
 *
 * Ninguna respuesta incluye el token, el App Secret ni el PIN.
 */
class WhatsappConfiguracionController extends Controller
{
    public function __construct(private readonly ClienteWhatsapp $cliente) {}

    public function estado(): JsonResponse
    {
        return response()->json($this->estadoActual());
    }

    public function guardar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'phone_number_id' => ['required', 'string', 'regex:/^\d{5,30}$/'],
            'waba_id' => ['required', 'string', 'regex:/^\d{5,30}$/'],
            'app_id' => ['nullable', 'string', 'regex:/^\d{5,30}$/'],
            'version_api' => ['required', 'string', 'regex:/^v\d{1,3}\.\d{1,2}$/'],
            'app_secret' => ['nullable', 'string', 'max:255'],
            'access_token' => ['nullable', 'string', 'max:2000'],
        ], [
            'phone_number_id.regex' => 'El Phone Number ID son sólo números (no es el número de teléfono: es el identificador que muestra Meta).',
            'waba_id.regex' => 'El WABA ID son sólo números.',
            'app_id.regex' => 'El App ID son sólo números.',
            'version_api.regex' => 'La versión tiene el formato v23.0.',
        ], [
            'phone_number_id' => 'Phone Number ID',
            'waba_id' => 'WABA ID',
            'app_id' => 'App ID',
            'version_api' => 'versión de la API',
        ]);

        $configuracion = WhatsappConfiguracion::instancia();

        // Un secreto en blanco conserva el guardado (FR-002).
        foreach (['app_secret', 'access_token'] as $secreto) {
            if (blank($datos[$secreto] ?? null)) {
                unset($datos[$secreto]);
            } else {
                $datos[$secreto] = trim($datos[$secreto]);
            }
        }

        $configuracion->fill($datos + ['actualizada_por' => $request->user()->id]);

        if (! filled($configuracion->app_secret) || ! filled($configuracion->access_token)) {
            return response()->json([
                'ok' => false,
                'errors' => ['access_token' => ['Cargá el token permanente y el App Secret (sólo se piden la primera vez).']],
            ], 422);
        }

        // Cambiar credenciales obliga a volver a probar la conexión.
        if ($configuracion->isDirty()) {
            $configuracion->estado = EstadoConexionWhatsapp::NoConfigurada;
            $configuracion->ultimo_error = null;
        }
        $configuracion->save();

        return response()->json([
            'ok' => true,
            'mensaje' => 'Configuración guardada. Probá la conexión para activarla.',
            'estado' => $this->estadoActual(),
        ]);
    }

    public function probar(): JsonResponse
    {
        $configuracion = WhatsappConfiguracion::instancia();
        if (! $configuracion->configurada()) {
            return response()->json(['ok' => false, 'mensaje' => 'Primero cargá y guardá las credenciales.'], 422);
        }

        $r = $this->cliente->numero();
        $configuracion->refresh();

        if (! $r->ok) {
            if ($configuracion->estado !== EstadoConexionWhatsapp::Caida) {
                $configuracion->marcarCaida((string) $r->mensajeError);
            }

            return response()->json(['ok' => false, 'mensaje' => $r->mensajeError, 'estado' => $this->estadoActual()]);
        }

        $configuracion->forceFill([
            'estado' => EstadoConexionWhatsapp::Conectada,
            'ultimo_error' => null,
            'numero_visible' => $r->get('display_phone_number'),
            'nombre_visible' => $r->get('verified_name'),
            'estado_nombre' => $r->get('name_status'),
            'estado_numero' => $r->get('status'),
            'calidad' => $r->get('quality_rating'),
            'limite_mensajeria' => $r->get('whatsapp_business_manager_messaging_limit'),
            'verificada_en' => Carbon::now(),
        ])->save();

        return response()->json(['ok' => true, 'mensaje' => 'Conexión verificada con Meta.', 'estado' => $this->estadoActual()]);
    }

    public function regenerarVerifyToken(): JsonResponse
    {
        $configuracion = WhatsappConfiguracion::instancia();
        $configuracion->forceFill(['verify_token' => WhatsappConfiguracion::nuevoVerifyToken()])->save();

        return response()->json([
            'ok' => true,
            'mensaje' => 'Token de verificación regenerado. Actualizalo también en Meta.',
            'verify_token' => $configuracion->verify_token,
        ]);
    }

    public function registrarNumero(Request $request): JsonResponse
    {
        $request->validate(['pin' => ['required', 'digits:6']], ['pin.digits' => 'El PIN son 6 dígitos.'], ['pin' => 'PIN']);

        $r = $this->cliente->registrar((string) $request->input('pin'));

        return response()->json([
            'ok' => $r->ok,
            'mensaje' => $r->ok ? 'Número registrado para la API de WhatsApp.' : $r->mensajeError,
        ]);
    }

    // ---------------------------------------------------------------- plantillas y usos

    public function plantillas(): JsonResponse
    {
        return response()->json([
            'plantillas' => WhatsappPlantilla::query()->orderBy('nombre')->get()->map(fn (WhatsappPlantilla $p) => self::plantillaJson($p)),
            'sincronizadas_en' => WhatsappConfiguracion::instancia()->plantillas_sincronizadas_en?->format('d/m/Y H:i'),
            'sugeridas' => collect(UsoPlantilla::cases())->map(fn (UsoPlantilla $u) => [
                'uso' => $u->value,
                'etiqueta' => $u->etiqueta(),
                'nombre' => $u->nombrePlantillaSugerida(),
                'existe' => WhatsappPlantilla::query()->where('nombre', $u->nombrePlantillaSugerida())->where('estado', '!=', WhatsappPlantilla::ESTADO_ELIMINADA)->exists(),
            ]),
        ]);
    }

    public function sincronizarPlantillas(SincronizadorPlantillas $sincronizador): JsonResponse
    {
        $r = $sincronizador->sincronizar();
        if (! $r->ok) {
            return response()->json(['ok' => false, 'mensaje' => $r->mensajeError]);
        }

        return response()->json([
            'ok' => true,
            'mensaje' => count($r->get('data', [])).' plantilla(s) sincronizada(s).',
        ]);
    }

    public function crearSugerida(string $uso, PlantillasSugeridas $sugeridas): JsonResponse
    {
        $uso = UsoPlantilla::tryFrom($uso) ?? abort(404);
        $resultado = $sugeridas->crear($uso);

        return response()->json([
            'ok' => $resultado['ok'],
            'mensaje' => $resultado['mensaje'],
        ], $resultado['status']);
    }

    public function usos(RenderizadorPlantilla $renderizador): JsonResponse
    {
        return response()->json([
            'usos' => collect(UsoPlantilla::cases())->map(function (UsoPlantilla $uso) use ($renderizador) {
                $asignacion = WhatsappUsoPlantilla::para($uso);
                $plantilla = $asignacion->plantilla;
                $motivo = $asignacion->exists ? $asignacion->motivoNoListo() : 'No hay una plantilla asignada.';

                $vistaPrevia = null;
                if ($plantilla) {
                    $ejemplos = collect($uso->datos())->mapWithKeys(fn ($d) => [$d->value => $d->ejemplo()])->all();
                    $vistaPrevia = $renderizador->vistaPrevia($plantilla, $renderizador->valores($plantilla, $asignacion->mapa_variables ?? [], $ejemplos));
                }

                return [
                    'uso' => $uso->value,
                    'etiqueta' => $uso->etiqueta(),
                    'requiere_documento' => $uso->requiereDocumento(),
                    // Spec 118: los usos de Seguimientos son Marketing a propósito; no se advierte.
                    'marketing_esperado' => $uso->categoriaSugerida() === 'MARKETING',
                    'datos' => collect($uso->datos())->map(fn ($d) => ['clave' => $d->value, 'etiqueta' => $d->etiqueta()])->values(),
                    'plantilla_id' => $plantilla?->id,
                    'plantilla' => $plantilla ? self::plantillaJson($plantilla) : null,
                    'mapa_variables' => (object) ($asignacion->mapa_variables ?? []),
                    'listo' => $motivo === null,
                    'motivo' => $motivo,
                    'vista_previa' => $vistaPrevia,
                ];
            })->values(),
        ]);
    }

    public function asignarUso(Request $request, string $uso): JsonResponse
    {
        $uso = UsoPlantilla::tryFrom($uso) ?? abort(404);

        $request->validate([
            'plantilla_id' => ['required', 'integer', 'exists:wa_plantillas,id'],
            'mapa_variables' => ['nullable', 'array'],
            'mapa_variables.*' => ['nullable', 'string'],
        ], [], ['plantilla_id' => 'plantilla']);

        $plantilla = WhatsappPlantilla::findOrFail($request->integer('plantilla_id'));
        $mapa = array_map('strval', array_filter((array) $request->input('mapa_variables', []), fn ($v) => filled($v)));

        $errores = [];
        if (! $plantilla->aprobada()) {
            $errores['plantilla_id'][] = 'Sólo se pueden asignar plantillas aprobadas por Meta.';
        }
        if ($uso->requiereDocumento() && ! $plantilla->conDocumento()) {
            $errores['plantilla_id'][] = 'Para enviar documentos, la plantilla tiene que tener encabezado de tipo Documento (PDF).';
        }
        if (! $uso->requiereDocumento() && $plantilla->conDocumento()) {
            $errores['plantilla_id'][] = 'Este uso no manda PDF: elegí una plantilla sin encabezado de documento.';
        }
        foreach ($plantilla->listaVariables() as $variable) {
            $dato = $mapa[$variable] ?? null;
            if (! $dato) {
                $errores['mapa_variables.'.$variable][] = 'Elegí qué dato va en {{'.$variable.'}}.';
            } elseif (! $uso->admiteDato($dato)) {
                $errores['mapa_variables.'.$variable][] = 'Ese dato no está disponible para '.$uso->etiqueta().'.';
            }
        }
        if ($errores !== []) {
            return response()->json(['ok' => false, 'message' => 'Revisá la asignación.', 'errors' => $errores], 422);
        }

        $asignacion = WhatsappUsoPlantilla::para($uso);
        $asignacion->fill([
            'plantilla_id' => $plantilla->id,
            'mapa_variables' => array_intersect_key($mapa, array_flip($plantilla->listaVariables())),
            'actualizado_por' => $request->user()->id,
        ])->save();

        return response()->json(['ok' => true, 'mensaje' => 'Plantilla asignada a "'.$uso->etiqueta().'".']);
    }

    // ---------------------------------------------------------------- prueba e historial

    public function mensajePrueba(Request $request, EnviadorDocumentos $enviador, PlantillasSugeridas $sugeridas): JsonResponse
    {
        $request->validate([
            'telefono' => ['required', 'string'],
            'plantilla_id' => ['required', 'integer', 'exists:wa_plantillas,id'],
        ], [], ['plantilla_id' => 'plantilla', 'telefono' => 'teléfono']);

        $telefono = app(NormalizadorTelefono::class)->paraEnvio($request->input('telefono'));
        if ($telefono === null) {
            return response()->json(['ok' => false, 'errors' => ['telefono' => [NormalizadorTelefono::AYUDA_ENVIO]]], 422);
        }

        $plantilla = WhatsappPlantilla::findOrFail($request->integer('plantilla_id'));
        if (! $plantilla->aprobada()) {
            return response()->json(['ok' => false, 'errors' => ['plantilla_id' => ['La plantilla todavía no está aprobada por Meta.']]], 422);
        }

        $r = $enviador->enviarPrueba($plantilla, $telefono,$request->user(), $sugeridas);

        return response()->json(['ok' => $r['ok'], 'mensaje' => $r['mensaje']], $r['status']);
    }

    public function historialData(Request $request, DocumentosEnviables $documentos)
    {
        $query = WhatsappMensaje::query()
            ->salientes()
            ->with(['cliente:id,nombre', 'usuario:id,name', 'plantilla:id,nombre'])
            ->select('wa_mensajes.*');

        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        }
        if ($desde = $request->input('desde')) {
            $query->where('created_at', '>=', Carbon::parse($desde)->startOfDay());
        }
        if ($hasta = $request->input('hasta')) {
            $query->where('created_at', '<=', Carbon::parse($hasta)->endOfDay());
        }

        return DataTables::eloquent($query)
            ->editColumn('created_at', fn (WhatsappMensaje $m) => $m->created_at?->format('d/m/Y H:i'))
            ->addColumn('documento', function (WhatsappMensaje $m) use ($documentos) {
                $etiqueta = e($m->origen_etiqueta ?: '-');
                if ($m->es_prueba || ! $m->origen_tipo || ! $m->origen_id) {
                    return $etiqueta;
                }
                $doc = $documentos->resolver($m->origen_tipo, (int) $m->origen_id);

                return $doc ? '<a href="'.e($doc->url()).'">'.$etiqueta.'</a>' : $etiqueta.' <span class="text-muted small">(eliminado)</span>';
            })
            ->addColumn('cliente_nombre', fn (WhatsappMensaje $m) => e($m->cliente?->nombre ?? '-'))
            ->addColumn('plantilla_nombre', fn (WhatsappMensaje $m) => e($m->plantilla?->nombre ?? '-'))
            ->addColumn('usuario_nombre', fn (WhatsappMensaje $m) => e($m->usuario?->name ?? '-'))
            ->addColumn('estado_html', fn (WhatsappMensaje $m) => '<span class="badge bg-'.$m->estado->badge().'">'.e($m->estado->etiqueta()).'</span>')
            ->editColumn('error_mensaje', fn (WhatsappMensaje $m) => e((string) $m->error_mensaje))
            ->filterColumn('cliente_nombre', fn ($q, $k) => $q->whereHas('cliente', fn ($c) => $c->where('nombre', 'like', '%'.$k.'%')))
            ->filterColumn('documento', fn ($q, $k) => $q->where('origen_etiqueta', 'like', '%'.$k.'%'))
            ->orderColumn('documento', 'origen_etiqueta $1')
            ->rawColumns(['documento', 'estado_html'])
            ->toJson();
    }

    // ----------------------------------------------------------------

    private function estadoActual(): array
    {
        $c = WhatsappConfiguracion::instancia();

        return [
            'estado' => $c->estado->value,
            'estado_etiqueta' => $c->estado->etiqueta(),
            'estado_badge' => $c->estado->badge(),
            'ultimo_error' => $c->ultimo_error,
            'numero_visible' => $c->numero_visible,
            'nombre_visible' => $c->nombre_visible,
            'estado_nombre' => $c->estado_nombre,
            'estado_numero' => $c->estado_numero,
            'calidad' => $c->calidad,
            'limite_mensajeria' => $c->limite_mensajeria,
            'verificada_en' => $c->verificada_en?->format('d/m/Y H:i'),
            'ultimo_webhook_en' => $c->ultimo_webhook_en?->format('d/m/Y H:i'),
            'credenciales' => [
                'phone_number_id' => $c->phone_number_id,
                'waba_id' => $c->waba_id,
                'app_id' => $c->app_id,
                'version_api' => $c->version_api,
                'app_secret_mascara' => $c->mascara('app_secret'),
                'access_token_mascara' => $c->mascara('access_token'),
            ],
            'webhook' => [
                'url' => route('webhooks.whatsapp'),
                'verify_token' => $c->verify_token,
            ],
        ];
    }

    private static function plantillaJson(WhatsappPlantilla $p): array
    {
        return [
            'id' => $p->id,
            'nombre' => $p->nombre,
            'idioma' => $p->idioma,
            'categoria' => $p->categoria,
            'es_marketing' => $p->esMarketing(),
            'estado' => $p->estado,
            'estado_etiqueta' => $p->etiquetaEstado(),
            'aprobada' => $p->aprobada(),
            'tipo_encabezado' => $p->tipo_encabezado,
            'con_documento' => $p->conDocumento(),
            'variables' => $p->listaVariables(),
            'cuerpo' => $p->cuerpo,
            'motivo_rechazo' => $p->motivo_rechazo,
        ];
    }
}
