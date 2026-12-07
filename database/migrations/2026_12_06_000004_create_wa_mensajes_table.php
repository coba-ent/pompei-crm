<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 117 — todo mensaje enviado o recibido por el número del negocio. Base de WhatsApp de la
 * plataforma: el futuro módulo Seguimientos lee y escribe acá. Retención indefinida.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_mensajes', function (Blueprint $table) {
            $table->id();
            $table->string('direccion', 10);
            $table->string('wamid', 150)->nullable()->unique();
            $table->string('telefono', 20);
            $table->string('bsuid', 100)->nullable();
            $table->string('nombre_perfil', 150)->nullable();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('origen_tipo', 30)->nullable();
            $table->unsignedBigInteger('origen_id')->nullable();
            $table->string('origen_etiqueta', 150)->nullable();
            $table->string('uso', 40)->nullable();
            $table->foreignId('plantilla_id')->nullable()->constrained('wa_plantillas')->nullOnDelete();
            $table->string('tipo', 20);
            $table->text('cuerpo')->nullable();
            $table->string('archivo_nombre', 255)->nullable();
            $table->string('media_id', 100)->nullable();
            $table->string('media_mime', 100)->nullable();
            $table->string('responde_a_wamid', 150)->nullable();
            $table->boolean('es_prueba')->default(false);
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('estado', 12);
            $table->timestamp('enviado_en')->nullable();
            $table->timestamp('entregado_en')->nullable();
            $table->timestamp('leido_en')->nullable();
            $table->timestamp('fallido_en')->nullable();
            $table->timestamp('meta_timestamp')->nullable();
            $table->string('error_codigo', 20)->nullable();
            $table->string('error_mensaje', 500)->nullable();
            $table->string('categoria_facturacion', 30)->nullable();
            $table->boolean('facturable')->nullable();
            $table->timestamps();

            $table->index(['direccion', 'created_at']);
            $table->index('estado');
            $table->index('telefono');
            $table->index(['origen_tipo', 'origen_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_mensajes');
    }
};
