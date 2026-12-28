<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 134 — reclamos de Mercado Libre como entidad propia (data-model.md). Fechas `dateTime` en UTC: `timestamp`
 * en MariaDB se lleva un ON UPDATE implícito que pisa la fecha en cada update.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ml_reclamos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ml_claim_id')->unique();
            $table->string('tipo', 30);
            $table->string('etapa', 20)->nullable();
            $table->string('estado', 10)->index();
            $table->string('motivo_id', 20)->nullable();
            $table->string('motivo_texto', 255)->nullable();
            $table->string('recurso', 20)->nullable();
            $table->unsignedBigInteger('recurso_id_ml')->nullable()->index();
            $table->foreignId('ml_orden_id')->nullable()->constrained('ml_ordenes')->nullOnDelete();
            $table->foreignId('ml_conversacion_id')->nullable()->constrained('ml_conversaciones')->nullOnDelete();
            $table->string('comprador_ml_id', 30)->nullable();
            $table->string('responsable_accion', 20)->nullable();
            $table->dateTime('vence_en')->nullable();
            $table->string('titulo', 255)->nullable();
            $table->text('descripcion')->nullable();
            $table->string('problema', 255)->nullable();
            $table->json('acciones')->nullable();
            $table->string('accion_obligatoria', 50)->nullable();
            $table->dateTime('accion_obligatoria_vence_en')->nullable();
            $table->string('afecta_reputacion', 20)->nullable();
            $table->boolean('con_incentivo')->default(false);
            $table->string('devolucion_estado', 40)->nullable();
            $table->json('resolucion')->nullable();
            $table->boolean('espera_a_pompei')->default(false)->index();
            $table->dateTime('novedad_en')->nullable();
            $table->dateTime('abierto_en')->nullable();
            $table->dateTime('actualizado_ml_en')->nullable();
            $table->dateTime('cerrado_en')->nullable();
            $table->dateTime('sincronizado_en')->nullable();
            $table->timestamps();
        });

        Schema::create('ml_reclamo_mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ml_reclamo_id')->constrained('ml_reclamos')->cascadeOnDelete();
            $table->string('hash', 190)->unique();
            $table->string('remitente_rol', 20);
            $table->string('destinatario_rol', 20)->nullable();
            $table->text('texto')->nullable();
            $table->json('adjuntos')->nullable();
            $table->string('etapa', 20)->nullable();
            $table->string('estado', 30)->nullable();
            $table->string('moderacion', 20)->nullable();
            $table->dateTime('enviado_en')->nullable();
            $table->dateTime('leido_en')->nullable();
            $table->foreignId('enviado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ml_reclamo_mensajes');
        Schema::dropIfExists('ml_reclamos');
    }
};
