<?php

namespace App\Services\Whatsapp;

use App\Models\Integraciones\WhatsappConfiguracion;
use App\Models\Integraciones\WhatsappOperacionLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

/**
 * Spec 117 — único punto de contacto con la WhatsApp Cloud API (Graph API de Meta).
 *
 * Cada llamada queda en `wa_operaciones_log` (saneada). Sin reintentos: un reenvío a ciegas puede
 * duplicar un mensaje que Meta sí había aceptado (research R13). Un rechazo de autenticación pasa la
 * integración a "Caída" (research R12), sea cual sea la operación que lo detectó.
 *
 * Payloads exactos: `specs/117-whatsapp-cloud-api/contracts/graph-api-meta.md`.
 */
class ClienteWhatsapp
{
    /**
     * Versión de la Graph API por defecto (editable en la configuración). Es la que usa la guía
     * "Get started" de Meta; Meta mantiene cada versión ~2 años, así que se cambia desde la
     * pantalla sin deploy cuando haga falta.
     */
    public const VERSION_POR_DEFECTO = 'v23.0';

    private const BASE = 'https://graph.facebook.com';

    public function __construct(private readonly TraductorErroresWhatsapp $traductor) {}

    private function configuracion(): WhatsappConfiguracion
    {
        return WhatsappConfiguracion::instancia();
    }

    public function numero(): RespuestaWhatsapp
    {
        $c = $this->configuracion();

        return $this->llamar('probar_conexion', 'GET', $c->phone_number_id, fn (PendingRequest $h, string $url) => $h->get($url, [
            'fields' => 'display_phone_number,verified_name,name_status,status,quality_rating,whatsapp_business_manager_messaging_limit,code_verification_status',
        ]));
    }

    public function registrar(string $pin): RespuestaWhatsapp
    {
        $c = $this->configuracion();

        return $this->llamar('registrar_numero', 'POST', $c->phone_number_id.'/register', fn (PendingRequest $h, string $url) => $h->post($url, [
            'messaging_product' => 'whatsapp',
            'pin' => $pin,
        ]), 'escritura');
    }

    /** Todas las plantillas de la cuenta, recorriendo el paginado. `json['data']` trae la lista completa. */
    public function plantillas(): RespuestaWhatsapp
    {
        $c = $this->configuracion();
        if (blank($c->waba_id)) {
            return RespuestaWhatsapp::error('Falta el identificador de la cuenta de WhatsApp Business (WABA ID).');
        }

        $todas = [];
        $despues = null;
        for ($pagina = 0; $pagina < 50; $pagina++) {
            $parametros = [
                'fields' => 'id,name,language,status,category,parameter_format,components,rejected_reason',
                'limit' => 100,
            ];
            if ($despues) {
                $parametros['after'] = $despues;
            }

            $r = $this->llamar('listar_plantillas', 'GET', $c->waba_id.'/message_templates', fn (PendingRequest $h, string $url) => $h->get($url, $parametros));
            if (! $r->ok) {
                return $r;
            }

            $todas = array_merge($todas, $r->get('data', []));
            $despues = $r->get('paging.next') ? $r->get('paging.cursors.after') : null;
            if (! $despues) {
                break;
            }
        }

        return new RespuestaWhatsapp(true, 200, ['data' => $todas]);
    }

    public function crearSesionSubida(string $nombre, int $largo, string $tipo = 'application/pdf'): RespuestaWhatsapp
    {
        $c = $this->configuracion();
        if (blank($c->app_id)) {
            return RespuestaWhatsapp::error('Falta el identificador de la app (App ID).');
        }

        $query = http_build_query(['file_name' => $nombre, 'file_length' => $largo, 'file_type' => $tipo]);

        return $this->llamar('crear_sesion_subida', 'POST', $c->app_id.'/uploads?'.$query, fn (PendingRequest $h, string $url) => $h->post($url), 'escritura');
    }

    /** Resumable Upload: el token va como `OAuth`, no como `Bearer`. Devuelve `json['h']`. */
    public function subirEjemplo(string $sesion, string $contenido, string $tipo = 'application/pdf'): RespuestaWhatsapp
    {
        $token = (string) $this->configuracion()->access_token;

        return $this->llamar('subir_ejemplo', 'POST', $sesion, fn (PendingRequest $h, string $url) => $h
            ->withHeaders(['Authorization' => 'OAuth '.$token, 'file_offset' => '0'])
            ->withBody($contenido, $tipo)
            ->post($url), 'escritura', conToken: false);
    }

    public function crearPlantilla(array $payload): RespuestaWhatsapp
    {
        $c = $this->configuracion();

        return $this->llamar('crear_plantilla', 'POST', $c->waba_id.'/message_templates', fn (PendingRequest $h, string $url) => $h->post($url, $payload), 'escritura');
    }

    /** Sube un archivo a Meta y devuelve su `id` (válido 30 días) en `json['id']`. */
    public function subirMedia(string $contenido, string $nombre, string $tipo = 'application/pdf'): RespuestaWhatsapp
    {
        $c = $this->configuracion();

        return $this->llamar('subir_media', 'POST', $c->phone_number_id.'/media', fn (PendingRequest $h, string $url) => $h
            ->attach('file', $contenido, $nombre, ['Content-Type' => $tipo])
            ->post($url, ['messaging_product' => 'whatsapp', 'type' => $tipo]), 'escritura');
    }

    /** Envía un mensaje. Devuelve el `wamid` en `json['messages'][0]['id']`. */
    public function enviarMensaje(array $payload): RespuestaWhatsapp
    {
        $c = $this->configuracion();

        return $this->llamar('enviar_mensaje', 'POST', $c->phone_number_id.'/messages', fn (PendingRequest $h, string $url) => $h->post($url, $payload), 'escritura');
    }

    // -----------------------------------------------------------------

    private function llamar(string $operacion, string $metodo, ?string $ruta, callable $hacer, string $sentido = 'lectura', bool $conToken = true): RespuestaWhatsapp
    {
        $c = $this->configuracion();

        if (! $c->configurada() || blank($ruta)) {
            return RespuestaWhatsapp::error('La integración con WhatsApp no está configurada.');
        }

        $url = self::BASE.'/'.($c->version_api ?: self::VERSION_POR_DEFECTO).'/'.ltrim($ruta, '/');
        $http = Http::timeout(30)->connectTimeout(10)->acceptJson();
        if ($conToken) {
            $http = $http->withToken((string) $c->access_token);
        }

        $inicio = microtime(true);
        try {
            /** @var Response $respuesta */
            $respuesta = $hacer($http, $url);
        } catch (ConnectionException $e) {
            $this->log($operacion, $metodo, $url, $sentido, 'error', null, $inicio, 'Sin respuesta de Meta: '.$e->getMessage());

            return RespuestaWhatsapp::sinRespuesta();
        }

        $json = $respuesta->json() ?? [];
        if ($respuesta->successful()) {
            $this->log($operacion, $metodo, $url, $sentido, 'exito', $respuesta->status(), $inicio);

            return new RespuestaWhatsapp(true, $respuesta->status(), is_array($json) ? $json : []);
        }

        $codigo = data_get($json, 'error.code');
        $codigo = is_numeric($codigo) ? (int) $codigo : null;
        $mensaje = $this->traductor->traducir(
            $codigo,
            data_get($json, 'error.message'),
            data_get($json, 'error.error_data.details') ?? data_get($json, 'error.error_user_msg'),
        );

        $this->log($operacion, $metodo, $url, $sentido, 'error', $respuesta->status(), $inicio, $mensaje);

        if (TraductorErroresWhatsapp::esCaida($codigo, $respuesta->status())) {
            $c->marcarCaida($mensaje);
        }

        return new RespuestaWhatsapp(false, $respuesta->status(), is_array($json) ? $json : [], $codigo, $mensaje);
    }

    private function log(string $operacion, string $metodo, string $url, string $sentido, string $resultado, ?int $status, float $inicio, ?string $error = null): void
    {
        WhatsappOperacionLog::registrar([
            'operacion' => $operacion,
            'metodo' => $metodo,
            'endpoint' => preg_replace('#^https://graph\.facebook\.com#', '', $url),
            'sentido' => $sentido,
            'resultado' => $resultado,
            'codigo_http' => $status,
            'duracion_ms' => (int) round((microtime(true) - $inicio) * 1000),
            'mensaje_error' => $error,
            'usuario_id' => Auth::id(),
        ]);
    }
}
