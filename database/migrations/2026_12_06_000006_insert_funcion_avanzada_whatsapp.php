<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Spec 117 — función avanzada "WhatsApp". Por migración (y no sólo por seeder) porque producción no
 * corre seeders. Idempotente: si la fila ya existe no pisa `activa`. Nace inactiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        $datos = [
            'nombre' => 'WhatsApp',
            'descripcion' => 'Enviar ventas y presupuestos por WhatsApp con la API oficial de Meta.',
            'icono' => 'fab fa-whatsapp',
            'disponible' => true,
            'ruta_configuracion' => null,
            'updated_at' => now(),
        ];

        if (DB::table('funciones_avanzadas')->where('clave', 'whatsapp')->exists()) {
            DB::table('funciones_avanzadas')->where('clave', 'whatsapp')->update($datos);

            return;
        }

        DB::table('funciones_avanzadas')->insert($datos + [
            'clave' => 'whatsapp',
            'orden' => ((int) DB::table('funciones_avanzadas')->max('orden')) + 1,
            'activa' => false,
            'created_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('funciones_avanzadas')->where('clave', 'whatsapp')->delete();
    }
};
