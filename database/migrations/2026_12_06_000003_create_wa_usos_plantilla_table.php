<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 117 — plantilla asignada a cada uso del CRM (envío de venta, de presupuesto, …). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_usos_plantilla', function (Blueprint $table) {
            $table->id();
            $table->string('uso', 40)->unique();
            $table->foreignId('plantilla_id')->nullable()->constrained('wa_plantillas')->nullOnDelete();
            $table->json('mapa_variables')->nullable();
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_usos_plantilla');
    }
};
