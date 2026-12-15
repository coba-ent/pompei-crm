<?php

namespace App\Http\Controllers\Mensajeria;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mensajeria\ActualizarGestionRequest;
use App\Models\Integraciones\MercadoLibreGestion;
use App\Services\MercadoLibre\Bot\GestionesMercadoLibre;
use DomainException;
use Illuminate\Http\JsonResponse;

/** Marcar resuelta o reabrir una gestión pendiente (spec 126, US2). */
class GestionController extends Controller
{
    public function update(ActualizarGestionRequest $request, MercadoLibreGestion $gestion, GestionesMercadoLibre $gestiones): JsonResponse
    {
        try {
            $gestion = $gestiones->cambiarEstado($gestion, $request->validated('estado'), $request->user()->id);
        } catch (DomainException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'gestion' => $gestion->paraPantalla()]);
    }
}
