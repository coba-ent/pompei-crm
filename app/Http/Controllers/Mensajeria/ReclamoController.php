<?php

namespace App\Http\Controllers\Mensajeria;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mensajeria\EjecutarAccionReclamoRequest;
use App\Http\Requests\Mensajeria\ResponderReclamoRequest;
use App\Models\ComprobanteFiscal;
use App\Models\Integraciones\MercadoLibreReclamo;
use App\Services\Documentos\GeneradorPdf;
use App\Services\MercadoLibre\Bot\FacturasDeLaCompra;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use App\Services\MercadoLibre\Mensajeria\EstadoBandeja;
use App\Services\MercadoLibre\Mensajeria\FiltrosBandeja;
use App\Services\MercadoLibre\Reclamos\AccionesReclamo;
use App\Services\MercadoLibre\Reclamos\AlertaReclamos;
use App\Services\MercadoLibre\Reclamos\FichaReclamo;
use App\Services\MercadoLibre\Reclamos\RespuestaReclamo;
use App\Services\MercadoLibre\Reclamos\SincronizadorReclamos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

/** Spec 134 — reclamos de Mercado Libre: barra superior, ficha, respuesta y pantalla (contracts/endpoints-crm.md). */
class ReclamoController extends Controller
{
    public function __construct(
        private readonly AlertaReclamos $alerta,
        private readonly FichaReclamo $ficha,
        private readonly SincronizadorReclamos $sincronizador,
    ) {}

    public function index(): View
    {
        return view('mensajeria.reclamos', ['CurrentPage' => 'mensajeria-reclamos', 'tipos' => MercadoLibreReclamo::TIPOS]);
    }

    public function datatable(Request $request): JsonResponse
    {
        $vista = (string) $request->input('vista', 'todos');
        $tipos = array_values(array_intersect((array) $request->input('tipo', []), array_keys(MercadoLibreReclamo::TIPOS)));

        $query = MercadoLibreReclamo::query()->with(['orden.items', 'orden.venta:id', 'conversacion:id,comprador_nickname'])
            ->when($vista === 'me_toca', fn ($q) => $q->esperanAPompei())
            ->when($vista === 'abiertos', fn ($q) => $q->abiertos())
            ->when($vista === 'cerrados', fn ($q) => $q->where('estado', MercadoLibreReclamo::CERRADO))
            // Las cancelaciones del comprador se ven sólo si se las pide por tipo (decisión del 28/12/2026).
            ->when($tipos !== [], fn ($q) => $q->whereIn('tipo', $tipos), fn ($q) => $q->visiblesPorDefecto())
            // Sin orden elegido: primero lo que espera a Pompei, después lo abierto, lo más nuevo arriba.
            ->when(! $request->filled('order'), fn ($q) => $q->orderByRaw('estado = ? desc', [MercadoLibreReclamo::ABIERTO])
                ->orderByDesc('espera_a_pompei')->orderByDesc('abierto_en'));

        return DataTables::eloquent($query)
            ->addColumn('reclamo', fn (MercadoLibreReclamo $r) => (string) $r->ml_claim_id)
            ->addColumn('abierto', fn (MercadoLibreReclamo $r) => $r->abierto_en?->local()->format('d/m/Y H:i'))
            ->addColumn('comprador', fn (MercadoLibreReclamo $r) => $r->orden?->comprador_apodo ?: $r->conversacion?->comprador_nickname ?: ($r->comprador_ml_id ?: '—'))
            ->addColumn('producto', fn (MercadoLibreReclamo $r) => (string) $r->orden?->items->first()?->titulo)
            ->addColumn('tipo_texto', fn (MercadoLibreReclamo $r) => $r->textoTipo())
            ->addColumn('motivo', fn (MercadoLibreReclamo $r) => $r->textoMotivo())
            ->addColumn('etapa_texto', fn (MercadoLibreReclamo $r) => $r->textoEtapa())
            ->addColumn('le_toca', fn (MercadoLibreReclamo $r) => $r->abierto() ? (string) $r->textoResponsable() : '')
            ->addColumn('vence', fn (MercadoLibreReclamo $r) => $r->abierto() ? ($r->accion_obligatoria_vence_en ?? $r->vence_en)?->local()->format('d/m/Y H:i') : null)
            ->addColumn('vence_iso', fn (MercadoLibreReclamo $r) => $r->abierto() ? ($r->accion_obligatoria_vence_en ?? $r->vence_en)?->toIso8601String() : null)
            ->addColumn('reputacion', fn (MercadoLibreReclamo $r) => (string) $r->textoReputacion())
            ->addColumn('estado_texto', fn (MercadoLibreReclamo $r) => $r->abierto() ? 'Abierto' : 'Cerrado')
            ->addColumn('venta_id', fn (MercadoLibreReclamo $r) => $r->orden?->venta?->id)
            ->addColumn('venta_url', fn (MercadoLibreReclamo $r) => $r->orden?->venta ? route('ventas.show', $r->orden->venta) : null)
            ->addColumn('conversacion_url', fn (MercadoLibreReclamo $r) => $r->ml_conversacion_id ? route('mensajeria.index', ['conversacion' => $r->ml_conversacion_id]) : null)
            ->addColumn('url_ml', fn (MercadoLibreReclamo $r) => $r->urlMercadoLibre())
            // Búsqueda propia: las columnas son textos armados, no campos de la tabla.
            ->filter(function ($q) use ($request) {
                $buscar = trim((string) $request->input('search.value'));
                if ($buscar === '') {
                    return;
                }
                $q->where(fn ($w) => $w->where('ml_claim_id', 'like', "%{$buscar}%")->orWhere('recurso_id_ml', 'like', "%{$buscar}%")
                    ->orWhere('titulo', 'like', "%{$buscar}%")->orWhere('motivo_texto', 'like', "%{$buscar}%")
                    ->orWhereHas('orden', fn ($o) => $o->where('comprador_apodo', 'like', "%{$buscar}%")->orWhere('comprador_nombre', 'like', "%{$buscar}%")
                        ->orWhereHas('items', fn ($i) => $i->where('titulo', 'like', "%{$buscar}%"))));
            })
            ->orderColumn('abierto', 'abierto_en $1')
            ->orderColumn('reclamo', 'ml_claim_id $1')
            ->orderColumn('vence', 'COALESCE(accion_obligatoria_vence_en, vence_en) $1')
            ->orderColumn('tipo_texto', 'tipo $1')
            ->orderColumn('etapa_texto', 'etapa $1')
            ->orderColumn('estado_texto', 'estado $1')
            ->toJson();
    }

    /** Spec 136 — pestaña Reclamos de la bandeja (contracts/bandeja.md). */
    public function bandeja(Request $request): JsonResponse
    {
        $query = MercadoLibreReclamo::query()->visiblesPorDefecto()
            ->with(['orden.items', 'conversacion:id,comprador_nickname'])
            ->where(fn ($q) => $q->where('estado', MercadoLibreReclamo::ABIERTO)
                ->orWhere('cerrado_en', '>=', now()->subDays(90)))
            ->orderByRaw('CASE WHEN estado = ? AND espera_a_pompei = 1 THEN 0 WHEN estado = ? THEN 1 ELSE 2 END',
                [MercadoLibreReclamo::ABIERTO, MercadoLibreReclamo::ABIERTO])
            ->orderByRaw('COALESCE(accion_obligatoria_vence_en, vence_en) IS NULL')
            ->orderByRaw('COALESCE(accion_obligatoria_vence_en, vence_en)')
            ->orderByDesc('abierto_en');

        return DataTables::eloquent($query)
            ->with('contadores', FiltrosBandeja::contar())
            ->addColumn('comprador', fn (MercadoLibreReclamo $r) => $r->orden?->comprador_apodo ?: $r->conversacion?->comprador_nickname ?: ($r->comprador_ml_id ?: 'Comprador'))
            ->addColumn('producto', fn (MercadoLibreReclamo $r) => (string) $r->orden?->items->first()?->titulo)
            ->addColumn('motivo', fn (MercadoLibreReclamo $r) => $r->textoMotivo())
            ->addColumn('fecha', fn (MercadoLibreReclamo $r) => ($r->actualizado_ml_en ?? $r->abierto_en)?->local()->format('d/m/Y H:i'))
            ->addColumn('estado_bandeja', fn (MercadoLibreReclamo $r) => EstadoBandeja::deReclamo($r))
            ->addColumn('vence_en', fn (MercadoLibreReclamo $r) => $r->abierto() ? ($r->accion_obligatoria_vence_en ?? $r->vence_en)?->toIso8601String() : null)
            ->addColumn('reputacion', fn (MercadoLibreReclamo $r) => $r->abierto() ? $r->textoReputacion() : null)
            ->addColumn('primer_contacto', fn (MercadoLibreReclamo $r) => $r->primer_contacto_estado)
            ->addColumn('reclamo', fn (MercadoLibreReclamo $r) => (string) $r->ml_claim_id)
            ->filter(function ($q) use ($request) {
                foreach (preg_split('/\s+/', trim((string) $request->input('search.value'))) ?: [] as $palabra) {
                    if ($palabra === '') {
                        continue;
                    }
                    $como = '%'.ltrim($palabra, '#').'%';
                    $q->where(fn ($w) => $w->where('ml_claim_id', 'like', $como)->orWhere('recurso_id_ml', 'like', $como)
                        ->orWhereHas('conversacion', fn ($c) => $c->where('comprador_nickname', 'like', $como))
                        ->orWhereHas('orden', fn ($o) => $o->where('comprador_apodo', 'like', $como)->orWhere('comprador_nombre', 'like', $como)
                            ->orWhere('ml_order_id', 'like', $como)->orWhereHas('items', fn ($i) => $i->where('titulo', 'like', $como))));
                }
            })
            ->toJson();
    }

    public function ofertasReembolso(MercadoLibreReclamo $reclamo, AccionesReclamo $acciones): JsonResponse
    {
        $r = $acciones->ofertasReembolso($reclamo);

        return response()->json($r, $r['ok'] ? 200 : 409);
    }

    public function motivosRevision(MercadoLibreReclamo $reclamo, AccionesReclamo $acciones): JsonResponse
    {
        $motivos = $acciones->motivosRevision($reclamo);

        return response()->json(['ok' => true, 'motivos' => collect($motivos)->map(fn ($texto, $id) => [
            'id' => $id, 'texto' => $texto, 'requiere_foto' => in_array($id, AccionesReclamo::MOTIVOS_CON_FOTO, true),
        ])->values()->all()]);
    }

    public function accion(EjecutarAccionReclamoRequest $request, MercadoLibreReclamo $reclamo, string $accion, AccionesReclamo $acciones): JsonResponse
    {
        $resultado = $acciones->ejecutar($reclamo, $accion, $request->validated() + ['fotos' => array_values((array) $request->file('fotos', []))], $request->user());

        if (! $resultado['ok']) {
            return response()->json(['ok' => false, 'message' => $resultado['message']], $resultado['status']);
        }

        $reclamo->refresh()->unsetRelations();

        return response()->json(['ok' => true, 'message' => $resultado['message'],
            'ficha' => $this->ficha->armar($reclamo, $request->user(), true)]);
    }

    public function alerta(Request $request): JsonResponse
    {
        return response()->json(['ok' => true] + $this->alerta->para((int) $request->user()->id));
    }

    public function vistos(Request $request): JsonResponse
    {
        $datos = $request->validate(['claves' => ['required', 'array', 'max:100'], 'claves.*' => ['string', 'max:190']]);

        $this->alerta->marcarVistas((int) $request->user()->id, $datos['claves']);

        return $this->alerta($request);
    }

    public function show(Request $request, MercadoLibreReclamo $reclamo): JsonResponse
    {
        $this->alerta->marcarVistoReclamo((int) $request->user()->id, $reclamo);

        return response()->json(['ok' => true, 'ficha' => $this->ficha->armar($reclamo, $request->user(), $this->sincronizador->vigente($reclamo))]);
    }

    /** La ficha se abre con lo guardado y se relee en segundo plano si tiene más de 2 minutos (FR-005). */
    public function releer(Request $request, MercadoLibreReclamo $reclamo): JsonResponse
    {
        $ok = $this->sincronizador->vigente($reclamo) || $this->sincronizador->releer($reclamo);
        $reclamo->refresh()->unsetRelations();

        return response()->json([
            'ok' => true,
            'releido' => $ok,
            'aviso' => $ok ? null : 'No se pudo consultar Mercado Libre: se muestra lo último que se sabía.',
            'ficha' => $this->ficha->armar($reclamo, $request->user(), true),
        ]);
    }

    /** Archivo de un mensaje del reclamo: pasa por el CRM porque el token no puede llegar al navegador. */
    public function adjunto(MercadoLibreReclamo $reclamo, string $archivo, ClienteMercadoLibre $cliente): Response
    {
        $adjunto = $reclamo->mensajes->flatMap(fn ($m) => (array) $m->adjuntos)->first(fn ($a) => ($a['filename'] ?? null) === $archivo);
        abort_if($adjunto === null, 404);

        $respuesta = $cliente->descargarArchivo('reclamo_bajar_adjunto',
            "/post-purchase/v1/claims/{$reclamo->ml_claim_id}/attachments/".rawurlencode($archivo).'/download');

        if ($respuesta->fallo() || (string) $respuesta->contenido === '') {
            return response('Mercado Libre no entregó el archivo. Puede que ya no esté disponible.', 502, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $nombre = (string) ($adjunto['original_filename'] ?? '') ?: $archivo;
        $extension = strtolower(pathinfo($nombre, PATHINFO_EXTENSION) ?: pathinfo($archivo, PATHINFO_EXTENSION));
        $tipo = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            default => null,
        };
        $seguro = Str::ascii((string) preg_replace('/[^\pL\pN ._-]+/u', '_', $nombre)) ?: 'archivo';

        return response($respuesta->contenido, 200, [
            'Content-Type' => $tipo ?? 'application/octet-stream',
            'Content-Disposition' => ($tipo ? 'inline' : 'attachment').'; filename="'.$seguro.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function responder(ResponderReclamoRequest $request, MercadoLibreReclamo $reclamo, RespuestaReclamo $respuesta): JsonResponse
    {
        $resultado = $respuesta->enviar($reclamo, $request->user(), (string) $request->validated('texto'),
            array_values((array) $request->file('archivos', [])), $request->boolean('adjuntar_factura'));

        if (! $resultado['ok']) {
            return response()->json($resultado, 422);
        }

        $reclamo->refresh()->unsetRelations();

        return response()->json(['ok' => true, 'message' => 'Respuesta enviada a Mercado Libre.',
            'ficha' => $this->ficha->armar($reclamo, $request->user(), true)]);
    }

    /** Vista previa de la factura que se adjuntaría. Sólo las de esta compra. */
    public function factura(MercadoLibreReclamo $reclamo, ComprobanteFiscal $comprobante, FacturasDeLaCompra $facturas, GeneradorPdf $pdf): Response
    {
        $ids = array_map(fn (ComprobanteFiscal $f) => $f->id, $facturas->paraOrden($reclamo->orden)['facturas']);
        abort_unless(in_array($comprobante->id, $ids, true), 404);

        $factura = $pdf->factura($comprobante->comprobantable);

        return response($factura->contenido, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$factura->nombreArchivo.'"',
        ]);
    }
}
