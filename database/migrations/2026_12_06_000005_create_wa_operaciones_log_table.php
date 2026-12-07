<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 117 — historial de diagnóstico de las llamadas a Meta. Nunca contiene credenciales. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_operaciones_log', function (Blueprint $table) {
            $table->id();
            $table->string('operacion', 100);
            $table->string('metodo', 10)->nullable();
            $table->string('endpoint', 255)->nullable();
            $table->string('sentido', 10)->nullable();
            $table->string('resultado', 20);
            $table->unsignedSmallInteger('codigo_http')->nullable();
            $table->unsignedInteger('duracion_ms')->nullable();
            $table->text('mensaje_error')->nullable();
            $table->text('payload_bloqueado')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_operaciones_log');
    }
};
