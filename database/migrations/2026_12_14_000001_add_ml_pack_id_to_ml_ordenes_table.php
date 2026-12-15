<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 124 (R5): número de pack de ML en la orden, para encontrar todas las órdenes de un carrito a
 * partir del `pack_id` de un mensaje post-venta. Se rellena desde `payload.pack_id` de lo ya guardado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_ordenes', function (Blueprint $table) {
            $table->string('ml_pack_id', 40)->nullable()->after('ml_order_id')->index();
        });

        DB::table('ml_ordenes')->select(['id', 'payload'])->orderBy('id')->chunkById(500, function ($ordenes) {
            foreach ($ordenes as $orden) {
                $payload = json_decode((string) $orden->payload, true);
                $packId = is_array($payload) ? ($payload['pack_id'] ?? null) : null;

                if ($packId) {
                    DB::table('ml_ordenes')->where('id', $orden->id)->update(['ml_pack_id' => (string) $packId]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('ml_ordenes', function (Blueprint $table) {
            $table->dropIndex(['ml_pack_id']);
            $table->dropColumn('ml_pack_id');
        });
    }
};
