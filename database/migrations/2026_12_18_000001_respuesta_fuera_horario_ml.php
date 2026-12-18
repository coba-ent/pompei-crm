<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 131: respuesta automática fuera de horario para las preguntas de publicaciones
 * (specs/131-respuesta-fuera-horario-ml/data-model.md). dateTime y no timestamp: en MariaDB el
 * primer timestamp de la tabla toma ON UPDATE implícito y un update pisaría la fecha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_bot_configuracion', function (Blueprint $table) {
            $table->boolean('fuera_horario_activa')->default(false);
            $table->json('horario_atencion')->nullable();
            $table->unsignedSmallInteger('fuera_horario_espera_minutos')->default(10);
            $table->text('fuera_horario_texto')->nullable();
        });

        Schema::table('ml_sugerencias', function (Blueprint $table) {
            $table->string('fuera_horario', 20)->nullable();
            $table->dateTime('fuera_horario_en')->nullable();
            $table->string('fuera_horario_detalle')->nullable();
            $table->index(['fuera_horario', 'fuera_horario_en']);
        });

        Schema::table('ml_mensajes', function (Blueprint $table) {
            $table->boolean('automatica')->default(false);
        });

        // Sin usuario = la mandó el bot.
        Schema::table('ml_respuestas_enviadas', function (Blueprint $table) {
            $table->foreignId('usuario_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('ml_respuestas_enviadas', function (Blueprint $table) {
            $table->foreignId('usuario_id')->nullable(false)->change();
        });

        Schema::table('ml_mensajes', function (Blueprint $table) {
            $table->dropColumn('automatica');
        });

        Schema::table('ml_sugerencias', function (Blueprint $table) {
            $table->dropIndex(['fuera_horario', 'fuera_horario_en']);
            $table->dropColumn(['fuera_horario', 'fuera_horario_en', 'fuera_horario_detalle']);
        });

        Schema::table('ml_bot_configuracion', function (Blueprint $table) {
            $table->dropColumn(['fuera_horario_activa', 'horario_atencion', 'fuera_horario_espera_minutos', 'fuera_horario_texto']);
        });
    }
};
