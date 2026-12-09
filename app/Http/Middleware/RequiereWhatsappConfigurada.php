<?php

namespace App\Http\Middleware;

use App\Models\Integraciones\WhatsappConfiguracion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Spec 119 — `whatsapp.configurada`: la ruta no existe (404) si WhatsApp no tiene credenciales cargadas. */
class RequiereWhatsappConfigurada
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(WhatsappConfiguracion::configuradaEnRequest(), 404);

        return $next($request);
    }
}
