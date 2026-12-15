<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 126: pendientes del negocio nacidos de un mensaje (factura pedida, cambio, entrega, embalaje). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ml_gestiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ml_conversacion_id')->constrained('ml_conversaciones')->cascadeOnDelete();
            $table->foreignId('ml_sugerencia_id')->nullable()->constrained('ml_sugerencias')->nullOnDelete();
            $table->string('tipo', 20); // factura | cambio | entrega | embalaje
            $table->text('detalle');
            $table->string('estado', 12)->default('abierta'); // abierta | resuelta | descartada
            $table->foreignId('cerrada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cerrada_en')->nullable();
            $table->timestamps();

            $table->index('estado');
            $table->index(['ml_conversacion_id', 'tipo', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ml_gestiones');
    }
};
