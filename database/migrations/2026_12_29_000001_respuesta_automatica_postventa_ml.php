<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 135: interruptor general de post-venta automática y los casos prendidos
 * (specs/135-respuesta-automatica-postventa-ml/data-model.md). Nace todo apagado. Las sugerencias
 * reutilizan las columnas automatica* de la spec 133. dateTime y no timestamp por el ON UPDATE implícito
 * de MariaDB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_bot_configuracion', function (Blueprint $table) {
            $table->boolean('postventa_automatica')->default(false);
            $table->foreignId('postventa_automatica_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('postventa_automatica_en')->nullable();
            $table->json('postventa_casos')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ml_bot_configuracion', function (Blueprint $table) {
            $table->dropConstrainedForeignId('postventa_automatica_por');
            $table->dropColumn(['postventa_automatica', 'postventa_automatica_en', 'postventa_casos']);
        });
    }
};
