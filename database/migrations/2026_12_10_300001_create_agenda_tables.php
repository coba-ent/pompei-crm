<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 123 — Agenda: horario de trabajo semanal en franjas y bloqueos (feriados, vísperas, días sin
 * trabajo). Con eso, una planificación nueva o movida no puede caer fuera del horario ni sobre un
 * bloqueo (DisponibilidadAgenda). Aditiva: no toca planificaciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agenda_franjas', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('dia_semana'); // 1 = lunes … 7 = domingo (ISO)
            $table->time('hora_desde');
            $table->time('hora_hasta');
            $table->timestamps();

            $table->index('dia_semana');
        });

        Schema::create('agenda_bloqueos', function (Blueprint $table) {
            $table->id();
            $table->date('fecha_desde');
            $table->date('fecha_hasta');
            $table->time('hora_desde')->nullable(); // ambas null = día entero
            $table->time('hora_hasta')->nullable();
            $table->string('motivo', 255);
            $table->enum('origen', ['manual', 'feriado_nacional'])->default('manual');
            $table->foreignId('creado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['fecha_desde', 'fecha_hasta']);
        });

        // Horario por defecto pedido el 10/12/2026: lunes a sábado de 08:00 a 13:30.
        $ahora = now();
        DB::table('agenda_franjas')->insert(array_map(fn (int $dia) => [
            'dia_semana' => $dia, 'hora_desde' => '08:00:00', 'hora_hasta' => '13:30:00',
            'created_at' => $ahora, 'updated_at' => $ahora,
        ], range(1, 6)));
    }

    public function down(): void
    {
        Schema::dropIfExists('agenda_bloqueos');
        Schema::dropIfExists('agenda_franjas');
    }
};
