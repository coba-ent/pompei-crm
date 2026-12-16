<?php

namespace App\Services\MercadoLibre\Bot;

use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreSugerencia;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Mide con mensajes reales qué tan bien sugiere el bot (spec 126, research R10). El resultado
 * de cada sugerencia se calcula, no se guarda. Sólo lee la base.
 */
class InformeSugerencias
{
    public const RESULTADOS = ['sin_cambios', 'con_cambios', 'descartada', 'sin_usar', 'pendiente'];

    /** Sufijo de la fila de un caso que se sugirió con la factura adjunta (spec 127, FR-020). */
    public const CON_FACTURA = '+factura';

    /**
     * @return array{casos: array<string, array<string, mixed>>, persona: array<string, int>, preguntas: array<string, int>, sin_accion: int,
     *               errores: int, a_mano: int, posteriores: array<string, int>, costo_usd: float, total: int, detalle: list<array<string, mixed>>}
     */
    public function armar(CarbonInterface $desde, CarbonInterface $hasta, ?string $caso = null): array
    {
        $todas = MercadoLibreSugerencia::query()
            ->whereBetween('created_at', [$desde, $hasta])
            ->where(fn ($q) => $q->whereNotNull('modo')->orWhere('estado', MercadoLibreSugerencia::ERROR))
            ->when($caso, fn ($q) => $q->where('caso', $caso))
            ->with(['respuesta', 'mensaje'])
            ->orderBy('id')->get();

        $costo = (float) $todas->sum('costo_usd');
        $vigentes = $todas->whereNull('reemplazada_en');
        // Las trajo una factura aprobada, no un mensaje: no miden si el bot entiende.
        $posteriores = $vigentes->where('origen', MercadoLibreSugerencia::DE_FACTURA);
        $vigentes = $vigentes->where('origen', MercadoLibreSugerencia::DE_MENSAJE);
        $delBot = $vigentes->whereNull('pedida_por');
        $listas = $delBot->where('estado', MercadoLibreSugerencia::LISTA);

        return [
            'total' => $vigentes->count() + $posteriores->count(),
            'casos' => $listas->groupBy(fn ($s) => $s->caso.($s->adjuntos ? self::CON_FACTURA : ''))->map(fn (Collection $g) => $this->resumir($g))->sortByDesc('total')->all(),
            'preguntas' => $delBot->where('caso', MercadoLibreSugerencia::PREGUNTA)->where('estado', MercadoLibreSugerencia::PERSONA)
                ->countBy(fn ($s) => $s->fuentes ? 'dato útil' : 'sin respuesta')->all(),
            'persona' => $delBot->where('estado', MercadoLibreSugerencia::PERSONA)->where('caso', '!=', MercadoLibreSugerencia::PREGUNTA)
                ->countBy(fn ($s) => $s->caso ?? 'queja')->sortDesc()->all(),
            'sin_accion' => $delBot->where('estado', MercadoLibreSugerencia::SIN_ACCION)->count(),
            'errores' => $delBot->where('estado', MercadoLibreSugerencia::ERROR)->count(),
            'a_mano' => $vigentes->whereNotNull('pedida_por')->count(),
            'posteriores' => $posteriores->isEmpty() ? [] : ['total' => $posteriores->count()]
                + $posteriores->countBy(fn ($s) => match (true) {
                    $s->descartada_en !== null => 'descartadas',
                    $s->respuesta !== null => 'enviadas',
                    default => 'sin enviar',
                })->all(),
            'costo_usd' => $costo,
            'detalle' => $listas->map(fn ($s) => [$s, $this->resultado($s)])
                ->filter(fn ($par) => in_array($par[1], ['con_cambios', 'descartada', 'sin_usar'], true))
                ->map(fn ($par) => [
                    'id' => $par[0]->id, 'caso' => $par[0]->caso, 'resultado' => $par[1],
                    'comprador' => $par[0]->mensaje?->texto, 'sugerido' => $par[0]->texto_sugerido,
                    'enviado' => $par[0]->respuesta?->texto_enviado ?? $this->primeraRespuesta($par[0])?->texto,
                ])->values()->all(),
        ];
    }

    public function resultado(MercadoLibreSugerencia $s): string
    {
        return match (true) {
            $s->descartada_en !== null => 'descartada',
            $s->respuesta !== null => $s->respuesta->sugerencia_editada ? 'con_cambios' : 'sin_cambios',
            $this->primeraRespuesta($s) !== null => 'sin_usar',
            default => 'pendiente',
        };
    }

    /** @param Collection<int, MercadoLibreSugerencia> $sugerencias @return array<string, mixed> */
    private function resumir(Collection $sugerencias): array
    {
        $r = array_fill_keys(self::RESULTADOS, 0);
        foreach ($sugerencias as $s) {
            $r[$this->resultado($s)]++;
        }

        $enviadas = $r['sin_cambios'] + $r['con_cambios'];
        $proporcion = $enviadas > 0 ? $r['sin_cambios'] / $enviadas : null;
        $criterio = (array) config('bot_mensajeria.criterio_automatico');

        $falta = match (true) {
            $sugerencias->first()->caso === MercadoLibreSugerencia::PREGUNTA => 'la contesta una persona',
            $r['descartada'] > 0 => $r['descartada'].' descartada'.($r['descartada'] > 1 ? 's' : ''),
            $enviadas < (int) $criterio['min_enviadas'] => 'faltan envíos',
            $proporcion < (float) $criterio['min_sin_cambios'] => 'muchas con cambios',
            default => null,
        };

        return $r + ['total' => $sugerencias->count(), 'enviadas' => $enviadas, 'proporcion' => $proporcion, 'falta' => $falta];
    }

    private function primeraRespuesta(MercadoLibreSugerencia $s): ?MercadoLibreMensaje
    {
        if (! $s->mensaje) {
            return null;
        }

        return MercadoLibreMensaje::where('ml_conversacion_id', $s->ml_conversacion_id)
            ->where('origen', 'negocio')
            ->where(fn ($q) => $q->where('enviado_en', '>', $s->mensaje->enviado_en)
                ->orWhere(fn ($w) => $w->where('enviado_en', $s->mensaje->enviado_en)->where('id', '>', $s->mensaje->id)))
            ->orderBy('enviado_en')->orderBy('id')->first();
    }
}
