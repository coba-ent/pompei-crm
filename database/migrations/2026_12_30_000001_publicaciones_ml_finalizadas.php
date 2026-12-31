<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Publicaciones de Mercado Libre finalizadas (30/12/2026). Una publicación con status "closed" no vuelve:
 * ML no acepta más cambios de stock ni de precio. El vínculo se conserva (las órdenes viejas lo usan),
 * pero se marca para que el CRM deje de intentar y no la cuente como error en Monitoreo.
 * Las "inactive" NO se marcan: pueden volver a activarse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_publicacion_producto', function (Blueprint $table) {
            $table->dateTime('finalizada_en')->nullable()->after('precio_publicado_en');
        });

        // Las que ya venían fallando por estar finalizadas (eran 90 de 100 al 30/12/2026).
        DB::table('ml_publicacion_producto')
            ->where('stock_error', 'like', '%status:closed%')
            ->update([
                'finalizada_en' => DB::raw('COALESCE(stock_error_desde, stock_error_en, CURRENT_TIMESTAMP)'),
                'stock_pendiente' => false,
                'stock_error' => null,
                'stock_error_en' => null,
                'stock_intentos_fallidos' => 0,
                'stock_error_desde' => null,
                'stock_requiere_intervencion' => false,
            ]);
    }

    public function down(): void
    {
        Schema::table('ml_publicacion_producto', function (Blueprint $table) {
            $table->dropColumn('finalizada_en');
        });
    }
};
