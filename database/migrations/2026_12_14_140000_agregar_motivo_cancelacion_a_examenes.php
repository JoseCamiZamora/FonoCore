<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motivo de un examen que se canceló sin tener una cita vigente (HC-F2-02). Si se canceló desde su cita, el
 * motivo está en la cita.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->string('motivo_cancelacion', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->dropColumn('motivo_cancelacion');
        });
    }
};
