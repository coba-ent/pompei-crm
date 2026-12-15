<?php

namespace App\Http\Controllers\Mensajeria;

use App\Http\Controllers\Controller;
use App\Jobs\EvaluarTandaMercadoLibre;
use App\Models\ComprobanteFiscal;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Models\Venta;
use App\Services\Documentos\GeneradorPdf;
use App\Services\MercadoLibre\Bot\GestionesMercadoLibre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Pedir una sugerencia a mano y descartar una que no corresponde (spec 126, US3). */
class SugerenciaController extends Controller
{
    public function store(Request $request, MercadoLibreConversacion $conversacion): JsonResponse
    {
        if (! MercadoLibreBotConfiguracion::actual()->activo) {
            return $this->rechazo('El bot está apagado.');
        }

        if ($conversacion->tipo !== 'post_venta') {
            return $this->rechazo('El bot no sugiere respuestas para las preguntas de antes de comprar.');
        }

        $ultimo = $conversacion->mensajes()->reorder('enviado_en', 'desc')->orderByDesc('id')->first();

        if ($ultimo?->origen !== 'comprador') {
            return $this->rechazo('No hay ningún mensaje del comprador sin contestar.');
        }

        $generando = $conversacion->sugerencias()->vigentes()
            ->where('estado', MercadoLibreSugerencia::GENERANDO)->get()
            ->contains(fn (MercadoLibreSugerencia $s) => ! $s->vencida());

        if (! $generando) {
            $sugerencia = $conversacion->sugerencias()->create([
                'ml_mensaje_id' => $ultimo->id, 'estado' => MercadoLibreSugerencia::GENERANDO, 'pedida_por' => $request->user()->id,
            ]);
            EvaluarTandaMercadoLibre::dispatch($ultimo->id, $sugerencia->id);
        }

        return response()->json(['ok' => true], 202);
    }

    /** La factura que lleva la sugerencia, en el visor (spec 127). Sólo las suyas: no es una puerta a otras ventas. */
    public function factura(MercadoLibreSugerencia $sugerencia, ComprobanteFiscal $comprobante, GeneradorPdf $pdf): Response
    {
        abort_unless(in_array($comprobante->id, $sugerencia->idsAdjuntos(), true) && $comprobante->comprobantable instanceof Venta, 404);

        $factura = $pdf->factura($comprobante->comprobantable);

        return response($factura->contenido, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$factura->nombreArchivo.'"',
        ]);
    }

    /** "No corresponde": cuenta como error del bot y cierra la gestión que esa sugerencia creó. */
    public function descartar(Request $request, MercadoLibreSugerencia $sugerencia, GestionesMercadoLibre $gestiones): JsonResponse
    {
        if (! MercadoLibreSugerencia::vigentes()->whereKey($sugerencia->id)->exists()) {
            return $this->rechazo('La sugerencia ya no está vigente.');
        }

        DB::transaction(function () use ($request, $sugerencia, $gestiones) {
            $sugerencia->update(['descartada_en' => now(), 'descartada_por' => $request->user()->id]);
            $gestiones->descartarDe($sugerencia, $request->user()->id);
            $sugerencia->conversacion->touch();
        });

        return response()->json(['ok' => true]);
    }

    private function rechazo(string $mensaje): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $mensaje], 422);
    }
}
