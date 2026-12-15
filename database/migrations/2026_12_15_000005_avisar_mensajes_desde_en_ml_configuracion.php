<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** La campanita avisa sólo los mensajes enviados desde que se activó: lo que ya había llegado no avisa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_configuracion', fn (Blueprint $t) => $t->dateTime('avisar_mensajes_desde')->nullable());

        DB::table('ml_configuracion')->update(['avisar_mensajes_desde' => now()]);
    }

    public function down(): void
    {
        Schema::table('ml_configuracion', fn (Blueprint $t) => $t->dropColumn('avisar_mensajes_desde'));
    }
};
