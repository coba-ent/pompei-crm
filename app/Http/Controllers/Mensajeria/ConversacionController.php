<?php

namespace App\Http\Controllers\Mensajeria;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mensajeria\CambiarEstadoConversacionRequest;
use App\Http\Requests\Mensajeria\EnviarRespuestaMercadoLibreRequest;
use App\Models\ComprobanteFiscal;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreGestion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\Documentos\GeneradorPdf;
use App\Services\MercadoLibre\Bot\FacturasDeLaCompra;
use App\Services\MercadoLibre\Bot\GestionesMercadoLibre;
use App\Services\MercadoLibre\Bot\SugerenciasDeFactura;
use App\Services\MercadoLibre\Mensajeria\BloqueoConversacionMercadoLibre;
use App\Services\MercadoLibre\Mensajeria\ContextoConversacion;
use App\Services\MercadoLibre\Mensajeria\EnvioRespuestaMercadoLibre;
use App\Services\MercadoLibre\Mensajeria\EstadoBandeja;
use App\Services\MercadoLibre\Mensajeria\FiltrosBandeja;
use App\Services\MercadoLibre\Mensajeria\RelectorConversaciones;
use App\Services\MercadoLibre\ZonaEnvio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/**
 * Bandeja unificada de Mensajería de Mercado Libre (spec 032): listado,
 * detalle de conversación, polling de actualizaciones y respuesta manual.
 */
class ConversacionController extends Controller
{
    /** Solapamiento del cursor de novedades: cubre registros guardados en el mismo instante de la consulta. */
    private const SOLAPAMIENTO_SEGUNDOS = 2;

    public function __construct(
        private readonly EnvioRespuestaMercadoLibre $envio,
        private readonly ContextoConversacion $contexto,
        private readonly FacturasDeLaCompra $facturas,
        private readonly SugerenciasDeFactura $posteriores,
    ) {}

    public function index()
    {
        $CurrentPage = 'mensajeria';
        // Spec 124 (FR-006): las sugerencias de IA quedan ocultas mientras el bot esté apagado.
        $botActivo = (bool) MercadoLibreBotConfiguracion::actual()->activo;

        return view('mensajeria.index', compact('CurrentPage', 'botActivo'));
    }

    public function datatable(Request $request): JsonResponse
    {
        $query = MercadoLibreConversacion::query()
            // Spec 127: la factura prometida ya está lista para enviar.
            ->when(MercadoLibreBotConfiguracion::actual()->activo, fn ($q) => $q->withExists(['sugerencias as factura_lista' => fn ($s) => $s->vigentes()->where('origen', MercadoLibreSugerencia::DE_FACTURA)]))
            ->withExists(['sugerencias as en_camino' => fn ($s) => EstadoBandeja::enCamino($s)])
            ->with(['publicacionProducto.producto:id,nombre', 'orden:id,ml_order_id', 'gestionesAbiertas']);
        $filtros = FiltrosBandeja::desde($request); // spec 136: pestañas
        $pestana = $filtros->elegida();

        return DataTables::eloquent($query)
            ->filter(fn ($q) => $filtros->aplicar($q), true)
            ->with('pestana', $pestana)
            ->with('pestana_elegida', $pestana)
            ->with('contadores', $filtros->contadores())
            ->addColumn('estado_bandeja', fn (MercadoLibreConversacion $c) => EstadoBandeja::de($c, (bool) $c->en_camino))
            ->addColumn('nueva', fn (MercadoLibreConversacion $c) => $c->estado === 'pendiente')
            ->addColumn('comprador', fn (MercadoLibreConversacion $c) => $c->comprador_nickname ?: $c->comprador_ml_id)
            ->addColumn('referencia', function (MercadoLibreConversacion $c) {
                if ($c->tipo === 'pregunta') {
                    return $c->publicacionProducto?->producto?->nombre ?? $c->publicacion_id_ml;
                }

                if ($c->esCompra()) {
                    return 'Compra '.$c->pack_id_ml;
                }

                if ($c->orden) {
                    return 'Orden '.$c->orden->ml_order_id;
                }

                return $c->pack_id_ml ? 'Pack '.$c->pack_id_ml.' (sin sincronizar)' : '—';
            })
            ->addColumn('ultimo_mensaje', function (MercadoLibreConversacion $c) {
                // reorder(): la relación ya ordena ascendente; con latest() salía el más viejo.
                $ultimo = $c->mensajes()->reorder('enviado_en', 'desc')->orderByDesc('id')->first();

                return $ultimo ? \Illuminate\Support\Str::limit($ultimo->texto, 80) : '';
            })
            ->addColumn('gestiones', fn (MercadoLibreConversacion $c) => $c->gestionesAbiertas
                ->map(fn (MercadoLibreGestion $g) => ['tipo' => $g->tipo, 'etiqueta' => $g->etiqueta()])->values()->all())
            ->addColumn('bloqueo_etiqueta', fn (MercadoLibreConversacion $c) => BloqueoConversacionMercadoLibre::etiqueta($c->bloqueo_ml))
            ->removeColumn('gestiones_abiertas')
            ->editColumn('ultimo_mensaje_en', fn (MercadoLibreConversacion $c) => $c->ultimo_mensaje_en?->local()->format('d/m/Y H:i'))
            ->filterColumn('comprador', fn ($query, $palabra) => FiltrosBandeja::buscar($query, (string) $palabra))
            ->toJson();
    }

    public function show(MercadoLibreConversacion $conversacion): JsonResponse
    {
        $conversacion->load(['mensajes', 'publicacionProducto.producto:id,nombre', 'orden:id,ml_order_id']);

        $bot = (bool) MercadoLibreBotConfiguracion::actual()->activo;

        $sugerencias = $bot ? $conversacion->sugerencias()->vigentes()->orderByDesc('id')->get() : collect();
        // Qué factura corresponde ahora: una sola vez, y sólo si alguna la necesita.
        $facturas = $sugerencias->contains(fn (MercadoLibreSugerencia $s) => $s->idsAdjuntos() !== [])
            ? $this->facturas->para($conversacion) : null;

        return response()->json(['ok' => true, 'conversacion' => array_merge($conversacion->toArray(), [
            'mensajes' => $conversacion->mensajes->map(fn (MercadoLibreMensaje $m) => [
                'archivos' => $m->archivosParaPantalla(),
            ] + $m->makeHidden('adjuntos')->toArray())->all(),
            'ultimo_mensaje_id' => $conversacion->ultimoMensaje()?->id,
            'resuelta_por' => $conversacion->resueltaPor?->name,
            // Lo último que se sabe; la pantalla lo vuelve a preguntar aparte (bloqueo()) sin demorar la apertura.
            'bloqueo' => BloqueoConversacionMercadoLibre::texto($conversacion->bloqueo_ml),
            'bloqueo_etiqueta' => BloqueoConversacionMercadoLibre::etiqueta($conversacion->bloqueo_ml),
            // Spec 134: con un reclamo abierto la pantalla muestra su ficha en lugar del aviso de bloqueo.
            'reclamo_id' => $conversacion->reclamoAbierto?->id,
            // Spec 136: un solo estado y la zona de envío en el encabezado.
            'estado_bandeja' => EstadoBandeja::de($conversacion, EstadoBandeja::enCamino($conversacion->sugerencias())->exists()),
            'zona' => $conversacion->tipo === 'pregunta' ? null : $this->zona($conversacion),
            'sugerencias' => $sugerencias->map(fn (MercadoLibreSugerencia $s) => $s->paraPantalla($facturas))->all(),
            'factura' => $this->facturaParaAdjuntar($conversacion),
            // También con el bot apagado: lo pendiente hay que hacerlo igual (FR-026).
            'gestiones' => $conversacion->gestiones()->with('cerradaPor:id,name')
                ->where(fn ($q) => $q->where('estado', MercadoLibreGestion::ABIERTA)
                    ->orWhere(fn ($w) => $w->where('estado', MercadoLibreGestion::RESUELTA)->where('cerrada_en', '>=', now()->subDays(30))))
                ->orderBy('estado')->orderByDesc('id')->get()
                ->map(fn (MercadoLibreGestion $g) => $g->paraPantalla() + [
                    'aviso' => $this->posteriores->motivo($g),
                ])->all(),
        ])]);
    }

    /** @return array{clave: string, texto: ?string}|null */
    private function zona(MercadoLibreConversacion $conversacion): ?array
    {
        try {
            return app(ZonaEnvio::class)->deConversacion($conversacion);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Si Mercado Libre bloqueó la conversación (reclamo, venta cancelada): se consulta al abrirla. */
    public function bloqueo(MercadoLibreConversacion $conversacion, BloqueoConversacionMercadoLibre $bloqueo): JsonResponse
    {
        $bloqueo->actualizar($conversacion);

        return response()->json(['ok' => true, 'bloqueo' => BloqueoConversacionMercadoLibre::texto($conversacion->bloqueo_ml),
            'motivo' => $conversacion->bloqueo_ml, 'etiqueta' => BloqueoConversacionMercadoLibre::etiqueta($conversacion->bloqueo_ml)]);
    }

    /**
     * La factura que se puede adjuntar a mano, con o sin bot. Ya contestada, se ofrece mientras no se
     * haya mandado; si el comprador vuelve a escribir, se puede mandar otra vez.
     *
     * @return array<string, mixed>|null
     */
    private function facturaParaAdjuntar(MercadoLibreConversacion $conversacion): ?array
    {
        ['facturas' => $facturas, 'aviso' => $aviso] = $this->facturas->paraAdjuntar($conversacion);
        $yaEnviada = $facturas && ! array_diff(array_column($facturas, 'id'), $this->facturas->enviadas($conversacion));

        if (! $facturas || $conversacion->estado === 'cerrada' || ($yaEnviada && $conversacion->estado === 'respondida')) {
            return null;
        }

        return [
            'adjuntos' => array_map(fn (ComprobanteFiscal $f) => [
                'id' => $f->id,
                'etiqueta' => "Factura {$f->tipo_comprobante} {$f->numero}",
                'url' => route('mensajeria.factura', [$conversacion->id, $f->id], false),
            ], $facturas),
            'texto' => config('bot_mensajeria.casos.factura.textos.'.(count($facturas) > 1 ? 'con_facturas' : 'con_factura')),
            'aviso' => $aviso,
            'ya_enviada' => $yaEnviada,
        ];
    }

    /** La factura en el visor. Sólo las de esta compra: no es una puerta a otras ventas. */
    public function factura(MercadoLibreConversacion $conversacion, ComprobanteFiscal $comprobante, GeneradorPdf $pdf): Response
    {
        abort_unless(in_array($comprobante->id, array_column($this->facturas->paraAdjuntar($conversacion)['facturas'], 'id'), true), 404);

        $factura = $pdf->factura($comprobante->comprobantable);

        return response($factura->contenido, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$factura->nombreArchivo.'"',
        ]);
    }

    /** Panel lateral: venta asociada (post-venta) o producto (pregunta) — spec 124. */
    public function contexto(MercadoLibreConversacion $conversacion): JsonResponse
    {
        return response()->json($this->contexto->armar($conversacion));
    }

    /** Estado de los envíos en ML, aparte del panel para no demorarlo (spec 124, R6). */
    public function envio(MercadoLibreConversacion $conversacion): JsonResponse
    {
        return response()->json($this->contexto->envios($conversacion));
    }

    /**
     * Novedades para la bandeja en tiempo real (spec 124, R2): el cursor `?desde=` es el momento en
     * que el CRM guardó o cambió el registro (`created_at`/`updated_at`), NO la fecha del mensaje en
     * ML — un mensaje que llega al CRM unos segundos después de su fecha en ML se perdía con el cursor
     * anterior por `enviado_en`. Se solapan 2 s y el cliente deduplica por `id`.
     * Spec 126: un cambio de sugerencia o gestión toca la conversación, así que llega por acá.
     */
    public function actualizaciones(Request $request): JsonResponse
    {
        $ahora = now();
        $contadores = FiltrosBandeja::contar();
        $base = [
            'ok' => true,
            'ahora' => $ahora->toJSON(),
            'pendientes' => array_sum($contadores),
            'contadores' => $contadores,
        ];

        $desde = $request->input('desde');

        if (! $desde) {
            return response()->json($base + ['conversaciones' => [], 'mensajes' => []]);
        }

        try {
            $corte = Carbon::parse($desde)->utc()->subSeconds(self::SOLAPAMIENTO_SEGUNDOS);
        } catch (\Throwable) {
            return response()->json($base + ['conversaciones' => [], 'mensajes' => []]);
        }

        $conversaciones = MercadoLibreConversacion::query()
            ->where('updated_at', '>', $corte)
            ->orderBy('updated_at')
            ->get(['id', 'estado', 'comprador_nickname', 'comprador_ml_id', 'ultimo_mensaje_en'])
            ->map(fn (MercadoLibreConversacion $c) => [
                'id' => $c->id,
                'estado' => $c->estado,
                'comprador' => $c->comprador_nickname ?: $c->comprador_ml_id,
                'ultimo_mensaje_en' => $c->ultimo_mensaje_en?->toJSON(),
            ]);

        $mensajes = MercadoLibreMensaje::query()
            ->where('created_at', '>', $corte)
            ->orderBy('enviado_en')
            ->orderBy('id')
            ->get(['id', 'ml_conversacion_id', 'origen', 'texto', 'enviado_en']);

        return response()->json($base + [
            'conversaciones' => $conversaciones,
            'mensajes' => $mensajes,
        ]);
    }

    /**
     * Trae lo contestado desde Mercado Libre, que ML no avisa. Va aparte de las novedades para que una
     * demora de ML no frene la pantalla.
     */
    public function releer(Request $request, RelectorConversaciones $relector): JsonResponse
    {
        return response()->json(['ok' => true, 'nuevos' => $relector->desdePantalla($request->integer('conversacion') ?: null)]);
    }

    /**
     * Único "Resolver" de la pantalla (spec 130): saca la conversación de Pendientes y cierra las
     * gestiones que la persona dio por hechas. También sirve sólo para las gestiones, si ya estaba
     * contestada. Volver a pendiente deshace las dos cosas. No le manda nada al comprador.
     */
    public function cambiarEstado(CambiarEstadoConversacionRequest $request, MercadoLibreConversacion $conversacion, GestionesMercadoLibre $gestiones): JsonResponse
    {
        $resolver = $request->validated('estado') === 'resuelta';

        $error = DB::transaction(function () use ($request, $conversacion, $resolver, $gestiones): ?string {
            $c = MercadoLibreConversacion::lockForUpdate()->findOrFail($conversacion->id);
            $hechas = $resolver ? $request->validated('gestiones', []) : [];

            // Ya contestada (o ya resuelta): sólo queda cerrar lo anotado.
            if ($hechas && $c->estado !== 'pendiente') {
                if ($gestiones->resolverCon($c, $hechas, $request->user()->id, now()->startOfSecond()) === 0) {
                    return 'Lo pendiente de esta conversación ya se había cerrado.';
                }
                $c->touch();

                return null;
            }

            if ($c->estado !== ($resolver ? 'pendiente' : 'resuelta')) {
                return 'La conversación ya había cambiado de estado.';
            }

            $ultimo = $c->ultimoMensaje();

            if ($resolver && $ultimo?->id !== $request->integer('ultimo_mensaje_id')) {
                return 'Entró un mensaje nuevo: miralo antes de resolver.';
            }

            $momento = now()->startOfSecond();
            $resolver
                ? $gestiones->resolverCon($c, $hechas, $request->user()->id, $momento)
                : $gestiones->reabrirCon($c, $c->resuelta_en);

            $c->fill($resolver
                ? ['resuelta_en' => $momento, 'resuelta_por' => $request->user()->id, 'resuelta_mensaje_id' => $ultimo->id, 'resuelta_por_bot' => false]
                : ['resuelta_en' => null, 'resuelta_por' => null, 'resuelta_mensaje_id' => null, 'resuelta_por_bot' => false]);
            $c->recalcularEstado();
            $c->save();

            return null;
        });

        return $error
            ? response()->json(['ok' => false, 'message' => $error], 409)
            : response()->json(['ok' => true]);
    }

    public function responder(EnviarRespuestaMercadoLibreRequest $request, MercadoLibreConversacion $conversacion): JsonResponse
    {
        $resultado = $this->envio->enviar(
            $conversacion,
            $request->validated('texto'),
            $request->user()->id,
            $request->validated('sugerencia_id'),
            $request->boolean('adjuntar_factura'),
        );

        return response()->json($resultado, $resultado['status']);
    }
}
