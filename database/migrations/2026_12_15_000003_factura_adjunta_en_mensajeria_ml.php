<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 127: factura adjunta en la sugerencia y adjuntos visibles en el chat. */
return new class extends Migration
{
    private const INDICE = 'ml_respuestas_enviadas_una_exitosa_por_mensaje';

    public function up(): void
    {
        Schema::table('ml_mensajes', fn (Blueprint $t) => $t->json('adjuntos')->nullable()->after('texto'));

        Schema::table('ml_sugerencias', function (Blueprint $t) {
            $t->string('origen', 20)->default('mensaje')->after('ml_mensaje_id');
            $t->json('adjuntos')->nullable()->after('texto_sugerido');
        });

        Schema::table('ml_respuestas_enviadas', function (Blueprint $t) {
            $t->boolean('posterior')->default(false)->after('sugerencia_editada');
            $t->json('adjuntos')->nullable()->after('texto_enviado');
        });

        // Mandar la factura después de haber contestado es un segundo mensaje legítimo: no cuenta
        // para "una sola respuesta exitosa por mensaje del comprador" (research R7).
        $this->rehacerUnica("CASE WHEN resultado = 'exito' AND posterior = 0 THEN ml_mensaje_id ELSE NULL END");
    }

    public function down(): void
    {
        // El índice viejo no admite dos respuestas exitosas al mismo mensaje.
        \Illuminate\Support\Facades\DB::table('ml_respuestas_enviadas')->where('posterior', true)->delete();

        $this->rehacerUnica("CASE WHEN resultado = 'exito' THEN ml_mensaje_id ELSE NULL END");

        Schema::table('ml_respuestas_enviadas', fn (Blueprint $t) => $t->dropColumn(['posterior', 'adjuntos']));
        Schema::table('ml_sugerencias', fn (Blueprint $t) => $t->dropColumn(['origen', 'adjuntos']));
        Schema::table('ml_mensajes', fn (Blueprint $t) => $t->dropColumn('adjuntos'));
    }

    private function rehacerUnica(string $expresion): void
    {
        Schema::table('ml_respuestas_enviadas', fn (Blueprint $t) => $t->dropUnique(self::INDICE));
        Schema::table('ml_respuestas_enviadas', fn (Blueprint $t) => $t->dropColumn('ml_mensaje_id_si_exito'));
        Schema::table('ml_respuestas_enviadas', function (Blueprint $t) use ($expresion) {
            $t->unsignedBigInteger('ml_mensaje_id_si_exito')->storedAs($expresion)->nullable()->after('resultado');
            $t->unique('ml_mensaje_id_si_exito', self::INDICE);
        });
    }
};
