<?php
$c = App\Models\Integraciones\TiendanubeConexionRest::actual(); if ((int) $c->store_id !== 8033097) { throw new RuntimeException('no demo'); }
$b = "https://api.tiendanube.com/v1/{$c->store_id}"; $H = Illuminate\Support\Facades\Http::withHeaders(['Authentication' => 'bearer '.$c->access_token, 'User-Agent' => 'pompei local'])->timeout(90);
$t = []; for ($i = 1; $i < 5; $i++) { $r = $H->get("$b/products", ['per_page' => 100, 'page' => $i])->json(); if (! array_is_list($r)) break; $t = array_merge($t, $r); if (count($r) < 100) break; }
$mf = []; for ($i = 1; $i < 6; $i++) { $r = $H->get("$b/metafields/products", ['namespace' => 'pompei', 'per_page' => 200, 'page' => $i])->json(); if (! array_is_list($r)) break; $mf = array_merge($mf, $r); if (count($r) < 200) break; }
file_put_contents(getenv('CARGA_DIR').'/demo.json', json_encode(['p' => $t, 'c' => $H->get("$b/categories", ['per_page' => 200])->json(), 'mf' => $mf])); echo count($t);
