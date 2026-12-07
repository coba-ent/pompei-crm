<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 117 — configuración de la integración con WhatsApp (fila única). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_configuracion', function (Blueprint $table) {
            $table->id();
            $table->string('phone_number_id', 50)->nullable();
            $table->string('waba_id', 50)->nullable();
            $table->string('app_id', 50)->nullable();
            $table->text('app_secret')->nullable();
            $table->text('access_token')->nullable();
            $table->string('version_api', 10);
            $table->text('verify_token');
            $table->string('estado', 20)->default('no_configurada');
            $table->text('ultimo_error')->nullable();
            $table->string('numero_visible', 30)->nullable();
            $table->string('nombre_visible', 150)->nullable();
            $table->string('estado_nombre', 30)->nullable();
            $table->string('estado_numero', 30)->nullable();
            $table->string('calidad', 20)->nullable();
            $table->string('limite_mensajeria', 30)->nullable();
            $table->timestamp('verificada_en')->nullable();
            $table->timestamp('ultimo_webhook_en')->nullable();
            $table->timestamp('plantillas_sincronizadas_en')->nullable();
            $table->foreignId('actualizada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_configuracion');
    }
};
