<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Espacios que publica cada profesional para atender (HC-F2-01; plan §4). Las citas solo se ponen dentro de ellos.
 *
 * - Cada espacio se divide en bloques de duracion_minutos.
 * - Dos espacios de la misma profesional no se cruzan: lo impide la base (restricción de exclusión, que
 *   necesita la extensión btree_gist para combinar la igualdad con el rango de horas).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('disponibilidades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profesional_id')->constrained('profesionales');
            $table->timestampTz('inicio');
            $table->timestampTz('fin');
            $table->smallInteger('duracion_minutos');
            $table->timestampsTz();

            $table->index(['profesional_id', 'inicio']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE disponibilidades
                ADD CONSTRAINT disponibilidades_horas_check CHECK (fin > inicio),
                ADD CONSTRAINT disponibilidades_duracion_check CHECK (duracion_minutos > 0),
                ADD CONSTRAINT disponibilidades_sin_cruces EXCLUDE USING gist (
                    profesional_id WITH =, tstzrange(inicio, fin) WITH &&
                )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('disponibilidades');
    }
};
