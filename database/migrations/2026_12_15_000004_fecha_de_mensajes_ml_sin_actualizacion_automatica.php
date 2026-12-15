<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MariaDB/MySQL le pone solo "ON UPDATE CURRENT_TIMESTAMP" al primer TIMESTAMP obligatorio sin valor
 * por defecto: cualquier cambio en la fila pisaba la fecha de envío. Pasó el 15/12/2026 al completar
 * los adjuntos de mensajes ya guardados. SQLite (los tests) no lo hace.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (['ml_mensajes', 'ml_respuestas_enviadas'] as $tabla) {
            DB::statement("ALTER TABLE {$tabla} MODIFY enviado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
        }
    }

    public function down(): void
    {
        // Volver atrás sería volver a perder las fechas.
    }
};
