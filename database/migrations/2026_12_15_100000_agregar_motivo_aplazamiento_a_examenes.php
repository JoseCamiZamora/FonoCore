<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Por qué se sacó un examen de su cita para hacerlo otro día, cuando la cita siguió con los demás exámenes
 * (SacarExamenDeCita). Si se aplazó la cita completa, el motivo está en la cita.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->string('motivo_aplazamiento', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->dropColumn('motivo_aplazamiento');
        });
    }
};
