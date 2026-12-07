<?php

namespace App\Http\Controllers\Integraciones;

use App\Http\Controllers\Controller;
use App\Models\FuncionAvanzada;
use App\Services\Whatsapp\Documentos\DocumentoEnviable;
use App\Services\Whatsapp\Documentos\DocumentosEnviables;
use App\Services\Whatsapp\EnviadorDocumentos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Spec 117 — "Enviar por WhatsApp" desde Ventas y Presupuestos (uno por vez).
 *
 * El permiso depende del tipo de documento (el mismo que para verlo), así que se chequea acá y no
 * en el grupo de rutas.
 */
class WhatsappEnvioController extends Controller
{
    public function __construct(
        private readonly DocumentosEnviables $documentos,
        private readonly EnviadorDocumentos $enviador,
    ) {}

    public function contexto(Request $request, string $tipo, int $id): JsonResponse
    {
        $documento = $this->documento($request, $tipo, $id);
        $contexto = $this->enviador->contexto($documento);

        if (! $contexto['listo'] && $request->user()->esAdmin()) {
            $contexto['url_configuracion'] = route('configuracion.index').'?tab=whatsapp';
        }

        return response()->json($contexto);
    }

    public function enviar(Request $request, string $tipo, int $id): JsonResponse
    {
        $documento = $this->documento($request, $tipo, $id);

        $request->validate([
            'telefono' => ['required', 'string', 'max:20'],
            'guardar_en_cliente' => ['nullable', 'boolean'],
        ], [], ['telefono' => 'teléfono']);

        $telefono = preg_replace('/[^\d+]/', '', (string) $request->input('telefono'));

        $resultado = $this->enviador->enviar($documento, $telefono, $request->boolean('guardar_en_cliente'), $request->user());

        $cuerpo = ['ok' => $resultado['ok'], 'mensaje' => $resultado['mensaje']];
        if (isset($resultado['envio'])) {
            $cuerpo['envio'] = $resultado['envio'];
        }
        if ($resultado['status'] === 422) {
            $cuerpo['errors'] = ['telefono' => [$resultado['mensaje']]];
        }

        return response()->json($cuerpo, $resultado['status']);
    }

    private function documento(Request $request, string $tipo, int $id): DocumentoEnviable
    {
        abort_unless(FuncionAvanzada::activa('whatsapp'), 404);

        $documento = $this->documentos->resolver($tipo, $id);
        abort_unless($documento !== null, 404);
        abort_unless($request->user()->tienePermiso($documento->permiso()), 403, 'No tenés permiso para enviar este documento.');

        return $documento;
    }
}
