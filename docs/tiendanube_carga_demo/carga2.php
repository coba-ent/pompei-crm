<?php
// Carga el catálogo de Pompei (carga2.json) en la tienda DEMO. Retomable: lo ya creado (por nombre) se completa, no se duplica.
use App\Models\Integraciones\TiendanubeConexionRest;
use Illuminate\Support\Facades\Http;
$c = TiendanubeConexionRest::actual();
if ((int) $c->store_id !== 8033097) { throw new RuntimeException('ABORTADO: no es la demo'); }
$S = getenv('CARGA_DIR').'/';
$solo = getenv('CARGA_SOLO') ?: null;
$base = "https://api.tiendanube.com/v1/{$c->store_id}";
$h = ['Authentication' => 'bearer '.$c->access_token, 'User-Agent' => 'pompei local'];
$api = function (string $m, string $u, array $d = [], bool $tolerar = false) use ($h, $base) {
    for ($i = 0; $i < 6; $i++) {
        usleep(550000);
        try { $q = Http::withHeaders($h)->acceptJson()->timeout(120); $r = $m === 'get' ? $q->get("$base/$u", $d) : $q->$m("$base/$u", $d); }
        catch (\Illuminate\Http\Client\ConnectionException $e) { if ($m === 'post') { throw $e; } sleep(3); continue; }
        if ($r->status() === 429 || ($r->status() >= 500 && $m !== 'post')) { sleep(4); continue; }
        break;
    }
    if (! $r->successful()) { if ($tolerar) { echo "  !! $m $u {$r->status()} ".substr($r->body(), 0, 300)."\n"; return null; } throw new RuntimeException("$m $u: {$r->status()} ".substr($r->body(), 0, 500)); }
    return $r->json();
};
$J = json_decode(file_get_contents($S.'carga2.json'), true);
$cats = $api('get', 'categories', ['per_page' => 200]);
$cat = function ($n, $padre = 0) use (&$cats, $api) {
    foreach ($cats as $k) { if (($k['name']['es'] ?? '') === $n && (int) ($k['parent'] ?? 0) === $padre) { return $k['id']; } }
    $x = $api('post', 'categories', array_filter(['name' => ['es' => $n], 'parent' => $padre ?: null])); $cats[] = $x; echo "Categoría $n → {$x['id']}\n"; return $x['id'];
};
$todos = []; for ($pg = 1; $pg < 5; $pg++) { $r = $api('get', 'products', ['per_page' => 100, 'page' => $pg], $pg > 1) ?? []; $todos = array_merge($todos, $r); if (count($r) < 100) { break; } }
$porNombre = []; foreach ($todos as $p) { $porNombre[$p['name']['es']] = $p; $porId[$p['id']] = $p; }
$mf = []; for ($pg = 1; $pg < 6; $pg++) { $r = $api('get', 'metafields/products', ['namespace' => 'pompei', 'per_page' => 200, 'page' => $pg], $pg > 1) ?? []; foreach ($r as $m) { $mf[$m['owner_id']][$m['key']] = $m; } if (count($r) < 200) { break; } }
$variante = function ($v) {
    $x = ['price' => $v['precio'], 'promotional_price' => $v['promo'], 'stock' => $v['stock'], 'sku' => $v['sku']];
    if ($v['op']) { $x['values'] = array_map(fn ($o) => ['es' => $o], $v['op']); }
    if ($v['dim']) { [$x['width'], $x['depth'], $x['height']] = array_map('strval', $v['dim']); }
    return $x;
};
$mapa = [];
$f = fn ($x) => $x === null || $x === '' ? null : round((float) $x, 2);
foreach ($J['G'] as $g) {
    $catIds = []; $padre = 0; foreach ($g['cats'] as $n) { $catIds[] = $padre = $cat($n, $padre); }
    $p = $porNombre[$g['nombre']] ?? null;
    $attrs = array_map(fn ($a) => ['es' => $a], $g['attrs']);
    if (! $p) {
        $p = $api('post', 'products', ['name' => ['es' => $g['nombre']], 'description' => ['es' => $g['desc']], 'categories' => $catIds, 'attributes' => $attrs, 'published' => true, 'variants' => array_map($variante, $g['vars'])]);
        echo "+ {$g['nombre']} → {$p['id']} (".count($p['variants'])." var)\n";
    } else {
        foreach ($p['variants'] as $o) {
            $cl = array_map(fn ($x) => $x['es'], $o['values']);
            foreach ($g['vars'] as $v) { if (($v['op'] ?? []) === $cl) {
                $d = [];
                if ($f($o['price']) !== $f($v['precio'])) { $d['price'] = $v['precio']; }
                if ($f($o['promotional_price']) !== $f($v['promo'])) { $d['promotional_price'] = $v['promo']; }
                if ($v['stock'] !== null && (int) $o['stock'] !== (int) $v['stock']) { $d['stock'] = $v['stock']; }
                if (($o['sku'] ?? null) !== $v['sku'] && $v['sku']) { $d['sku'] = $v['sku']; }
                if ($d) { $api('put', "products/{$p['id']}/variants/{$o['id']}", $d, true); echo "  ~ {$g['nombre']} ".json_encode($d)."\n"; }
            } }
        }
    }
    for ($i = count($p['images']); $i < count($g['fotos']); $i++) { $im = $api('post', "products/{$p['id']}/images", ['src' => $g['fotos'][$i], 'position' => $i + 1], true); if ($im) { $p['images'][] = $im; } }
    if ($g['attrs'] && count($p['images']) === count($g['fotos'])) {
        usort($p['images'], fn ($a, $b) => $a['position'] <=> $b['position']);
        foreach ($p['variants'] as $o) {
            $cl = array_map(fn ($x) => $x['es'], $o['values']);
            foreach ($g['vars'] as $v) { if ($v['op'] === $cl && $v['foto']) {
                $id = $p['images'][array_search($v['foto'], $g['fotos'], true)]['id'];
                if ((int) $o['image_id'] !== (int) $id) { $api('put', "products/{$p['id']}/variants/{$o['id']}", ['image_id' => $id], true); }
            } }
        }
    }
    foreach ($g['meta'] as $k => $val) {
        $prev = $mf[$p['id']][$k] ?? null; if ($prev && $prev['value'] === $val) { continue; }
        $prev ? $api('put', "metafields/{$prev['id']}", ['value' => $val], true) : $api('post', 'metafields', ['namespace' => 'pompei', 'key' => $k, 'value' => $val, 'owner_resource' => 'Product', 'owner_id' => $p['id'], 'description' => 'Ficha Pompei'], true);
    }
    foreach ($p['variants'] as $o) { $cl = array_map(fn ($x) => $x['es'], $o['values']); foreach ($g['vars'] as $v) { if (($v['op'] ?? []) === $cl) { $mapa[$o['id']] = ['p' => $p['id'], 'crm' => $v['crm']]; } } }
    echo "  ok {$g['nombre']} fotos ".count($p['images']).'/'.count($g['fotos'])."\n";
}
foreach ($J['ex'] as $x) {
    $o = collect($porId[$x['producto']]['variants'])->firstWhere('id', $x['variante']); $d = [];
    if ($f($o['price']) !== $f($x['precio'])) { $d['price'] = $x['precio']; }
    if ($f($o['promotional_price']) !== $f($x['promo'])) { $d['promotional_price'] = $x['promo']; }
    if ((int) $o['stock'] !== (int) $x['stock']) { $d['stock'] = $x['stock']; }
    if ($o['sku'] !== $x['sku']) { $d['sku'] = $x['sku']; }
    if ($d) { $api('put', "products/{$x['producto']}/variants/{$x['variante']}", $d, true); echo "  ~ ex {$x['sku']} ".json_encode($d)."\n"; }
    $mapa[$x['variante']] = ['p' => $x['producto'], 'crm' => $x['crm']];
}
file_put_contents($S.'mapa2.json', json_encode($mapa));
if (getenv('CARGA_BORRAR') === 'si') {
    foreach ($J['borrar'] as $id) { if (isset($porId[$id])) { $api('delete', "products/$id"); echo "- borrado $id {$porId[$id]['name']['es']}\n"; } }
}
echo "FIN\n";
