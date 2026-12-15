<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 124 (R2): la bandeja detecta novedades por el momento en que el CRM guardó o cambió el
 * registro, no por la fecha del mensaje en ML.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_mensajes', function (Blueprint $table) {
            $table->index('created_at');
        });

        Schema::table('ml_conversaciones', function (Blueprint $table) {
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::table('ml_mensajes', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });

        Schema::table('ml_conversaciones', function (Blueprint $table) {
            $table->dropIndex(['updated_at']);
        });
    }
};
