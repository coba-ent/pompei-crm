<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 107 — Tabla pivote muchos a muchos Planificación <-> Venta (research.md Decisión 1): un
 * reparto agrupa varias ventas en un solo evento; una venta puede tener varias planificaciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planificacion_venta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('planificacion_id')->constrained('planificaciones')->cascadeOnDelete();
            $table->foreignId('venta_id')->constrained('ventas')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['planificacion_id', 'venta_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planificacion_venta');
    }
};
