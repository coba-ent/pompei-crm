<?php

use App\Models\Trabajo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 122 — cada Trabajo se vincula a un producto (único) y a un técnico, para tildarlo solo al
 * agendar desde una venta que tiene ese producto.
 *
 * Además vincula los 44 trabajos de Mauricio cargados en producción el 10/12/2026 desde sus productos
 * de servicio, con la misma regla de nombres (Trabajo::nombreDesdeProducto). Donde no hay esos
 * productos (local, tests) no vincula nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabajos', function (Blueprint $table) {
            $table->foreignId('producto_id')->nullable()->after('nombre')->unique()->constrained('productos')->nullOnDelete();
            $table->foreignId('tecnico_id')->nullable()->after('producto_id')->constrained('tecnicos')->nullOnDelete();
        });

        $tecnicos = DB::table('tecnicos')->where('nombre', 'Mauricio')->where('activo', true)->pluck('id');
        $tecnicoId = $tecnicos->count() === 1 ? $tecnicos->first() : null;

        $productos = DB::table('productos')->where('nombre', 'like', '%Mauricio%')->where('activo', true)
            ->orderBy('id')->get(['id', 'nombre']);

        foreach ($productos as $producto) {
            if (DB::table('trabajos')->where('producto_id', $producto->id)->exists()) {
                continue;
            }
            $nombre = mb_strtolower(Trabajo::nombreDesdeProducto($producto->nombre));
            $trabajo = DB::table('trabajos')->whereNull('producto_id')
                ->whereRaw('LOWER(nombre) = ?', [$nombre])->first(['id']);
            if ($trabajo) {
                DB::table('trabajos')->where('id', $trabajo->id)->update([
                    'producto_id' => $producto->id,
                    'tecnico_id' => $tecnicoId,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('trabajos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tecnico_id');
            // MySQL no deja borrar el índice único mientras lo usa la FK: primero la FK.
            $table->dropForeign(['producto_id']);
            $table->dropUnique(['producto_id']);
            $table->dropColumn('producto_id');
        });
    }
};
