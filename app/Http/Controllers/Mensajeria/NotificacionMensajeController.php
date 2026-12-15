<?php

namespace App\Http\Controllers\Mensajeria;

use App\Http\Controllers\Controller;
use App\Services\MercadoLibre\Mensajeria\NotificacionesMensajes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Campanita de mensajes de Mercado Libre. Se consulta desde todas las pantallas: tiene que ser barato. */
class NotificacionMensajeController extends Controller
{
    public function __construct(private readonly NotificacionesMensajes $notificaciones) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['ok' => true] + $this->notificaciones->para((int) $request->user()->id));
    }

    public function leer(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'claves' => ['required_without:conversacion', 'array', 'max:100'],
            'claves.*' => ['string', 'max:190'],
            'conversacion' => ['nullable', 'integer'],
        ]);

        $usuario = (int) $request->user()->id;

        isset($datos['conversacion'])
            ? $this->notificaciones->leerConversacion($usuario, (int) $datos['conversacion'])
            : $this->notificaciones->leer($usuario, $datos['claves']);

        return $this->index($request);
    }
}
