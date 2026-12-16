<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Spec 130: una persona marca la conversación como resuelta sin contestarla. */
    public function up(): void
    {
        Schema::table('ml_conversaciones', function (Blueprint $table) {
            $table->dateTime('resuelta_en')->nullable()->after('estado');
            $table->foreignId('resuelta_por')->nullable()->after('resuelta_en')->constrained('users')->nullOnDelete();
            // Último mensaje a la vista al resolver: con uno posterior, la resolución ya no vale.
            $table->foreignId('resuelta_mensaje_id')->nullable()->after('resuelta_por')->constrained('ml_mensajes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ml_conversaciones', function (Blueprint $table) {
            $table->dropForeign(['resuelta_por']);
            $table->dropForeign(['resuelta_mensaje_id']);
            $table->dropColumn(['resuelta_en', 'resuelta_por', 'resuelta_mensaje_id']);
        });
    }
};
