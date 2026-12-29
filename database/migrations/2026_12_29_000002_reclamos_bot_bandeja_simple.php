<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 136 — reclamos que avanzan solos y bandeja simple (specs/136-reclamos-bot-bandeja-simple/data-model.md).
 * Todo lo automático nace apagado. Fechas `dateTime` y no `timestamp`: en MariaDB un timestamp se lleva un
 * ON UPDATE implícito que pisa la fecha en cada update.
 */
return new class extends Migration
{
    private const PERMISO = 'mensajeria.reclamos.resolver';

    public function up(): void
    {
        Schema::table('ml_ordenes', function (Blueprint $table) {
            $table->string('envio_logistica', 30)->nullable();
            $table->string('envio_provincia', 80)->nullable();
            $table->string('envio_localidad', 120)->nullable();
            $table->dateTime('envio_leido_en')->nullable();
        });

        Schema::table('ml_conversaciones', function (Blueprint $table) {
            $table->boolean('resuelta_por_bot')->default(false);
        });

        Schema::table('ml_reclamos', function (Blueprint $table) {
            $table->string('grupo', 20)->nullable();
            $table->string('primer_contacto_estado', 12)->nullable();
            $table->dateTime('primer_contacto_en')->nullable();
            $table->string('primer_contacto_motivo', 255)->nullable();
        });

        Schema::table('ml_reclamo_mensajes', function (Blueprint $table) {
            $table->boolean('del_bot')->default(false);
        });

        Schema::create('ml_reclamo_acciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ml_reclamo_id')->constrained('ml_reclamos')->cascadeOnDelete();
            $table->string('accion', 30);
            $table->json('detalle')->nullable();
            $table->string('resultado', 10);
            $table->string('error', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['ml_reclamo_id', 'created_at']);
        });

        Schema::table('ml_bot_configuracion', function (Blueprint $table) {
            $table->boolean('reclamos_primer_contacto')->default(false);
            $table->foreignId('reclamos_primer_contacto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reclamos_primer_contacto_en')->nullable();
            $table->json('reclamos_textos')->nullable();
        });

        // Lo tienen los administradores (pasan cualquier permiso); no se asigna a otros roles.
        DB::table('permisos')->updateOrInsert(['codigo' => self::PERMISO], [
            'descripcion' => 'Resolver reclamos de Mercado Libre: aceptar devoluciones, reembolsos y revisar devoluciones',
            'modulo' => 'mensajeria', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $id = DB::table('permisos')->where('codigo', self::PERMISO)->value('id');
        if ($id) {
            DB::table('permiso_rol')->where('permiso_id', $id)->delete();
            DB::table('permisos')->where('id', $id)->delete();
        }

        Schema::table('ml_bot_configuracion', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reclamos_primer_contacto_por');
            $table->dropColumn(['reclamos_primer_contacto', 'reclamos_primer_contacto_en', 'reclamos_textos']);
        });
        Schema::dropIfExists('ml_reclamo_acciones');
        Schema::table('ml_reclamo_mensajes', fn (Blueprint $t) => $t->dropColumn('del_bot'));
        Schema::table('ml_reclamos', fn (Blueprint $t) => $t->dropColumn(['grupo', 'primer_contacto_estado', 'primer_contacto_en', 'primer_contacto_motivo']));
        Schema::table('ml_conversaciones', fn (Blueprint $t) => $t->dropColumn('resuelta_por_bot'));
        Schema::table('ml_ordenes', fn (Blueprint $t) => $t->dropColumn(['envio_logistica', 'envio_provincia', 'envio_localidad', 'envio_leido_en']));
    }
};
