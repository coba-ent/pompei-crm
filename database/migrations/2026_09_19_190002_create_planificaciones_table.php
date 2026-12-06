<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 107 — Planificaciones: evento de trabajo agendado (instalación/envío/otro) sobre una o
 * varias Ventas. NO es documento fiscal ni contable: no mueve stock, tesorería ni comprobantes
 * fiscales (FR-011, principio rector del módulo). Por eso, sin soft delete (research.md Decisión 3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planificaciones', function (Blueprint $table) {
            $table->id();
            $table->enum('tipo', ['instalacion', 'envio', 'otro']);
            $table->date('fecha');
            $table->time('hora')->nullable();
            $table->enum('estado', ['pendiente', 'realizada', 'cancelada'])->default('pendiente');
            $table->string('direccion', 255)->nullable();
            $table->text('notas')->nullable();
            $table->foreignId('tecnico_id')->nullable()->constrained('tecnicos')->nullOnDelete();
            $table->foreignId('transportista_id')->nullable()->constrained('transportistas')->nullOnDelete();
            $table->foreignId('responsable_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('creado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('fecha');
            $table->index('estado');
            $table->index('tipo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planificaciones');
    }
};
