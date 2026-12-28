<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mercado Libre bloquea la mensajería de una venta con reclamo abierto o cancelada. Se guarda
     * el motivo (`conversation_status.substatus`) para avisarlo en la conversación en vez del
     * "falta de permisos" que devolvía el envío. dateTime y no timestamp: en MariaDB un timestamp
     * se pisa solo con cada update.
     */
    public function up(): void
    {
        Schema::table('ml_conversaciones', function (Blueprint $table) {
            $table->string('bloqueo_ml', 60)->nullable()->after('resuelta_mensaje_id');
            $table->dateTime('bloqueo_ml_revisado_en')->nullable()->after('bloqueo_ml');
        });
    }

    public function down(): void
    {
        Schema::table('ml_conversaciones', function (Blueprint $table) {
            $table->dropColumn(['bloqueo_ml', 'bloqueo_ml_revisado_en']);
        });
    }
};
