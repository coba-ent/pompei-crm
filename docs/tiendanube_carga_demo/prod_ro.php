<?php
// SOLO LECTURA: transacción READ ONLY, nada más que SELECT.
require '/var/www/contagram/vendor/autoload.php';
$a = require '/var/www/contagram/bootstrap/app.php';
$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
DB::statement('START TRANSACTION READ ONLY');
$cx = DB::table('tn_conexion_rest')->select('store_id','deposito_id','lista_precio_id')->first();
$vin = DB::table('tn_variante_producto')->select('producto_id','tn_product_id','variant_id')->get();
$w = fn ($q) => $q->whereIn('p.id', $vin->pluck('producto_id'))->orWhere(function ($q) {
    foreach (['vanitory','lanin','venecia','avignon','genesis','maral','mini 40','mini40','FI-AMOB','FI AMOB','JPD','F.50','F.60','botiq','espejo','alacena','cajonera','placar'] as $t) $q->orWhere('p.nombre','like',"%$t%");
    $q->orWhere('p.codigo','like','% FI %');
});
$prod = DB::table('productos as p')->where($w)->select('p.id','p.nombre','p.codigo','p.precio_venta','p.activo')->get();
$ids = $prod->pluck('id');
$out = ['ahora'=>now()->toDateTimeString(),'cx'=>$cx,'vin'=>$vin,'prod'=>$prod,
 'precios'=>DB::table('precios_producto')->whereIn('producto_id',$ids)->select('producto_id','lista_precio_id','precio')->get(),
 'stock'=>DB::table('stocks')->whereIn('producto_id',$ids)->select('producto_id','deposito_id','cantidad')->get()];
DB::statement('ROLLBACK');
echo json_encode($out, JSON_UNESCAPED_UNICODE);
