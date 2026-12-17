<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ARL y AFP también llevan opciones propias de FonoCore ("Régimen de excepción", HC-F4-02), como ya las tenía la EPS.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['arl', 'afp'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->boolean('es_del_sistema')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['arl', 'afp'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->dropColumn('es_del_sistema');
            });
        }
    }
};
