<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 126: `ml_sugerencias` pasa a guardar una fila por decisión del bot sobre una tanda.
 * Las filas viejas (textos libres de la spec 033) se marcan como reemplazadas: no se
 * muestran ni se cuentan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_sugerencias', function (Blueprint $table) {
            $table->foreignId('ml_conversacion_id')->nullable()->after('id')->constrained('ml_conversaciones')->cascadeOnDelete();
            $table->string('modo', 20)->nullable()->after('estado');
            $table->string('caso', 40)->nullable()->after('modo');
            $table->text('motivo')->nullable()->after('caso');
            $table->string('aviso')->nullable()->after('motivo'); // explicación en palabras para la pantalla
            $table->decimal('confianza', 4, 3)->nullable()->after('aviso');
            $table->string('modelo', 80)->nullable()->after('confianza');
            $table->decimal('costo_usd', 10, 6)->default(0)->after('modelo');
            $table->boolean('deriva')->default(false)->after('costo_usd');
            $table->foreignId('pedida_por')->nullable()->after('deriva')->constrained('users')->nullOnDelete();
            $table->timestamp('reemplazada_en')->nullable();
            $table->timestamp('descartada_en')->nullable();
            $table->foreignId('descartada_por')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['ml_conversacion_id', 'created_at'], 'ml_sugerencias_conversacion_fecha');
            $table->index(['modo', 'created_at'], 'ml_sugerencias_modo_fecha');
        });

        DB::table('ml_sugerencias')->update([
            'ml_conversacion_id' => DB::raw('(select m.ml_conversacion_id from ml_mensajes m where m.id = ml_sugerencias.ml_mensaje_id)'),
            'reemplazada_en' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('ml_sugerencias', function (Blueprint $table) {
            $table->dropForeign(['ml_conversacion_id']);
            $table->dropForeign(['pedida_por']);
            $table->dropForeign(['descartada_por']);
            $table->dropIndex('ml_sugerencias_conversacion_fecha');
            $table->dropIndex('ml_sugerencias_modo_fecha');
            $table->dropColumn([
                'ml_conversacion_id', 'modo', 'caso', 'motivo', 'aviso', 'confianza', 'modelo', 'costo_usd', 'deriva',
                'pedida_por', 'reemplazada_en', 'descartada_en', 'descartada_por',
            ]);
        });
    }
};
