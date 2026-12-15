<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audiómetros con su calibración (HC-F3-03; plan §4). Se desactivan, nunca se borran. El examen guarda con cuál se
 * hizo; si la calibración estaba vencida se avisa, se deja seguir y queda anotado en la historia (decisión del 14 de
 * diciembre de 2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100);
            $table->string('serie', 60)->unique();
            $table->date('calibrado_en');
            $table->date('vence_en');
            $table->boolean('activo')->default(true);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE equipos ADD CONSTRAINT equipos_vence_despues_check CHECK (vence_en > calibrado_en)');

        Schema::table('examenes', function (Blueprint $table) {
            $table->foreignId('equipo_id')->nullable()->constrained('equipos');
        });
    }

    public function down(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('equipo_id');
        });

        Schema::dropIfExists('equipos');
    }
};
