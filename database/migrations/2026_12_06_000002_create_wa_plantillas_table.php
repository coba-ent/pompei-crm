<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 117 — copia local de las plantillas de la cuenta de WhatsApp Business. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_plantillas', function (Blueprint $table) {
            $table->id();
            $table->string('meta_id', 50)->unique();
            $table->string('nombre', 191);
            $table->string('idioma', 10);
            $table->string('categoria', 20);
            $table->string('estado', 20);
            $table->string('formato_parametros', 12)->default('positional');
            $table->string('tipo_encabezado', 12)->nullable();
            $table->text('cuerpo')->nullable();
            $table->json('variables')->nullable();
            $table->string('motivo_rechazo', 255)->nullable();
            $table->string('sugerida_para', 40)->nullable();
            $table->timestamp('sincronizada_en')->nullable();
            $table->timestamps();

            $table->unique(['nombre', 'idioma']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_plantillas');
    }
};
