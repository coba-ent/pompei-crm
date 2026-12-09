<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 119 — el CRM deja de tener "Funciones Avanzadas": todo queda habilitado siempre.
 *
 * - El encendido del bot de Mercado Libre pasa a `ml_bot_configuracion.activo` (se copia su valor).
 * - Se informan por consola las funciones construidas que estaban apagadas (quedan habilitadas).
 * - Se borra el permiso `configuracion.funciones` (sus asignaciones caen por cascade).
 * - Se elimina la tabla `funciones_avanzadas`.
 */
return new class extends Migration
{
    private const CONSTRUIDAS = [
        ['facturacion_electronica', 1, 'Facturación electrónica', 'Emitir comprobantes electrónicos válidos ante ARCA directamente desde tus ventas.', 'fas fa-file-invoice-dollar', 'configuracion.arca.index'],
        ['mercadolibre', 2, 'Mercado Libre', 'Conectar tu cuenta de Mercado Libre para operar publicaciones, stock y ventas desde el CRM.', 'fas fa-store', 'configuracion.mercadolibre.index'],
        ['tiendanube', 3, 'Tiendanube', 'Sincronizar tu tienda online de Tiendanube con el catálogo y las ventas del CRM.', 'fas fa-shopping-bag', 'configuracion.tiendanube.index'],
        ['abonos', 5, 'Abonos', 'Generar ventas recurrentes automáticas para tus clientes con suscripciones.', 'fas fa-sync-alt', null],
        ['retenciones', 7, 'Retenciones', 'Habilitar la carga de retenciones sobre los cobros a tus clientes.', 'fas fa-receipt', null],
        ['depositos', 9, 'Depósitos', 'Administrar múltiples depósitos o almacenes para el control de stock.', 'fas fa-warehouse', 'configuracion.depositos.index'],
        ['whatsapp', 12, 'WhatsApp', 'Enviar ventas y presupuestos por WhatsApp con la API oficial de Meta.', 'fab fa-whatsapp', null],
    ];

    public function up(): void
    {
        $botActivo = false;

        if (Schema::hasTable('funciones_avanzadas')) {
            $botActivo = (bool) DB::table('funciones_avanzadas')->where('clave', 'mercadolibre_bot')->value('activa');

            $apagadas = DB::table('funciones_avanzadas')
                ->where('disponible', true)->where('activa', false)->pluck('nombre');
            if ($apagadas->isNotEmpty()) {
                echo '  Spec 119: estas funciones estaban apagadas y quedan habilitadas: '.$apagadas->implode(', ').PHP_EOL;
            }
        }

        if (Schema::hasTable('ml_bot_configuracion') && ! Schema::hasColumn('ml_bot_configuracion', 'activo')) {
            Schema::table('ml_bot_configuracion', function (Blueprint $table) {
                $table->boolean('activo')->default(false)->after('instrucciones_tono');
            });
            DB::table('ml_bot_configuracion')->update(['activo' => $botActivo]);
        }

        if (Schema::hasTable('permisos')) {
            DB::table('permisos')->where('codigo', 'configuracion.funciones')->delete();
        }

        Schema::dropIfExists('funciones_avanzadas');
    }

    public function down(): void
    {
        if (! Schema::hasTable('funciones_avanzadas')) {
            Schema::create('funciones_avanzadas', function (Blueprint $table) {
                $table->id();
                $table->string('clave', 50)->unique();
                $table->string('nombre', 100);
                $table->string('descripcion', 255);
                $table->string('icono', 50)->nullable();
                $table->unsignedSmallInteger('orden');
                $table->boolean('disponible')->default(false);
                $table->boolean('activa')->default(false);
                $table->string('ruta_configuracion', 150)->nullable();
                $table->foreignId('actualizada_por')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('actualizada_en')->nullable();
                $table->timestamps();

                $table->index('orden');
            });
        }

        $botActivo = Schema::hasColumn('ml_bot_configuracion', 'activo')
            && (bool) DB::table('ml_bot_configuracion')->value('activo');

        $filas = array_map(fn ($f) => [
            'clave' => $f[0], 'orden' => $f[1], 'nombre' => $f[2], 'descripcion' => $f[3], 'icono' => $f[4],
            'disponible' => true, 'activa' => true, 'ruta_configuracion' => $f[5],
            'created_at' => now(), 'updated_at' => now(),
        ], self::CONSTRUIDAS);
        $filas[] = [
            'clave' => 'mercadolibre_bot', 'orden' => 11, 'nombre' => 'Bot de Mercado Libre',
            'descripcion' => 'Generar sugerencias de respuesta con IA para los mensajes de Mercado Libre.',
            'icono' => 'fas fa-robot', 'disponible' => false, 'activa' => $botActivo,
            'ruta_configuracion' => 'configuracion.mercadolibre.bot',
            'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('funciones_avanzadas')->insertOrIgnore($filas);

        if (Schema::hasColumn('ml_bot_configuracion', 'activo')) {
            Schema::table('ml_bot_configuracion', function (Blueprint $table) {
                $table->dropColumn('activo');
            });
        }

        if (Schema::hasTable('permisos')) {
            DB::table('permisos')->insertOrIgnore([
                'codigo' => 'configuracion.funciones', 'descripcion' => 'Administrar Funciones Avanzadas',
                'modulo' => 'configuracion', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
};
