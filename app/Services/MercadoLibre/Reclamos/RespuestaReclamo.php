<?php

namespace App\Services\MercadoLibre\Reclamos;

use App\Models\ComprobanteFiscal;
use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\Integraciones\MercadoLibreReclamoMensaje;
use App\Models\User;
use App\Services\Documentos\GeneradorPdf;
use App\Services\MercadoLibre\Bot\FacturasDeLaCompra;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use App\Services\MercadoLibre\RespuestaMercadoLibre;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Spec 134, US4 — contestar un reclamo al comprador o al mediador, con adjuntos. Sólo `send-message` y la subida de
 * archivos: nada que mueva plata (paso 2). Antes de enviar se vuelve a leer qué habilita Mercado Libre; si falla un
 * adjunto no sale nada (FR-018).
 */
class RespuestaReclamo
{
    private const CANDADO_SEGUNDOS = 180;

    public function __construct(
        private readonly ClienteMercadoLibre $cliente,
        private readonly SincronizadorReclamos $sincronizador,
        private readonly FacturasDeLaCompra $facturas,
        private readonly GeneradorPdf $pdf,
    ) {}

    /**
     * @param  list<UploadedFile>  $archivos
     * @return array{ok: bool, message?: string}
     */
    public function enviar(MercadoLibreReclamo $reclamo, User $usuario, string $texto, array $archivos, bool $adjuntarFactura): array
    {
        $candado = Cache::lock("ml:reclamo:responder:{$reclamo->id}", self::CANDADO_SEGUNDOS);

        if (! $candado->get()) {
            return ['ok' => false, 'message' => 'Ya se está enviando una respuesta en este reclamo.'];
        }

        try {
            return $this->enviarConCandado($reclamo, $usuario, trim($texto), $archivos, $adjuntarFactura);
        } finally {
            $candado->release();
        }
    }

    /**
     * Spec 136 (FR-023): primer contacto del bot. Mismo candado que una persona, sólo al comprador, sin adjuntos y sin
     * usuario; el mensaje queda marcado `del_bot`. Quien llama ya releyó y comprobó todo: acá se manda y se registra.
     *
     * @return array{ok: bool, message?: string}
     */
    public function enviarComoBot(MercadoLibreReclamo $reclamo, string $texto): array
    {
        $candado = Cache::lock("ml:reclamo:responder:{$reclamo->id}", self::CANDADO_SEGUNDOS);

        if (! $candado->get()) {
            return ['ok' => false, 'message' => 'Ya se estaba enviando una respuesta en este reclamo.'];
        }

        try {
            $texto = trim($texto);
            $r = $this->cliente->enviar('reclamo_enviar_mensaje', 'POST', "/post-purchase/v1/claims/{$reclamo->ml_claim_id}/actions/send-message",
                ['receiver_role' => 'complainant', 'message' => $texto]);

            if ($r->fallo()) {
                return ['ok' => false, 'message' => $this->textoError($r)];
            }

            $this->sincronizador->releer($reclamo);
            $propio = MercadoLibreReclamoMensaje::where('ml_reclamo_id', $reclamo->id)->whereIn('remitente_rol', ['respondent', 'seller'])
                ->whereNull('enviado_por_user_id')->where('del_bot', false)->where('texto', $texto)->orderByDesc('id')->first();

            $propio
                ? $propio->update(['del_bot' => true])
                : MercadoLibreReclamoMensaje::create([
                    'ml_reclamo_id' => $reclamo->id, 'hash' => SincronizadorReclamos::PREFIJO_PROPIO.Str::uuid(),
                    'remitente_rol' => 'respondent', 'destinatario_rol' => 'complainant', 'texto' => $texto, 'adjuntos' => [],
                    'etapa' => $reclamo->etapa, 'enviado_en' => now(), 'del_bot' => true,
                ]);

            return ['ok' => true];
        } finally {
            $candado->release();
        }
    }

    /** @param list<UploadedFile> $archivos */
    private function enviarConCandado(MercadoLibreReclamo $reclamo, User $usuario, string $texto, array $archivos, bool $adjuntarFactura): array
    {
        // Lo que habilita Mercado Libre puede haber cambiado desde que se abrió la ficha.
        $this->sincronizador->releer($reclamo);
        $reclamo->refresh();
        $destino = $reclamo->puedeResponder();

        if (! $destino) {
            return ['ok' => false, 'message' => $reclamo->motivoNoResponde() ?? 'Mercado Libre no habilita responder este reclamo ahora.'];
        }

        $subidos = [];
        $nombres = [];

        foreach ($archivos as $archivo) {
            $nombre = $this->nombreSeguro($archivo->getClientOriginalName());
            $r = $this->cliente->subirArchivo('reclamo_subir_adjunto', "/post-purchase/v1/claims/{$reclamo->ml_claim_id}/attachments",
                $nombre, (string) file_get_contents($archivo->getRealPath()), (string) $archivo->getMimeType());
            if ($error = $this->falloSubida($r)) {
                return ['ok' => false, 'message' => "No se pudo adjuntar «{$nombre}», no se envió nada: {$error}"];
            }
            $subidos[] = (string) $r->datos['filename'];
            $nombres[] = $nombre;
        }

        if ($adjuntarFactura) {
            /** @var ComprobanteFiscal $factura */
            foreach ($this->facturas->paraOrden($reclamo->orden)['facturas'] as $factura) {
                $pdf = $this->pdf->factura($factura->comprobantable);
                $r = $this->cliente->subirArchivo('reclamo_subir_adjunto', "/post-purchase/v1/claims/{$reclamo->ml_claim_id}/attachments",
                    $this->nombreSeguro($pdf->nombreArchivo), $pdf->contenido);
                if ($error = $this->falloSubida($r)) {
                    return ['ok' => false, 'message' => "No se pudo adjuntar la factura, no se envió nada: {$error}"];
                }
                $subidos[] = (string) $r->datos['filename'];
                $nombres[] = "Factura {$factura->tipo_comprobante} {$factura->numero}";
            }
        }

        $cuerpo = ['receiver_role' => $destino, 'message' => $texto] + ($subidos ? ['attachments' => $subidos] : []);
        $r = $this->cliente->enviar('reclamo_enviar_mensaje', 'POST', "/post-purchase/v1/claims/{$reclamo->ml_claim_id}/actions/send-message", $cuerpo);

        if ($r->fallo()) {
            return ['ok' => false, 'message' => $this->textoError($r)];
        }

        // Lo audita el propio mensaje (quién, cuándo, a quién y con qué archivos), como `ml_respuestas_enviadas` en
        // la bandeja: `logs_auditoria` sólo admite operaciones de negocio (venta, cobro…).
        $this->registrarEnviado($reclamo, $usuario, $destino, $texto, $subidos, $nombres);
        Log::info('[reclamos-ml] respuesta enviada', ['claim' => $reclamo->ml_claim_id, 'usuario' => $usuario->id, 'a' => $destino, 'adjuntos' => $nombres]);

        return ['ok' => true];
    }

    /** Se relee para traer el mensaje como lo guardó Mercado Libre; si no se puede, queda el propio hasta la próxima lectura. */
    private function registrarEnviado(MercadoLibreReclamo $reclamo, User $usuario, string $destino, string $texto, array $subidos, array $nombres): void
    {
        $this->sincronizador->releer($reclamo);

        $propio = MercadoLibreReclamoMensaje::where('ml_reclamo_id', $reclamo->id)->whereIn('remitente_rol', ['respondent', 'seller'])
            ->whereNull('enviado_por_user_id')->where('texto', $texto)->where('enviado_en', '>=', now()->subMinutes(10))
            ->orderByDesc('id')->first();

        if ($propio) {
            $propio->update(['enviado_por_user_id' => $usuario->id]);

            return;
        }

        MercadoLibreReclamoMensaje::create([
            'ml_reclamo_id' => $reclamo->id,
            'hash' => SincronizadorReclamos::PREFIJO_PROPIO.Str::uuid(),
            'remitente_rol' => 'respondent',
            'destinatario_rol' => $destino,
            'texto' => $texto,
            'adjuntos' => array_map(fn ($f, $n) => ['filename' => $f, 'original_filename' => $n, 'size' => null, 'type' => null], $subidos, $nombres),
            'etapa' => $reclamo->etapa,
            'enviado_en' => now(),
            'enviado_por_user_id' => $usuario->id,
        ]);
    }

    private function falloSubida(RespuestaMercadoLibre $r): ?string
    {
        if ($r->fallo() || empty($r->datos['filename'])) {
            return $r->fueBloqueada() ? 'el CRM está en modo sólo lectura con Mercado Libre.' : ($r->codigoHttp === 403
                ? 'La aplicación de Mercado Libre no tiene permiso para responder reclamos.'
                : ($r->mensajeError ?? 'Mercado Libre no aceptó el archivo.'));
        }

        return null;
    }

    private function textoError(RespuestaMercadoLibre $r): string
    {
        if ($r->fueBloqueada()) {
            return 'No se envió: el CRM está en modo sólo lectura con Mercado Libre.';
        }

        if ($r->codigoHttp === 403) {
            return 'La aplicación de Mercado Libre no tiene permiso para responder reclamos.';
        }

        return 'Mercado Libre no aceptó el mensaje'.($r->mensajeError ? ': '.$r->mensajeError : '.');
    }

    /** Mercado Libre rechaza barras y caracteres raros en el nombre. */
    private function nombreSeguro(string $nombre): string
    {
        $limpio = Str::ascii((string) preg_replace('/[^\pL\pN ._-]+/u', '_', $nombre));

        return trim($limpio) !== '' ? mb_substr($limpio, 0, 120) : 'archivo';
    }
}
