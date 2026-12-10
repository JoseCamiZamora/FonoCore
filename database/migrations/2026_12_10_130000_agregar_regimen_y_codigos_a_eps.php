<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * EPS según el listado del Ministerio de Salud "EPS vigentes del régimen contributivo y subsidiado"
 * (decisión del 10 de diciembre de 2026: una fila por entidad).
 * - codigo: el primer código que publica el listado para la entidad.
 * - codigos_alternos: el código del otro régimen, si la EPS opera en ambos (p. ej. Nueva EPS: EPSS41).
 * - codigos_movilidad: códigos de movilidad entre regímenes.
 * FonoCore no genera PILA ni RIPS: estos códigos quedan como referencia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eps', function (Blueprint $table) {
            $table->string('regimen', 20)->nullable()->after('nit');
            $table->string('codigos_alternos', 100)->nullable()->after('regimen');
            $table->string('codigos_movilidad', 100)->nullable()->after('codigos_alternos');
        });

        DB::statement("ALTER TABLE eps ADD CONSTRAINT eps_regimen_check CHECK (regimen IN ('contributivo', 'subsidiado', 'ambos'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE eps DROP CONSTRAINT IF EXISTS eps_regimen_check');

        Schema::table('eps', function (Blueprint $table) {
            $table->dropColumn(['regimen', 'codigos_alternos', 'codigos_movilidad']);
        });
    }
};
