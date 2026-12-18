<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 132: modo automático general del bot (specs/132-modo-automatico-bot-ml/data-model.md).
 * El modo es `activo` (encendido) + `automatico`; nace en false, así el despliegue deja el bot como
 * estaba. La respuesta fuera de horario (131) pierde su interruptor propio. dateTime y no timestamp
 * por el ON UPDATE implícito de MariaDB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_bot_configuracion', function (Blueprint $table) {
            $table->boolean('automatico')->default(false);
            $table->json('ultimo_informe')->nullable();
            $table->dateTime('ultimo_informe_en')->nullable();
        });

        Schema::table('ml_bot_configuracion', function (Blueprint $table) {
            $table->dropColumn('fuera_horario_activa');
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
            $table->boolean('fuera_horario_activa')->default(false);
        });

        Schema::table('ml_bot_configuracion', function (Blueprint $table) {
            $table->dropColumn(['automatico', 'ultimo_informe', 'ultimo_informe_en']);
        });
    }
};
