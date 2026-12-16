<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 128: datos comprobados que respaldan la respuesta encontrada para una pregunta. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_sugerencias', fn (Blueprint $t) => $t->json('fuentes')->nullable()->after('adjuntos'));
    }

    public function down(): void
    {
        Schema::table('ml_sugerencias', fn (Blueprint $t) => $t->dropColumn('fuentes'));
    }
};
