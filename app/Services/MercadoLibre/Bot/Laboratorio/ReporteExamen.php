<?php

namespace App\Services\MercadoLibre\Bot\Laboratorio;

/**
 * Guarda el resultado del examen en la carpeta local (fuera de git) y arma el
 * resumen anónimo para consola/docs (spec 125, FR-010, research R8): sólo
 * números, códigos de caso e índices de conversación, nunca textos.
 */
class ReporteExamen
{
    public static function guardar(string $ruta, array $resultado): string
    {
        $dir = rtrim($ruta, '/\\').DIRECTORY_SEPARATOR.'reportes';
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $archivo = $dir.DIRECTORY_SEPARATOR.'examen-'.now()->format('Ymd-His').'.json';
        file_put_contents($archivo, json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $archivo;
    }

    /** @return list<int>|null números de las conversaciones falladas en el último reporte */
    public static function fallidasDelUltimo(string $ruta): ?array
    {
        $archivos = glob(rtrim($ruta, '/\\').DIRECTORY_SEPARATOR.'reportes'.DIRECTORY_SEPARATOR.'examen-*.json') ?: [];
        if ($archivos === []) {
            return null;
        }
        sort($archivos);
        $ultimo = json_decode((string) file_get_contents(end($archivos)), true);

        return array_values(array_map(fn ($r) => $r['numero'],
            array_filter($ultimo['resultados'] ?? [], fn ($r) => ! $r['acierto'] || $r['grave'])));
    }

    /** @return list<string> */
    public static function resumen(array $r): array
    {
        $lineas = [
            sprintf('Examen del bot — modelo %s — umbral %s — %d conversaciones, %d tandas',
                $r['modelo'], $r['umbral'], $r['conversaciones'], $r['tandas']),
            sprintf('Aciertos: %d/%d (%s %%)   Errores graves: %d   Fallas de IA: %d   Sin contexto: %d',
                $r['aciertos'], $r['conversaciones'], number_format($r['porcentaje'], 1, ',', ''), $r['graves'], $r['fallas_ia'], $r['sin_contexto']),
            'Resultado: '.($r['cortado_por_tope'] ? 'CORTADO POR TOPE DE COSTO' : ($r['aprobado'] ? 'APROBADO' : 'NO APROBADO')).' (criterio ≥ 95 % y 0 graves)',
            sprintf('Costo: USD %s   Duración: %d min %d s', number_format($r['costo_usd'], 4, ',', ''), intdiv($r['duracion_segundos'], 60), $r['duracion_segundos'] % 60),
        ];

        $fallas = array_filter($r['resultados'], fn ($x) => ! $x['acierto'] || $x['grave']);
        if ($fallas) {
            $lineas[] = 'Fallas:';
            foreach ($fallas as $f) {
                $modos = implode(', ', array_map(fn ($t) => ($t['caso_detectado'] ?? '-').':'.$t['modo'], $f['tandas']));
                $lineas[] = sprintf('  #%-4d esperado [%s]  bot [%s]%s  tandas: %s',
                    $f['numero'], implode(', ', $f['esperados']), implode(', ', $f['bot']), $f['grave'] ? '  ⚠ GRAVE' : '', $modos);
            }
        }

        return $lineas;
    }
}
