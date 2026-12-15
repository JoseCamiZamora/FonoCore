<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Diagnósticos del examen (HC-F3-04; plan §4 y CLAUDE.md §4): CIE-11 y, durante la transición, CIE-10, con tipo,
 * origen y observaciones. La posición 1 es el principal.
 *
 * equivalencias_cie: pares CIE-10 → CIE-11 propios de FonoCore (decisión del 14 de diciembre de 2026). No vienen
 * de las tablas de equivalencia de la OMS (requieren un acuerdo aparte): se aprenden de lo que elige la profesional
 * al cerrar, o los registra el Super admin. Al elegir una CIE-10 se propone su CIE-11.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diagnosticos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examen_id')->constrained('examenes');
            $table->unsignedSmallInteger('posicion');
            $table->foreignId('cie11_id')->nullable()->constrained('cie11');
            $table->foreignId('cie10_id')->nullable()->constrained('cie10');
            $table->string('tipo', 30)->nullable();
            $table->string('origen', 30)->nullable();
            $table->text('observaciones')->nullable();
            $table->timestampsTz();

            $table->unique(['examen_id', 'posicion']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE diagnosticos
                ADD CONSTRAINT diagnosticos_posicion_check CHECK (posicion >= 1),
                ADD CONSTRAINT diagnosticos_tipo_check CHECK (tipo IN ('impresion_diagnostica', 'confirmado_nuevo', 'confirmado_repetido')),
                ADD CONSTRAINT diagnosticos_origen_check CHECK (origen IN ('comun', 'laboral', 'accidente_trabajo', 'accidente_comun', 'no_aplica'))
            SQL);

        Schema::create('equivalencias_cie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cie10_id')->unique()->constrained('cie10');
            $table->foreignId('cie11_id')->constrained('cie11');
            $table->string('origen', 20);
            $table->foreignId('usuario_id')->nullable()->constrained('users');
            $table->boolean('activo')->default(true);
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE equivalencias_cie ADD CONSTRAINT equivalencias_cie_origen_check CHECK (origen IN ('aprendida', 'administrador'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('equivalencias_cie');
        Schema::dropIfExists('diagnosticos');
    }
};
