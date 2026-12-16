<?php

namespace App\Console\Commands;

use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Bot\InformeSugerencias;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Spec 126 (US4): cómo vienen las sugerencias del bot y qué casos cumplen el criterio para
 * contestarse solos. Sólo lee la base; sin --detalle no muestra textos ni datos de compradores.
 */
class BotInforme extends Command
{
    protected $signature = 'mensajeria:bot-informe
        {--desde= : AAAA-MM-DD (por defecto, hace 30 días)}
        {--hasta= : AAAA-MM-DD (por defecto, hoy)}
        {--caso= : código de un caso del catálogo}
        {--detalle : lista las descartadas, con cambios y sin usar, con sus textos}';

    protected $description = 'Bot de ML: mide las sugerencias con mensajes reales, caso por caso';

    public function handle(InformeSugerencias $informe): int
    {
        $zona = config('app.display_timezone');
        $hoy = CarbonImmutable::now($zona);

        try {
            $desde = $this->fecha('desde', $zona) ?? $hoy->subDays(30);
            $hasta = $this->fecha('hasta', $zona) ?? $hoy;
        } catch (Throwable) {
            $this->error('Las fechas van como AAAA-MM-DD.');

            return self::FAILURE;
        }

        $caso = $this->option('caso') ?: null;
        $casos = (array) config('bot_mensajeria.casos');
        $casos += [MercadoLibreSugerencia::PREGUNTA => ['nombre' => 'Pregunta de publicación']];
        if ($caso !== null && ! isset($casos[$caso])) {
            $this->error('Caso desconocido. Los casos son: '.implode(', ', array_keys($casos)).'.');

            return self::FAILURE;
        }

        $r = $informe->armar($desde->startOfDay()->utc(), $hasta->endOfDay()->utc(), $caso);
        $nombre = fn (?string $c) => str_ends_with((string) $c, InformeSugerencias::CON_FACTURA)
            ? $casos[substr($c, 0, -strlen(InformeSugerencias::CON_FACTURA))]['nombre'].' (con factura)'
            : $casos[$c]['nombre'] ?? ['queja' => 'Queja seria', 'otro' => 'Otro'][$c] ?? (string) $c;

        $this->info('Bot de ML — sugerencias del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'));

        if ($r['total'] === 0) {
            $this->line('No hay sugerencias en este período.');

            return self::SUCCESS;
        }

        $this->table(
            ['Caso', 'Total', 'Sin cambios', 'Con cambios', 'Descartadas', 'Sin usar', 'Pendientes', '% sin cambios', '¿Listo?'],
            array_map(fn ($c, $f) => [
                $nombre($c), $f['total'], $f['sin_cambios'], $f['con_cambios'], $f['descartada'], $f['sin_usar'], $f['pendiente'],
                $f['proporcion'] === null ? '—' : number_format($f['proporcion'] * 100, 0).' %',
                $f['falta'] === null ? 'SÍ' : 'no: '.$f['falta'],
            ], array_keys($r['casos']), $r['casos'])
        );

        $this->line('Para una persona: '.array_sum($r['persona']).($r['persona']
            ? ' ('.implode(', ', array_map(fn ($c, $n) => $nombre($c)." {$n}", array_keys($r['persona']), $r['persona'])).')' : ''));
        if ($r['preguntas']) {
            $this->line('Preguntas de publicaciones sin texto propuesto: '.implode(', ', array_map(fn ($c, $n) => "{$c} {$n}", array_keys($r['preguntas']), $r['preguntas'])).'.');
        }
        $this->line("Sin acción: {$r['sin_accion']} · Errores: {$r['errores']} · Pedidas a mano: {$r['a_mano']} (no cuentan)"
            .' · Costo IA: USD '.number_format($r['costo_usd'], 4, ',', ''));

        if ($p = $r['posteriores']) {
            $this->line('Facturas aprobadas después del pedido: '.$p['total'].' ('.implode(', ', array_map(fn ($e, $n) => "{$e} {$n}", array_keys(array_slice($p, 1)), array_slice($p, 1))).'). No cuentan para el criterio.');
        }

        $k = config('bot_mensajeria.criterio_automatico');
        $this->line("\"Listo\" = {$k['min_enviadas']} o más enviadas, ".($k['min_sin_cambios'] * 100).' % o más sin cambios y 0 descartadas. Las "sin usar" hay que revisarlas (--detalle).');

        $provisorios = array_intersect((array) config('bot_mensajeria.textos_provisorios'), array_keys($r['casos']));
        if ($provisorios) {
            $this->warn('Textos todavía sin confirmar por Pompei: '.implode(', ', array_map($nombre, $provisorios)).'.');
        }

        if ($this->option('detalle')) {
            foreach ($r['detalle'] as $d) {
                $this->newLine();
                $this->line("#{$d['id']} · {$nombre($d['caso'])} · ".str_replace('_', ' ', $d['resultado']));
                $this->line('  Comprador: '.$d['comprador']);
                $this->line('  Sugerido:  '.$d['sugerido']);
                $this->line('  Enviado:   '.($d['enviado'] ?? '—'));
            }
        }

        return self::SUCCESS;
    }

    private function fecha(string $opcion, string $zona): ?CarbonImmutable
    {
        $valor = $this->option($opcion);

        if (! $valor) {
            return null;
        }

        $fecha = CarbonImmutable::createFromFormat('!Y-m-d', $valor, $zona);
        throw_unless($fecha && $fecha->format('Y-m-d') === $valor, \InvalidArgumentException::class);

        return $fecha;
    }
}
