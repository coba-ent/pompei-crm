<?php

namespace App\Services\MercadoLibre\Bot;

use App\Models\ComprobanteFiscal;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreOrden;
use App\Models\Integraciones\MercadoLibreRespuestaEnviada;
use App\Models\Venta;
use App\Rules\CuitValido;
use App\Services\MercadoLibre\Mensajeria\RecepcionMensajeMercadoLibre;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Único lugar que decide qué factura se le puede mandar a un comprador (spec 127, research R3).
 * Para lo que propone el bot (`para`), ante cualquier duda responde que ninguna: no adjuntar cuesta poco, mandar una equivocada no.
 * Sólo lee: no emite ni modifica comprobantes.
 */
class FacturasDeLaCompra
{
    public function para(MercadoLibreConversacion $conversacion): ResultadoFacturas
    {
        $ordenes = $conversacion->ordenesDelPack();
        $ids = $ordenes->pluck('venta_id')->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return ResultadoFacturas::no(ResultadoFacturas::SIN_VENTA);
        }

        $ventas = Venta::with(['cliente', 'comprobanteFiscal', 'notasCreditoDebito'])->whereKey($ids)->orderBy('id')->get();
        $facturadas = $ventas->filter(fn (Venta $v) => (bool) $v->comprobanteFiscal?->aprobado());

        if ($facturadas->isEmpty()) {
            return ResultadoFacturas::no(ResultadoFacturas::SIN_FACTURA);
        }

        if ($facturadas->count() < $ids->count() || $ordenes->contains(fn ($o) => ! $o->venta_id)) {
            return ResultadoFacturas::no(ResultadoFacturas::FALTA_UNA);
        }

        if ($ventas->contains(fn (Venta $v) => $v->notasCreditoDebito->contains('tipo', 'credito'))) {
            return ResultadoFacturas::no(ResultadoFacturas::NOTA_CREDITO);
        }

        $mensajes = $conversacion->mensajes()->where('origen', 'comprador')->reorder('enviado_en', 'desc')->orderByDesc('id')->get();

        return $this->loQuePidio($mensajes, $ventas) ?? ResultadoFacturas::correctas($ventas->map->comprobanteFiscal->all());
    }

    /**
     * Facturas aprobadas de la compra, para que una persona las adjunte a mano. Acá las dudas (letra,
     * CUIT, nota de crédito, otra venta sin facturar) no frenan: se avisan y decide quien envía.
     *
     * @return array{facturas: list<ComprobanteFiscal>, aviso: ?string}
     */
    public function paraAdjuntar(MercadoLibreConversacion $conversacion): array
    {
        $ids = $conversacion->ordenesDelPack()->pluck('venta_id')->filter()->unique()->values();
        $facturas = $ids->isEmpty() ? [] : Venta::with('comprobanteFiscal')->whereKey($ids)->orderBy('id')->get()
            ->map->comprobanteFiscal->filter(fn (?ComprobanteFiscal $f) => (bool) $f?->aprobado())->values()->all();

        return ['facturas' => $facturas, 'aviso' => $facturas ? $this->para($conversacion)->texto : null];
    }

    /**
     * Spec 134: facturas aprobadas de la compra de un reclamo (la orden y las de su mismo pack), para adjuntarlas
     * a mano. Puede no haber conversación. Una nota de crédito no frena: se avisa y decide quien envía.
     *
     * @return array{facturas: list<ComprobanteFiscal>, aviso: ?string}
     */
    public function paraOrden(?MercadoLibreOrden $orden): array
    {
        if (! $orden) {
            return ['facturas' => [], 'aviso' => null];
        }

        $ids = ($orden->ml_pack_id ? MercadoLibreOrden::where('ml_pack_id', $orden->ml_pack_id)->pluck('venta_id') : collect([$orden->venta_id]))
            ->filter()->unique()->values();
        $ventas = $ids->isEmpty() ? collect() : Venta::with(['comprobanteFiscal', 'notasCreditoDebito'])->whereKey($ids)->orderBy('id')->get();
        $facturas = $ventas->map->comprobanteFiscal->filter(fn (?ComprobanteFiscal $f) => (bool) $f?->aprobado())->values()->all();
        $conNota = $ventas->contains(fn (Venta $v) => $v->notasCreditoDebito->contains('tipo', 'credito'));

        return ['facturas' => $facturas, 'aviso' => $facturas && $conNota ? 'Ojo: la venta tiene una nota de crédito.' : null];
    }

    /** Comprobantes que ya se le mandaron al comprador desde el CRM. @return list<int> */
    public function enviadas(MercadoLibreConversacion $conversacion): array
    {
        return MercadoLibreRespuestaEnviada::query()->where('resultado', 'exito')->whereNotNull('adjuntos')
            ->whereHas('mensaje', fn ($q) => $q->where('ml_conversacion_id', $conversacion->id))
            ->get()->flatMap(fn ($r) => array_column((array) $r->adjuntos, 'comprobante_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** @param Collection<int, MercadoLibreMensaje> $mensajes del comprador, el más nuevo primero */
    private function loQuePidio(Collection $mensajes, Collection $ventas): ?ResultadoFacturas
    {
        $textos = $mensajes->map(fn (MercadoLibreMensaje $m) => str_replace(trim(RecepcionMensajeMercadoLibre::LEYENDA_ADJUNTO), '', (string) $m->texto));

        // Una factura aprobada después del reclamo es la corregida: esa sí se puede mandar.
        foreach ($mensajes as $i => $m) {
            if ($this->diceQueEstaMal($textos[$i]) && $ventas->contains(fn (Venta $v) => ! $v->comprobanteFiscal->created_at?->gt($m->enviado_en))) {
                return ResultadoFacturas::no(ResultadoFacturas::ESTA_MAL);
            }
        }

        // Vale lo último que haya escrito sobre la letra y sobre el CUIT.
        if ($letras = $textos->map(fn ($t) => self::letras($t))->first(fn ($l) => $l !== [])) {
            foreach ($ventas as $v) {
                $emitida = (string) $v->comprobanteFiscal->tipo_comprobante;
                if ($letras !== [$emitida]) {
                    $pide = implode(' y ', array_diff($letras, [$emitida]));

                    return ResultadoFacturas::no(ResultadoFacturas::OTRA_LETRA, "La venta tiene factura {$emitida} y el comprador pide {$pide}.");
                }
            }
        }

        if ($cuits = $textos->map(fn ($t) => self::cuits($t))->first(fn ($c) => $c !== [])) {
            foreach ($ventas as $v) {
                $documento = preg_replace('/\D/', '', (string) $v->cliente?->cuit);
                $coincide = $documento !== '' && collect($cuits)->contains(fn ($c) => $c === $documento || substr($c, 2, 8) === str_pad($documento, 8, '0', STR_PAD_LEFT));
                if (! $coincide) {
                    return ResultadoFacturas::no(ResultadoFacturas::OTRO_CUIT);
                }
            }
        }

        return null;
    }

    private function diceQueEstaMal(string $texto): bool
    {
        foreach (preg_split('/[.!?\n]+/u', $texto) as $frase) {
            $f = ' '.ReglasSeguridad::normalizar($frase).' ';
            if (! preg_match('/ (?:factura|facturas|facturaron|facturado|fact|fac) /', $f)) {
                continue;
            }
            foreach ((array) config('bot_mensajeria.factura.correccion', []) as $palabra) {
                if (str_contains($f, ' '.$palabra)) { // por el comienzo: "equivoc" = equivocada, equivocaron…
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Letras de factura que nombra el texto. La "a" es también preposición: "factura a nombre de"
     * no pide una A. @return list<string>
     */
    public static function letras(string $texto): array
    {
        $t = Str::lower(Str::ascii($texto));
        $comillas = '[\s.:"\'(]*';
        $letras = [];

        $patrones = [
            '/\b(?:facturas?|fact?|fc)\b'.$comillas.'(?:(?:de|en|del)\s+)?(?:(?:tipo|clase|letra)\b)?'.$comillas.'([abc])\b(?!\/)(.*)/s',
            '/\b(?:tipo|clase|letra)\b'.$comillas.'([abc])\b(?!\/)(.*)/s',
            // "…y necesito la A"
            '/\b(?:necesito|quiero|preciso|sea|es|era|por)\s+(?:(?:la|una)\s+)?["\']?([abc])["\']?()\s*(?:[.,;:!?)]|$)/s',
        ];

        foreach ($patrones as $patron) {
            $desde = 0;
            while (preg_match($patron, $t, $m, PREG_OFFSET_CAPTURE, $desde)) {
                if (! ($m[1][0] === 'a' && self::esPreposicion($m[2][0]))) {
                    $letras[] = strtoupper($m[1][0]);
                }
                $desde = $m[1][1] + 1;
            }
        }

        $letras = array_values(array_unique($letras));
        sort($letras);

        return $letras;
    }

    private static function esPreposicion(string $resto): bool
    {
        return (bool) preg_match('/^\s+(?:nombre|mi(?!\s+(?:cuit|razon|empresa))|el|la|los|las|un|una|este|esta|ese|esa|tu|su|traves|cargo|otro|otra|quien|donde|mercado)\b/', $resto);
    }

    /** CUIT válidos (dígito verificador) que aparecen en el texto. @return list<string> */
    public static function cuits(string $texto): array
    {
        preg_match_all('/(?<!\d)\d(?:[\s.\-\/]{0,2}\d){10}(?!\d)/', $texto, $m);

        return array_values(array_filter(array_unique(array_map(fn ($c) => preg_replace('/\D/', '', $c), $m[0])), [CuitValido::class, 'esValido']));
    }
}
