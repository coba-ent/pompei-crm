<?php

namespace App\Services\MercadoLibre\Reclamos;

use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\Integraciones\MercadoLibreReclamoAccion;
use App\Models\User;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use App\Services\MercadoLibre\RespuestaMercadoLibre;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Spec 136, US5/US6 (contracts/reclamo-acciones.md) — lo que mueve plata en un reclamo lo propone el bot y lo
 * ejecuta una persona: aceptar la devolución, ofrecer un reembolso parcial, devolver el dinero y revisar la
 * devolución cuando llega. El bot nunca ejecuta nada de esto solo (FR-035).
 *
 * Secuencia: candado por reclamo → relectura → la acción sigue disponible → una llamada → registro → relectura.
 */
class AccionesReclamo
{
    /** Qué acción de Mercado Libre habilita cada una. */
    public const REQUIERE = [
        'aceptar_devolucion' => ['allow_return', 'allow_return_label'],
        'reembolso_parcial' => ['allow_partial_refund'],
        'devolver_dinero' => ['refund'],
        'revision_ok' => ['return_review_ok'],
        'revision_falla' => ['return_review_fail'],
    ];

    public const ETIQUETAS = [
        'aceptar_devolucion' => 'Aceptar la devolución',
        'reembolso_parcial' => 'Ofrecer reembolso parcial',
        'devolver_dinero' => 'Devolver el dinero',
        'revision_ok' => 'Llegó bien',
        'revision_falla' => 'Llegó con un problema',
    ];

    /** Motivos de revisión con falla que exigen foto (documentación de Mercado Libre). */
    public const MOTIVOS_CON_FOTO = ['SRF2', 'SRF4'];

    /** Lista fija de Mercado Libre (`/returns/reasons?flow=seller_return_failed`), por si la consulta falla. */
    public const MOTIVOS_REVISION = [
        'SRF2' => 'El producto llegó dañado',
        'SRF3' => 'La devolución está incompleta',
        'SRF4' => 'Devolvieron un producto distinto al que envié',
        'SRF5' => 'El producto no está en el paquete',
        'SRF6' => 'Otra falla en el producto',
        'SRF7' => 'Aún no me llegó',
    ];

    /** Lo que propone el bot por grupo de motivo, en orden (FR-030). */
    private const POR_GRUPO = [
        'arrepentimiento' => ['aceptar_devolucion'],
        'danado' => ['reembolso_parcial', 'aceptar_devolucion'],
        'diferente' => ['aceptar_devolucion'],
        'no_recibido' => [],
    ];

    private const TEXTOS = [
        'arrepentimiento' => 'El comprador se arrepintió: el bot propone aceptar la devolución. El dinero se le devuelve cuando el producto vuelve.',
        'danado' => 'Llegó dañado: el bot propone ofrecer un reembolso parcial (se queda el producto) o aceptar la devolución.',
        'diferente' => 'No es lo que esperaba: el bot propone aceptar la devolución.',
        'no_recibido' => 'No lo recibió: revisá el envío. Si no se puede resolver, devolvé el dinero.',
    ];

    public function __construct(
        private readonly ClienteMercadoLibre $cliente,
        private readonly SincronizadorReclamos $sincronizador,
    ) {}

    /** @return array{texto: ?string, acciones: list<array{accion: string, etiqueta: string}>} */
    public function propuestas(MercadoLibreReclamo $reclamo): array
    {
        if (! $reclamo->abierto()) {
            return ['texto' => null, 'acciones' => []];
        }

        $revision = array_values(array_filter(['revision_ok', 'revision_falla'], fn ($a) => $this->disponible($reclamo, $a)));
        if ($revision !== []) {
            return ['texto' => 'La devolución volvió: revisá el producto y contale a Mercado Libre cómo llegó.', 'acciones' => $this->armar($revision)];
        }

        $orden = self::POR_GRUPO[$reclamo->grupo] ?? ['aceptar_devolucion', 'reembolso_parcial'];
        $orden[] = 'devolver_dinero';
        $acciones = array_values(array_unique(array_filter($orden, fn ($a) => $this->disponible($reclamo, $a))));

        if ($acciones === []) {
            return ['texto' => null, 'acciones' => []];
        }

        return ['texto' => self::TEXTOS[$reclamo->grupo] ?? 'Mercado Libre te deja resolver este reclamo desde acá.', 'acciones' => $this->armar($acciones)];
    }

    public function disponible(MercadoLibreReclamo $reclamo, string $accion): bool
    {
        return isset(self::REQUIERE[$accion]) && $reclamo->tieneAccion(...self::REQUIERE[$accion]);
    }

    /**
     * Ofertas de reembolso parcial de Mercado Libre para este reclamo (nunca el 100 %).
     *
     * @return array{ok: bool, message?: string, ofertas?: list<array{porcentaje: float, importe: ?float}>, recomendado?: ?float, minimo?: ?float, moneda?: ?string}
     */
    public function ofertasReembolso(MercadoLibreReclamo $reclamo): array
    {
        if (! $this->disponible($reclamo, 'reembolso_parcial')) {
            return ['ok' => false, 'message' => 'Mercado Libre ya no ofrece un reembolso parcial en este reclamo.'];
        }

        $r = $this->cliente->obtener('reclamo_ofertas_reembolso', "/post-purchase/v1/claims/{$reclamo->ml_claim_id}/partial-refund/available-offers");
        if ($r->fallo()) {
            return ['ok' => false, 'message' => $this->error($r, 'No se pudieron consultar las ofertas de reembolso.')];
        }

        $d = (array) $r->datos;
        $ofertas = collect($d['available_offers'] ?? [])
            ->map(fn ($o) => ['porcentaje' => (float) ($o['percentage'] ?? 0), 'importe' => isset($o['amount']) ? (float) $o['amount'] : null])
            ->filter(fn ($o) => $o['porcentaje'] > 0 && $o['porcentaje'] < 100)->sortByDesc('porcentaje')->values()->all();
        $recomendaciones = collect($d['recommendations'] ?? []);
        $restricciones = collect($d['restrictions'] ?? [])->merge($recomendaciones->flatMap(fn ($x) => (array) ($x['restrictions'] ?? [])));
        $minimo = $restricciones->first(fn ($x) => strtolower((string) ($x['type'] ?? '')) === 'minimum')['percentage'] ?? null;

        if ($minimo !== null) {
            $ofertas = array_values(array_filter($ofertas, fn ($o) => $o['porcentaje'] >= (float) $minimo));
        }

        return [
            'ok' => true,
            'ofertas' => $ofertas,
            'recomendado' => isset($recomendaciones->first()['percentage']) ? (float) $recomendaciones->first()['percentage'] : null,
            'minimo' => $minimo !== null ? (float) $minimo : null,
            'moneda' => $d['currency_id'] ?? null,
        ];
    }

    /** @return array<string, string> id => texto */
    public function motivosRevision(MercadoLibreReclamo $reclamo): array
    {
        $r = $this->cliente->obtener('reclamo_motivos_revision', '/post-purchase/v1/returns/reasons', ['flow' => 'seller_return_failed', 'claim_id' => $reclamo->ml_claim_id]);
        $lista = $r->exito && is_array($r->datos) ? collect(array_is_list($r->datos) ? $r->datos : [])->sortBy('position') : collect();
        $motivos = $lista->mapWithKeys(fn ($m) => [(string) ($m['id'] ?? '') => (string) ($m['detail'] ?? $m['id'] ?? '')])->filter()->all();

        return $motivos ?: self::MOTIVOS_REVISION;
    }

    /**
     * @param  array{porcentaje?: float|string, motivo?: string, mensaje?: string, fotos?: list<UploadedFile>}  $datos
     * @return array{ok: bool, status: int, message: string}
     */
    public function ejecutar(MercadoLibreReclamo $reclamo, string $accion, array $datos, User $usuario): array
    {
        if (! isset(self::REQUIERE[$accion])) {
            return ['ok' => false, 'status' => 404, 'message' => 'Acción desconocida.'];
        }

        $candado = Cache::lock("ml:reclamo:accion:{$reclamo->id}", 60);
        if (! $candado->get()) {
            return ['ok' => false, 'status' => 409, 'message' => 'Ya se está ejecutando otra acción en este reclamo.'];
        }

        try {
            if (! $this->sincronizador->releer($reclamo)) {
                return ['ok' => false, 'status' => 502, 'message' => 'No se pudo leer el reclamo en Mercado Libre: no se hizo nada.'];
            }
            $reclamo->refresh();

            if (! $reclamo->abierto()) {
                return ['ok' => false, 'status' => 409, 'message' => 'El reclamo ya se cerró.'];
            }
            if (! $this->disponible($reclamo, $accion)) {
                return ['ok' => false, 'status' => 409, 'message' => 'Mercado Libre ya no ofrece «'.self::ETIQUETAS[$accion].'» en este reclamo.'];
            }

            $resultado = match ($accion) {
                'aceptar_devolucion' => $this->llamar($reclamo, 'reclamo_aceptar_devolucion', "/expected-resolutions/allow-return", []),
                'devolver_dinero' => $this->llamar($reclamo, 'reclamo_devolver_dinero', "/expected-resolutions/refund", []),
                'reembolso_parcial' => $this->reembolsoParcial($reclamo, (float) ($datos['porcentaje'] ?? 0)),
                'revision_ok' => $this->revision($reclamo, null),
                'revision_falla' => $this->revision($reclamo, $datos),
            };

            if ($resultado['validacion'] ?? false) {
                return ['ok' => false, 'status' => 422, 'message' => $resultado['error']];
            }

            MercadoLibreReclamoAccion::create([
                'ml_reclamo_id' => $reclamo->id, 'accion' => $accion, 'detalle' => $resultado['detalle'] ?? null,
                'resultado' => $resultado['error'] === null ? 'ok' : 'error', 'error' => $resultado['error'] ? mb_substr($resultado['error'], 0, 255) : null,
                'user_id' => $usuario->id,
            ]);

            $this->sincronizador->releer($reclamo);

            return $resultado['error'] === null
                ? ['ok' => true, 'status' => 200, 'message' => $this->exito($accion)]
                : ['ok' => false, 'status' => 502, 'message' => $resultado['error']];
        } finally {
            $candado->release();
        }
    }

    /** @return array{error: ?string, detalle?: array, validacion?: bool} */
    private function reembolsoParcial(MercadoLibreReclamo $reclamo, float $porcentaje): array
    {
        $ofertas = $this->ofertasReembolso($reclamo);
        if (! $ofertas['ok']) {
            return ['error' => $ofertas['message']];
        }

        $oferta = collect($ofertas['ofertas'])->first(fn ($o) => abs($o['porcentaje'] - $porcentaje) < 0.001);
        if ($porcentaje >= 100 || ! $oferta) {
            return ['error' => 'Elegí uno de los porcentajes que ofrece Mercado Libre.', 'validacion' => true];
        }

        $r = $this->llamar($reclamo, 'reclamo_reembolso_parcial', '/expected-resolutions/partial-refund', ['percentage' => $oferta['porcentaje']]);

        return $r + ['detalle' => ['porcentaje' => $oferta['porcentaje'], 'importe' => $oferta['importe']]];
    }

    /** @return array{error: ?string, detalle?: array, validacion?: bool} */
    private function revision(MercadoLibreReclamo $reclamo, ?array $falla): array
    {
        $dev = $this->cliente->obtener('reclamo_devolucion', "/post-purchase/v2/claims/{$reclamo->ml_claim_id}/returns");
        $returnId = $dev->exito ? ($dev->datos['id'] ?? null) : null;
        if (! $returnId) {
            return ['error' => 'No se encontró la devolución en Mercado Libre.'];
        }

        if ($falla === null) {
            $r = $this->cliente->enviar('reclamo_revision_devolucion', 'POST', "/post-purchase/v1/returns/{$returnId}/return-review", ['cuerpo_objeto' => true]);

            return ['error' => $r->fallo() ? $this->error($r, 'Mercado Libre no aceptó la revisión.') : null];
        }

        $motivo = (string) ($falla['motivo'] ?? '');
        $fotos = array_values((array) ($falla['fotos'] ?? []));
        if (in_array($motivo, self::MOTIVOS_CON_FOTO, true) && $fotos === []) {
            return ['error' => 'Para este motivo Mercado Libre exige al menos una foto.', 'validacion' => true];
        }

        $nombres = [];
        foreach ($fotos as $foto) {
            /** @var UploadedFile $foto */
            $nombre = $this->nombreSeguro($foto->getClientOriginalName());
            $r = $this->cliente->subirArchivo('reclamo_subir_foto_revision', "/post-purchase/v1/claims/{$reclamo->ml_claim_id}/returns/attachments",
                $nombre, (string) file_get_contents($foto->getRealPath()), (string) $foto->getMimeType());
            $archivo = $r->exito ? ($r->datos['file_name'] ?? $r->datos['filename'] ?? null) : null;
            if (! $archivo) {
                return ['error' => "No se pudo subir «{$nombre}», no se mandó la revisión: ".$this->error($r, 'Mercado Libre no aceptó la foto.')];
            }
            $nombres[] = (string) $archivo;
        }

        $cuerpo = [array_filter(['reason' => $motivo, 'message' => trim((string) ($falla['mensaje'] ?? '')), 'attachments' => $nombres ?: null], fn ($v) => $v !== null)];
        $r = $this->cliente->enviar('reclamo_revision_devolucion', 'POST', "/post-purchase/v1/returns/{$returnId}/return-review", $cuerpo);

        return [
            'error' => $r->fallo() ? $this->error($r, 'Mercado Libre no aceptó la revisión.') : null,
            'detalle' => ['motivo' => $motivo, 'mensaje' => $cuerpo[0]['message'], 'fotos' => array_map(fn ($f) => $f->getClientOriginalName(), $fotos)],
        ];
    }

    /** @return array{error: ?string} */
    private function llamar(MercadoLibreReclamo $reclamo, string $operacion, string $ruta, array $cuerpo): array
    {
        $r = $this->cliente->enviar($operacion, 'POST', "/post-purchase/v1/claims/{$reclamo->ml_claim_id}{$ruta}", $cuerpo);

        return ['error' => $r->fallo() ? $this->error($r, 'Mercado Libre no aceptó la acción.') : null];
    }

    private function error(RespuestaMercadoLibre $r, string $porDefecto): string
    {
        if ($r->fueBloqueada()) {
            return 'No se hizo: el CRM está en modo sólo lectura con Mercado Libre.';
        }
        if ($r->codigoHttp === 403 || $r->codigoHttp === 401) {
            return 'La aplicación de Mercado Libre no tiene permiso para esta acción.';
        }

        return $r->mensajeError ? 'Mercado Libre respondió: '.$r->mensajeError : $porDefecto;
    }

    private function exito(string $accion): string
    {
        return match ($accion) {
            'aceptar_devolucion' => 'Devolución aceptada en Mercado Libre.',
            'reembolso_parcial' => 'Reembolso parcial ofrecido: si el comprador lo acepta, el reclamo se cierra.',
            'devolver_dinero' => 'Mercado Libre le devuelve el dinero al comprador.',
            'revision_ok' => 'Revisión enviada: la devolución llegó bien.',
            'revision_falla' => 'Revisión enviada a Mercado Libre con el problema.',
        };
    }

    /** @param list<string> $acciones */
    private function armar(array $acciones): array
    {
        return array_map(fn ($a) => ['accion' => $a, 'etiqueta' => self::ETIQUETAS[$a]], $acciones);
    }

    private function nombreSeguro(string $nombre): string
    {
        $limpio = Str::ascii((string) preg_replace('/[^\pL\pN ._-]+/u', '_', $nombre));

        return trim($limpio) !== '' ? mb_substr($limpio, 0, 120) : 'foto.jpg';
    }
}
