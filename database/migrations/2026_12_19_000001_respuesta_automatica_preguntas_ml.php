<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 133: interruptor propio para que el bot responda solo las preguntas cuya respuesta encontró
 * (specs/133-respuesta-automatica-preguntas-ml/data-model.md). Nace apagado: el despliegue deja el bot
 * como estaba. No toca el interruptor de la 131. dateTime y no timestamp por el ON UPDATE implícito de
 * MariaDB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_bot_configuracion', function (Blueprint $table) {
            $table->boolean('preguntas_automaticas')->default(false);
            $table->foreignId('preguntas_automaticas_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('preguntas_automaticas_en')->nullable();
            $table->json('ultimo_informe')->nullable();
            $table->dateTime('ultimo_informe_en')->nullable();
        });

        Schema::table('ml_sugerencias', function (Blueprint $table) {
            $table->string('automatica', 20)->nullable();
            $table->dateTime('automatica_en')->nullable();
            $table->string('automatica_detalle')->nullable();
            $table->index(['automatica', 'automatica_en']);
        });
    }

    public function down(): void
    {
        Schema::table('ml_sugerencias', function (Blueprint $table) {
            $table->dropIndex(['automatica', 'automatica_en']);
            $table->dropColumn(['automatica', 'automatica_en', 'automatica_detalle']);
        });

        Schema::table('ml_bot_configuracion', function (Blueprint $table) {
            $table->dropConstrainedForeignId('preguntas_automaticas_por');
            $table->dropColumn(['preguntas_automaticas', 'preguntas_automaticas_en', 'ultimo_informe', 'ultimo_informe_en']);
        });
    }
};
