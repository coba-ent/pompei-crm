<?php

namespace App\Console\Commands;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Bot\InformeSugerencias;
use App\Services\MercadoLibre\Bot\JuezSugerencias;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Spec 126 (US4): cómo vienen las sugerencias del bot y qué casos cumplen el criterio para
 * contestarse solos. Sólo lee la base; sin --detalle no muestra textos ni datos de compradores.
 *
 * Desde el 17/12/2026 mide la decisión frente a lo que llegó, contestara la persona desde el CRM o
 * desde Mercado Libre: la IA compara lo que propuso el bot con lo que se contestó, y juzga si pasárselo
 * a una persona hacía falta (JuezSugerencias). Con --sin-ia no consulta y eso queda "sin juzgar".
 */
class BotInforme extends Command
{
    protected $signature = 'mensajeria:bot-informe
        {--desde= : AAAA-MM-DD (por defecto, hace 30 días)}
        {--hasta= : AAAA-MM-DD (por defecto, hoy)}
        {--caso= : código de un caso del catálogo}
        {--detalle : lista lo juzgado (con cambios, sin usar, descartadas, derivadas y preguntas sin respuesta) con sus textos}
        {--sin-ia : no le pide a la IA que juzgue (lo que no se mandó tal cual queda sin juzgar)}';

    protected $description = 'Bot de ML: mide si lo que decidió el bot estuvo bien, caso por caso';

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

        $juez = ! $this->option('sin-ia') && JuezSugerencias::disponible() ? app(JuezSugerencias::class) : null;
        $r = $informe->armar($desde->startOfDay()->utc(), $hasta->endOfDay()->utc(), $caso, $juez);
        $nombre = fn (?string $c) => str_ends_with((string) $c, InformeSugerencias::CON_FACTURA)
            ? $casos[substr($c, 0, -strlen(InformeSugerencias::CON_FACTURA))]['nombre'].' (con factura)'
            : $casos[$c]['nombre'] ?? ['queja' => 'Queja seria', 'otro' => 'Otro'][$c] ?? (string) $c;

        $this->info('Bot de ML — sugerencias del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'));

        // Spec 133: corrido completo y con juez, el resultado de las preguntas queda para la confirmación
        // del interruptor de preguntas automáticas.
        if ($caso === null && $juez !== null) {
            MercadoLibreBotConfiguracion::actual()->update([
                'ultimo_informe' => ['desde' => $desde->format('d/m/Y'), 'hasta' => $hasta->format('d/m/Y'), 'pregunta' => $informe->resumenPreguntas($r), 'postventa' => $informe->resumenPostventa($r)],
                'ultimo_informe_en' => now(),
            ]);
            $this->line('Resultado guardado para la pantalla del bot.');
        }

        if ($r['total'] === 0) {
            $this->line('No hay sugerencias en este período.');

            return self::SUCCESS;
        }

        $pct = fn (?float $p) => $p === null ? '—' : number_format($p * 100, 0).' %';

        if ($r['casos']) {
            $this->line('Lo que contestó el bot (se compara con lo que contestó la persona, desde el CRM o desde Mercado Libre):');
            $this->table(
                ['Caso', 'Total', 'Buenas', 'Malas', 'Sin juzgar', 'Pendientes', '% buenas', 'Tal cual', 'Con cambios', 'Por otro lado', 'Descartadas', '¿Listo?'],
                array_map(fn ($c, $f) => [
                    $nombre($c), $f['total'], $f['buenas'], $f['malas'], $f['sin_juzgar'], $f['pendiente'], $pct($f['proporcion']),
                    $f['sin_cambios'], $f['con_cambios'], $f['sin_usar'], $f['descartada'],
                    $f['falta'] === null ? 'SÍ' : 'no: '.$f['falta'],
                ], array_keys($r['casos']), $r['casos'])
            );
        }

        if ($r['derivadas']) {
            $this->line('Lo que se le pasó a una persona (¿hacía falta una persona?):');
            $this->table(
                ['Caso', 'Total', 'Bien', 'Mal', 'Sin juzgar'],
                array_map(fn ($c, $f) => [$nombre($c), $f['total'], $f['bien'], $f['mal'], $f['sin_juzgar']], array_keys($r['derivadas']), $r['derivadas'])
            );
        }

        if ($r['preguntas']) {
            $this->line('Preguntas de publicaciones que no supo contestar (no inventó respuesta): '.implode(', ', array_map(fn ($c, $n) => "{$c} {$n}", array_keys($r['preguntas']), $r['preguntas'])).'.');
        }
        $this->line("No intervino (regla): {$r['sin_accion']} · Errores: {$r['errores']} · Pedidas a mano: {$r['a_mano']} (no cuentan)"
            .' · Costo IA del bot: USD '.number_format($r['costo_usd'], 4, ',', '')
            .($r['juzgado'] ? ' · Costo IA del juez: USD '.number_format($r['costo_juez'], 4, ',', '') : ''));

        if (! $r['juzgado']) {
            $this->warn('Sin juez de IA ('.($this->option('sin-ia') ? '--sin-ia' : 'falta la clave de la IA').'): lo que no se mandó tal cual quedó sin juzgar.');
        }

        if ($fh = $r['fuera_horario']) {
            $n = fn (string $estado) => (int) ($fh[$estado] ?? 0);
            $this->line('Fuera de horario: enviadas '.$n('enviada').' · habrían salido '.$n('simulada').' · no hizo falta '.$n('no_hizo_falta')
                .' · ya en horario '.$n('en_horario').' · por tope '.$n('tope').' · repetidas '.$n('repetida').' · fallidas '.$n('fallida')
                .' · volvieron a preguntar '.$n('volvieron').' de '.$n('enviada').' (7 días). No cuentan para el criterio.');
        }

        if ($a = $r['automaticas']) {
            $this->line('Preguntas automáticas: enviadas '.$a['enviada'].' · no hizo falta '.$a['no_hizo_falta'].' · por tope '.$a['tope']
                .' · fallidas '.$a['fallida'].' · volvieron a escribir '.$a['volvieron'].' de '.$a['enviada'].' (24 h)');
        }

        if ($a = $r['automaticas_postventa']) {
            $porCaso = implode(', ', array_map(fn ($c, $n) => $nombre($c).' '.$n, array_keys($a['por_caso']), $a['por_caso']));
            $this->line('Post-venta automática: enviadas '.$a['enviada'].($porCaso !== '' ? ' ('.$porCaso.')' : '').' · no hizo falta '.$a['no_hizo_falta']
                .' · por tope '.$a['tope'].' · fallidas '.$a['fallida'].' · volvieron a escribir '.$a['volvieron'].' de '.$a['enviada'].' (24 h)');
        }

        if ($p = $r['posteriores']) {
            $this->line('Facturas aprobadas después del pedido: '.$p['total'].' ('.implode(', ', array_map(fn ($e, $n) => "{$e} {$n}", array_keys(array_slice($p, 1)), array_slice($p, 1))).'). No cuentan para el criterio.');
        }

        $k = config('bot_mensajeria.criterio_automatico');
        $this->line("\"Listo\" = {$k['min_medidas']} o más respuestas juzgadas, ".($k['min_buenas'] * 100).' % o más buenas y 0 descartadas.');

        $provisorios = array_intersect((array) config('bot_mensajeria.textos_provisorios'), array_keys($r['casos']));
        if ($provisorios) {
            $this->warn('Textos todavía sin confirmar por Pompei: '.implode(', ', array_map($nombre, $provisorios)).'.');
        }

        if ($this->option('detalle')) {
            foreach ($r['detalle'] as $d) {
                $veredicto = $d['buena'] === null ? 'sin juzgar' : ($d['buena'] ? 'BIEN' : 'MAL');
                $this->newLine();
                $this->line("#{$d['id']} · ".($d['caso'] ? $nombre($d['caso']) : 'Queja seria').' · '.str_replace('_', ' ', $d['resultado'])." · {$veredicto}: {$d['motivo']}");
                $this->line('  Comprador: '.$d['comprador']);
                $this->line('  Bot:       '.($d['sugerido'] ?: '—'));
                $this->line('  Persona:   '.($d['enviado'] ?? '—'));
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
