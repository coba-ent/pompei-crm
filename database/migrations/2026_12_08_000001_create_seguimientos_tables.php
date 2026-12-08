<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 118 — Seguimientos por WhatsApp: motor de envíos programados (seguimiento de presupuestos y
 * recordatorio de recambio). Ver specs/118-seguimientos-whatsapp/data-model.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seguimientos_configuracion', function (Blueprint $table) {
            $table->id();
            $table->boolean('regla_activa')->default(false);
            $table->unsignedTinyInteger('regla_dias')->default(7);
            $table->decimal('regla_importe_minimo', 14, 2)->nullable();
            $table->dateTime('regla_activada_en')->nullable();
            $table->time('ventana_desde')->default('09:00:00');
            $table->time('ventana_hasta')->default('20:00:00');
            $table->json('ventana_dias')->nullable();
            $table->unsignedSmallInteger('tope_diario')->default(100);
            $table->foreignId('actualizada_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('seguimientos_configuracion')->insert([
            'ventana_dias' => json_encode([1, 2, 3, 4, 5, 6]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('productos_recambio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->unique()->constrained('productos')->cascadeOnDelete();
            $table->unsignedTinyInteger('intervalo_meses');
            // Cómo se nombra en el mensaje ("el cartucho del purificador"): los nombres de producto
            // importados arrastran códigos y marcas ("… DERVICH 29333 H20 Natura-CAG-10").
            $table->string('nombre_mensaje', 80)->nullable();
            $table->boolean('activo')->default(true);
            $table->dateTime('desde');
            $table->dateTime('historicas_incluidas_en')->nullable();
            $table->foreignId('creado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('recambio_clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_recambio_id')->constrained('productos_recambio')->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->string('origen', 10);
            $table->date('ultima_compra_en')->nullable();
            $table->foreignId('ultima_venta_id')->nullable()->constrained('ventas')->nullOnDelete();
            $table->date('proxima_fecha')->nullable();
            $table->string('telefono', 20)->nullable();
            $table->boolean('excluido')->default(false);
            $table->dateTime('excluido_en')->nullable();
            $table->boolean('vencido_pendiente')->default(false);
            $table->timestamps();
            $table->unique(['producto_recambio_id', 'cliente_id']);
        });

        Schema::create('seguimientos', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 20);
            $table->string('estado', 20);
            $table->string('origen', 20);
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('presupuesto_id')->nullable()->constrained('presupuestos')->nullOnDelete();
            $table->foreignId('producto_recambio_id')->nullable()->constrained('productos_recambio')->nullOnDelete();
            $table->foreignId('venta_id')->nullable()->constrained('ventas')->nullOnDelete();
            $table->string('telefono', 20)->nullable();
            $table->string('nombre_saludo', 60)->nullable();
            $table->dateTime('programado_para');
            $table->string('clave_programado', 80)->nullable()->unique();
            $table->dateTime('reclamado_en')->nullable();
            // Sale por el comando (cuenta para el tope diario) o por "Enviar ahora" (no cuenta).
            $table->boolean('envio_automatico')->nullable();
            $table->dateTime('enviado_en')->nullable();
            $table->foreignId('wa_mensaje_id')->nullable()->constrained('wa_mensajes')->nullOnDelete();
            $table->string('motivo', 40)->nullable();
            $table->string('motivo_detalle', 500)->nullable();
            $table->foreignId('reintento_de_id')->nullable()->constrained('seguimientos')->nullOnDelete();
            $table->foreignId('respuesta_mensaje_id')->nullable()->constrained('wa_mensajes')->nullOnDelete();
            $table->dateTime('respondido_en')->nullable();
            $table->foreignId('creado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actualizado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['estado', 'programado_para']);
            $table->index(['presupuesto_id', 'estado']);
            $table->index(['producto_recambio_id', 'cliente_id', 'estado']);
            $table->index(['telefono', 'enviado_en']);
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->boolean('no_enviar_seguimientos')->default(false);
            $table->dateTime('no_enviar_seguimientos_en')->nullable();
            $table->string('no_enviar_seguimientos_motivo', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->dropColumn(['no_enviar_seguimientos', 'no_enviar_seguimientos_en', 'no_enviar_seguimientos_motivo']);
        });
        Schema::dropIfExists('seguimientos');
        Schema::dropIfExists('recambio_clientes');
        Schema::dropIfExists('productos_recambio');
        Schema::dropIfExists('seguimientos_configuracion');
    }
};
