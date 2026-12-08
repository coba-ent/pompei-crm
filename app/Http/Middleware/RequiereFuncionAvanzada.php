<?php

namespace App\Http\Middleware;

use App\Models\FuncionAvanzada;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Spec 118 — `funcion:whatsapp`: la ruta no existe (404) si la función avanzada está inactiva. */
class RequiereFuncionAvanzada
{
    public function handle(Request $request, Closure $next, string $clave): Response
    {
        abort_unless(FuncionAvanzada::activa($clave), 404);

        return $next($request);
    }
}
