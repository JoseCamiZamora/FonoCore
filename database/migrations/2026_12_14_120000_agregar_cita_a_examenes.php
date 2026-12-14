<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cita de cada examen (HC-F2-01). La llave compuesta garantiza que la cita sea de la misma orden del examen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->foreignId('cita_id')->nullable()->index();
            $table->foreign(['cita_id', 'orden_id'])->references(['id', 'orden_id'])->on('citas');
        });
    }

    public function down(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->dropForeign(['cita_id', 'orden_id']);
            $table->dropColumn('cita_id');
        });
    }
};
