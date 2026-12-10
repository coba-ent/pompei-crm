<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 10/12/2026 (pedido del usuario): en Planificaciones, cancelar = eliminar. Las que ya estaban
 * "canceladas" se borran para que dejen de verse tachadas en el Calendario. Las filas de
 * `planificacion_venta` y `planificacion_trabajo` se van por cascade. Las ventas no se tocan.
 * Irreversible a propósito (el backup del deploy es la red).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('planificaciones')->where('estado', 'cancelada')->delete();
    }

    public function down(): void
    {
        // Nada que restaurar: las canceladas se eliminaron.
    }
};
