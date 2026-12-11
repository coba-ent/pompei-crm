<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Responsables de las planificaciones (pedido de Pompei, 11/12/2026): una lista propia de personas
 * (Tommy, Tania, Juan I) en vez de los usuarios del sistema. Las cuentas son compartidas
 * (Pompei1/Pompei2) y el select mostraba mails. Se gestiona desde el mismo select del modal
 * (crear / renombrar / eliminar), igual que Transportista.
 *
 * Las planificaciones que ya tenían responsable se pasan según lo indicado por Pompei:
 * Pompei2 → Tommy, Pompei1 → Tania, Juan → Juan I. Cualquier otro usuario queda sin responsable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('responsables', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150)->unique();
            $table->timestamps();
        });

        $ahora = now();
        $ids = [];
        foreach (['Tommy', 'Tania', 'Juan I'] as $nombre) {
            $ids[$nombre] = DB::table('responsables')->insertGetId(['nombre' => $nombre, 'created_at' => $ahora, 'updated_at' => $ahora]);
        }

        // Mapa usuario → responsable, calculado antes de soltar la FK a `users`.
        $mapa = [];
        foreach (DB::table('users')->get(['id', 'name', 'email']) as $u) {
            $email = strtolower((string) $u->email);
            $destino = match (true) {
                $email === 'pompei2sanitarios@gmail.com' => 'Tommy',
                $email === 'pompei1sanitarios@gmail.com' => 'Tania',
                trim((string) $u->name) === 'Juan' => 'Juan I',
                default => null,
            };
            $mapa[$u->id] = $destino ? $ids[$destino] : null;
        }
        $actuales = DB::table('planificaciones')->whereNotNull('responsable_id')->pluck('responsable_id', 'id');

        Schema::table('planificaciones', function (Blueprint $table) {
            $table->dropForeign(['responsable_id']);
        });

        foreach ($actuales as $planId => $userId) {
            DB::table('planificaciones')->where('id', $planId)->update(['responsable_id' => $mapa[$userId] ?? null]);
        }

        Schema::table('planificaciones', function (Blueprint $table) {
            $table->foreign('responsable_id')->references('id')->on('responsables')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('planificaciones', function (Blueprint $table) {
            $table->dropForeign(['responsable_id']);
        });
        DB::table('planificaciones')->update(['responsable_id' => null]);
        Schema::table('planificaciones', function (Blueprint $table) {
            $table->foreign('responsable_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::dropIfExists('responsables');
    }
};
