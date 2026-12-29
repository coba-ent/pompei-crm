<?php

namespace App\Services\MercadoLibre\Bot;

use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreSugerencia;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Mide con mensajes reales qué tan bien decide el bot (spec 126, research R10). El resultado de cada
 * sugerencia se calcula, no se guarda. Sólo lee la base.
 *
 * Desde el 17/12/2026 lo que se mide es la DECISIÓN frente a lo que llegó, no por dónde contestó la
 * persona: una respuesta del bot cuenta como buena si dice lo mismo que lo que se contestó (desde el
 * CRM o desde Mercado Libre), y pasársela a una persona cuenta como buena si hacía falta una persona.
 * Eso lo decide JuezSugerencias; sin juez, lo que no se mandó tal cual queda "sin juzgar".
 */
class InformeSugerencias
{
    public const RESULTADOS = ['sin_cambios', 'con_cambios', 'descartada', 'sin_usar', 'pendiente'];

    /** Sufijo de la fila de un caso que se sugirió con la factura adjunta (spec 127, FR-020). */
    public const CON_FACTURA = '+factura';

    private ?JuezSugerencias $juez = null;

    /**
     * @return array{casos: array<string, array<string, mixed>>, persona: array<string, int>, derivadas: array<string, array<string, int>>,
     *               preguntas: array<string, int>, sin_accion: int, errores: int, a_mano: int, posteriores: array<string, int>,
     *               costo_usd: float, costo_juez: float, juzgado: bool, total: int, detalle: list<array<string, mixed>>}
     */
    public function armar(CarbonInterface $desde, CarbonInterface $hasta, ?string $caso = null, ?JuezSugerencias $juez = null): array
    {
        $this->juez = $juez;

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
        // Lo que el bot mandó solo no lo revisó nadie: no puede contar como "tal cual" (spec 135, FR-011).
        $listas = $delBot->where('estado', MercadoLibreSugerencia::LISTA)
            ->reject(fn ($s) => $s->automatica === MercadoLibreSugerencia::AUTO_ENVIADA);
        $aPersona = $delBot->where('estado', MercadoLibreSugerencia::PERSONA);
        $derivadas = $aPersona->where('caso', '!=', MercadoLibreSugerencia::PREGUNTA);
        $noSupo = $aPersona->where('caso', MercadoLibreSugerencia::PREGUNTA);

        $juzgadas = $listas->map(fn ($s) => $this->juzgarRespuesta($s))->values();
        $juzgadasDerivadas = $derivadas->map(fn ($s) => $this->juzgarDerivacion($s))->values();

        $detalle = $juzgadas->filter(fn ($j) => in_array($j['resultado'], ['con_cambios', 'descartada', 'sin_usar'], true))->values()->all();
        array_push($detalle, ...$juzgadasDerivadas->all());
        foreach ($noSupo as $s) {
            $detalle[] = $this->fila($s, 'pregunta sin respuesta', null,
                $s->fuentes ? 'Encontró un dato útil, pero no alcanzaba para contestar.' : 'No encontró nada para contestar.');
        }

        return [
            'total' => $vigentes->count() + $posteriores->count(),
            'casos' => $juzgadas->groupBy('fila')->map(fn (Collection $g) => $this->resumir($g))->sortByDesc('total')->all(),
            'derivadas' => $juzgadasDerivadas->groupBy(fn ($j) => $j['caso'] ?? 'queja')->map(fn (Collection $g) => [
                'total' => $g->count(),
                'bien' => $g->whereStrict('buena', true)->count(),
                'mal' => $g->whereStrict('buena', false)->count(),
                'sin_juzgar' => $g->whereNull('buena')->count(),
            ])->sortByDesc('total')->all(),
            'preguntas' => $noSupo->countBy(fn ($s) => $s->fuentes ? 'dato útil' : 'sin respuesta')->all(),
            'persona' => $derivadas->countBy(fn ($s) => $s->caso ?? 'queja')->sortDesc()->all(),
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
            'costo_juez' => $juez?->costo() ?? 0.0,
            'juzgado' => $juez !== null,
            'detalle' => $detalle,
            'fuera_horario' => $caso === null || $caso === MercadoLibreSugerencia::PREGUNTA ? $this->fueraHorario($desde, $hasta) : [],
            'automaticas' => $caso === null || $caso === MercadoLibreSugerencia::PREGUNTA ? $this->automaticas($desde, $hasta, true) : [],
            'automaticas_postventa' => $caso !== MercadoLibreSugerencia::PREGUNTA ? $this->automaticas($desde, $hasta, false, $caso) : [],
        ];
    }

    /**
     * Spec 133 (FR-013) y 135 (FR-011): lo que el bot mandó solo, de preguntas o de post-venta, y de eso cuántos
     * compradores volvieron a escribir dentro de las 24 horas. En post-venta suma las enviadas por caso. Vacío si
     * no hubo ninguna.
     *
     * @return array<string, mixed>
     */
    private function automaticas(CarbonInterface $desde, CarbonInterface $hasta, bool $preguntas, ?string $caso = null): array
    {
        $resueltas = MercadoLibreSugerencia::query()
            ->whereNotNull('automatica')->where('automatica', '!=', MercadoLibreSugerencia::AUTO_PROGRAMADA)
            ->where('caso', $preguntas ? '=' : '!=', MercadoLibreSugerencia::PREGUNTA)
            ->when($caso, fn ($q) => $q->where('caso', $caso))
            ->whereBetween('automatica_en', [$desde, $hasta])
            ->get(['id', 'ml_conversacion_id', 'caso', 'automatica', 'automatica_en']);

        if ($resueltas->isEmpty()) {
            return [];
        }

        $volvieron = $resueltas->where('automatica', MercadoLibreSugerencia::AUTO_ENVIADA)
            ->filter(fn ($s) => MercadoLibreMensaje::where('ml_conversacion_id', $s->ml_conversacion_id)
                ->where('origen', 'comprador')
                ->where('enviado_en', '>', $s->automatica_en)
                ->where('enviado_en', '<=', $s->automatica_en->copy()->addDay())
                ->exists())->count();

        // array_merge y no "+": con "+" los ceros de la izquierda ganan y se pierden los conteos.
        return array_merge(array_fill_keys(['enviada', 'no_hizo_falta', 'tope', 'fallida'], 0), $resueltas->countBy('automatica')->all())
            + ['volvieron' => $volvieron]
            + ($preguntas ? [] : ['por_caso' => $resueltas->where('automatica', MercadoLibreSugerencia::AUTO_ENVIADA)->countBy('caso')->sortDesc()->all()]);
    }

    /**
     * Spec 135 (FR-003): cómo viene cada caso de post-venta frente al criterio, para mostrarlo al lado de su
     * interruptor. La factura junta las dos filas (con y sin la factura adjunta).
     *
     * @param  array<string, mixed>  $informe  lo que devuelve armar()
     * @return array<string, array{medidas: int, buenas: int, proporcion: ?float, cumple: bool}>
     */
    public function resumenPostventa(array $informe): array
    {
        $resumen = [];

        foreach ((array) config('bot_mensajeria.casos') as $codigo => $caso) {
            if (($caso['modo'] ?? null) === 'persona') {
                continue;
            }

            $filas = array_filter([$informe['casos'][$codigo] ?? null, $informe['casos'][$codigo.self::CON_FACTURA] ?? null]);
            $resumen[$codigo] = $this->cumple(
                array_sum(array_map(fn ($f) => (int) ($f['medidas'] ?? 0), $filas)),
                array_sum(array_map(fn ($f) => (int) ($f['buenas'] ?? 0), $filas)),
                array_sum(array_map(fn ($f) => (int) ($f['descartada'] ?? 0), $filas)),
            );
        }

        return $resumen;
    }

    /** @return array{medidas: int, buenas: int, proporcion: ?float, cumple: bool} */
    private function cumple(int $medidas, int $buenas, int $descartadas): array
    {
        $criterio = (array) config('bot_mensajeria.criterio_automatico');
        $proporcion = $medidas > 0 ? $buenas / $medidas : null;

        return [
            'medidas' => $medidas, 'buenas' => $buenas, 'proporcion' => $proporcion,
            'cumple' => $medidas >= (int) $criterio['min_medidas'] && $proporcion >= (float) $criterio['min_buenas'] && $descartadas === 0,
        ];
    }

    /**
     * Spec 133 (FR-007): cómo vienen las respuestas a preguntas frente al criterio, para la confirmación del
     * interruptor de preguntas automáticas.
     *
     * @param  array<string, mixed>  $informe  lo que devuelve armar()
     * @return array{medidas: int, buenas: int, proporcion: ?float, cumple: bool}
     */
    public function resumenPreguntas(array $informe): array
    {
        $criterio = (array) config('bot_mensajeria.criterio_automatico');
        $fila = $informe['casos'][MercadoLibreSugerencia::PREGUNTA] ?? [];
        $medidas = (int) ($fila['medidas'] ?? 0);
        $buenas = (int) ($fila['buenas'] ?? 0);
        $proporcion = $medidas > 0 ? $buenas / $medidas : null;

        return [
            'medidas' => $medidas, 'buenas' => $buenas, 'proporcion' => $proporcion,
            'cumple' => $medidas >= (int) $criterio['min_medidas'] && $proporcion >= (float) $criterio['min_buenas']
                && (int) ($fila['descartada'] ?? 0) === 0,
        ];
    }

    /**
     * Spec 131 (FR-012): qué pasó con la respuesta automática fuera de horario. No entra en los cuadros
     * ni en el criterio: es un texto fijo, no una decisión del bot.
     *
     * @return array<string, int>
     */
    private function fueraHorario(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $resueltas = MercadoLibreSugerencia::query()
            ->whereNotNull('fuera_horario')->where('fuera_horario', '!=', MercadoLibreSugerencia::FH_PROGRAMADA)
            ->whereBetween('fuera_horario_en', [$desde, $hasta])
            ->get(['id', 'ml_conversacion_id', 'fuera_horario', 'fuera_horario_en']);

        if ($resueltas->isEmpty()) {
            return [];
        }

        $enviadas = $resueltas->where('fuera_horario', MercadoLibreSugerencia::FH_ENVIADA);
        $volvieron = $enviadas->filter(fn ($s) => MercadoLibreMensaje::where('ml_conversacion_id', $s->ml_conversacion_id)
            ->where('origen', 'comprador')
            ->where('enviado_en', '>', $s->fuera_horario_en)
            ->where('enviado_en', '<=', $s->fuera_horario_en->copy()->addDays(7))
            ->exists())->count();

        return $resueltas->countBy('fuera_horario')->all() + ['volvieron' => $volvieron];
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

    /** @return array<string, mixed> */
    private function juzgarRespuesta(MercadoLibreSugerencia $s): array
    {
        $resultado = $this->resultado($s);
        $sugerido = (string) $s->texto_sugerido.($s->adjuntos ? ' [con la factura adjunta]' : '');

        [$buena, $motivo] = match (true) {
            $resultado === 'sin_cambios' => [true, 'Se mandó tal cual.'],
            $resultado === 'descartada' => [false, 'Una persona la descartó en el CRM.'],
            $resultado === 'pendiente' => [null, 'Todavía nadie contestó.'],
            $this->juez === null => [null, 'Sin juzgar.'],
            default => array_values($this->juez->respuesta($this->cliente($s), $sugerido, $this->enviado($s))),
        };

        return ['fila' => $s->caso.($s->adjuntos ? self::CON_FACTURA : '')]
            + ['sugerido' => $sugerido] + $this->fila($s, $resultado, $buena, $motivo);
    }

    /** @return array<string, mixed> */
    private function juzgarDerivacion(MercadoLibreSugerencia $s): array
    {
        $motivo = trim($s->motivo.($s->aviso ? ' — '.$s->aviso : ''));

        [$buena, $porque] = $this->juez === null
            ? [null, 'Sin juzgar.']
            : array_values($this->juez->derivacion($this->cliente($s), $motivo, $this->enviado($s), $this->casosSimples()));

        return ['sugerido' => '(se la pasó a una persona: '.$motivo.')'] + $this->fila($s, 'derivada', $buena, $porque);
    }

    /** @return array<string, mixed> */
    private function fila(MercadoLibreSugerencia $s, string $resultado, ?bool $buena, string $motivo): array
    {
        return [
            'id' => $s->id, 'caso' => $s->caso, 'resultado' => $resultado, 'buena' => $buena, 'motivo' => $motivo,
            'comprador' => $s->mensaje?->texto, 'sugerido' => $s->texto_sugerido, 'enviado' => $this->enviado($s),
        ];
    }

    /** @param Collection<int, array<string, mixed>> $juzgadas @return array<string, mixed> */
    private function resumir(Collection $juzgadas): array
    {
        $r = array_fill_keys(self::RESULTADOS, 0);
        foreach ($juzgadas as $j) {
            $r[$j['resultado']]++;
        }

        $buenas = $juzgadas->whereStrict('buena', true)->count();
        $malas = $juzgadas->whereStrict('buena', false)->count();
        $medidas = $buenas + $malas;
        $proporcion = $medidas > 0 ? (float) $buenas / $medidas : null;
        $criterio = (array) config('bot_mensajeria.criterio_automatico');

        $falta = match (true) {
            $juzgadas->first()['caso'] === MercadoLibreSugerencia::PREGUNTA => 'la contesta una persona',
            $r['descartada'] > 0 => $r['descartada'].' descartada'.($r['descartada'] > 1 ? 's' : ''),
            $medidas < (int) $criterio['min_medidas'] => 'faltan casos',
            $proporcion < (float) $criterio['min_buenas'] => 'muchas malas',
            default => null,
        };

        return $r + [
            'total' => $juzgadas->count(), 'buenas' => $buenas, 'malas' => $malas,
            'sin_juzgar' => $juzgadas->whereNull('buena')->count() - $r['pendiente'],
            'medidas' => $medidas, 'proporcion' => $proporcion, 'falta' => $falta,
        ];
    }

    /** Los casos que el bot sabe contestar (solo o sugerido): contra eso se juzga una derivación. */
    private function casosSimples(): array
    {
        return array_map(
            fn ($c) => ['nombre' => $c['nombre'], 'descripcion' => $c['descripcion'] ?? ''],
            array_filter((array) config('bot_mensajeria.casos'), fn ($c) => ($c['modo'] ?? null) !== 'persona')
        );
    }

    /** Los mensajes del comprador de la tanda (hasta la última respuesta del negocio), el último incluido. */
    private function cliente(MercadoLibreSugerencia $s): string
    {
        if (! $s->mensaje) {
            return '';
        }

        $previos = MercadoLibreMensaje::where('ml_conversacion_id', $s->ml_conversacion_id)
            ->where(fn ($q) => $q->where('enviado_en', '<', $s->mensaje->enviado_en)
                ->orWhere(fn ($w) => $w->where('enviado_en', $s->mensaje->enviado_en)->where('id', '<', $s->mensaje->id)))
            ->orderByDesc('enviado_en')->orderByDesc('id')->limit(5)->get();

        $tanda = [];
        foreach ($previos as $m) {
            if ($m->origen === 'negocio') {
                break;
            }
            array_unshift($tanda, (string) $m->texto);
        }
        $tanda[] = (string) $s->mensaje->texto;

        return implode("\n", array_filter($tanda, fn ($t) => trim($t) !== ''));
    }

    /** Lo que contestó el negocio, desde el CRM o desde Mercado Libre: los mensajes seguidos hasta que vuelve a escribir el comprador. */
    private function enviado(MercadoLibreSugerencia $s): ?string
    {
        if ($s->respuesta) {
            return $s->respuesta->texto_enviado;
        }

        $primera = $this->primeraRespuesta($s);
        if (! $primera) {
            return null;
        }

        $siguientes = MercadoLibreMensaje::where('ml_conversacion_id', $s->ml_conversacion_id)
            ->where(fn ($q) => $q->where('enviado_en', '>', $primera->enviado_en)
                ->orWhere(fn ($w) => $w->where('enviado_en', $primera->enviado_en)->where('id', '>', $primera->id)))
            ->orderBy('enviado_en')->orderBy('id')->limit(2)->get();

        $textos = [(string) $primera->texto];
        foreach ($siguientes as $m) {
            if ($m->origen !== 'negocio') {
                break;
            }
            $textos[] = (string) $m->texto;
        }

        return implode(' / ', $textos);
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
