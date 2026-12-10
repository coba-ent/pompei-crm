<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 120 — Planificaciones con rango de fechas/horario y trabajos a realizar.
 *
 * Aditiva sobre datos productivos: `fecha` y `hora` NO se renombran (pasan a significar "desde",
 * research D1). Se agregan `fecha_hasta` (backfill = fecha) y `hora_hasta`. "Todo el día" no es
 * columna: es `hora IS NULL` (research D2). Catálogo `trabajos` + pivote, con los dos ejemplos que
 * pidió el negocio (FR-007).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planificaciones', function (Blueprint $table) {
            $table->date('fecha_hasta')->nullable()->after('fecha');
            $table->time('hora_hasta')->nullable()->after('hora');
        });

        DB::table('planificaciones')->update(['fecha_hasta' => DB::raw('fecha')]);

        Schema::table('planificaciones', function (Blueprint $table) {
            $table->date('fecha_hasta')->nullable(false)->change();
            $table->index(['fecha', 'fecha_hasta']);
        });

        Schema::create('trabajos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 255)->unique();
            $table->timestamps();
        });

        Schema::create('planificacion_trabajo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('planificacion_id')->constrained('planificaciones')->cascadeOnDelete();
            $table->foreignId('trabajo_id')->constrained('trabajos')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['planificacion_id', 'trabajo_id']);
        });

        $ahora = now();
        DB::table('trabajos')->insert([
            ['nombre' => 'Colocación de vanitory', 'created_at' => $ahora, 'updated_at' => $ahora],
            ['nombre' => 'Cambio de filtro', 'created_at' => $ahora, 'updated_at' => $ahora],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('planificacion_trabajo');
        Schema::dropIfExists('trabajos');

        Schema::table('planificaciones', function (Blueprint $table) {
            $table->dropIndex(['fecha', 'fecha_hasta']);
        });
        Schema::table('planificaciones', function (Blueprint $table) {
            $table->dropColumn(['fecha_hasta', 'hora_hasta']);
        });
    }
};
