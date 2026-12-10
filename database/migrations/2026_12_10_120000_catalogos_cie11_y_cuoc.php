<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogos oficiales vigentes (decisiones del 10 de diciembre de 2026):
 *
 * - CIE-11 (Res. 1442 de 2024, modificada por la Res. 1657 de 2025). Mientras dure la transición
 *   cada diagnóstico se codifica en CIE-11 y en CIE-10 (codificación dual), por eso cie10 se conserva.
 *   La licencia de la OMS exige conservar código, título y URI de cada entidad: de ahí la columna uri.
 * - CUOC (Decreto 654 de 2021) reemplaza a la CIUO-08 A.C. para la ocupación del trabajador.
 *   cuoc guarda las ocupaciones (5 dígitos) y cuoc_denominaciones los nombres con que se buscan.
 *   La tabla ciuo08 solo tenía datos de ejemplo y ninguna tabla dependía de ella.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cie11', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nombre', 500);
            $table->string('uri', 200)->unique();
            $table->string('capitulo', 2);
            $table->boolean('es_hoja');
            $table->boolean('es_residual');
            $this->columnasComunes($table);
        });

        Schema::create('cuoc', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nombre', 500);
            $this->columnasComunes($table);
        });

        Schema::create('cuoc_denominaciones', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nombre', 500);
            $table->foreignId('cuoc_id')->constrained('cuoc');
            $this->columnasComunes($table);
        });

        foreach (['cie11', 'cuoc', 'cuoc_denominaciones'] as $tabla) {
            DB::unprepared(<<<SQL
                CREATE INDEX {$tabla}_codigo_prefijo_idx ON {$tabla} (codigo varchar_pattern_ops);
                CREATE INDEX {$tabla}_nombre_busqueda_idx ON {$tabla} USING gin (f_unaccent(lower(nombre)) gin_trgm_ops);
                SQL);
        }

        DB::statement("ALTER TABLE cie11 ADD CONSTRAINT cie11_capitulo_check CHECK (capitulo ~ '^[0-9]{2}$')");

        Schema::dropIfExists('ciuo08');
    }

    public function down(): void
    {
        Schema::dropIfExists('cuoc_denominaciones');
        Schema::dropIfExists('cuoc');
        Schema::dropIfExists('cie11');

        Schema::create('ciuo08', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nombre', 500);
            $this->columnasComunes($table);
        });

        DB::unprepared(<<<'SQL'
            CREATE INDEX ciuo08_codigo_prefijo_idx ON ciuo08 (codigo varchar_pattern_ops);
            CREATE INDEX ciuo08_nombre_busqueda_idx ON ciuo08 USING gin (f_unaccent(lower(nombre)) gin_trgm_ops);
            SQL);
    }

    /** Activo y trazabilidad de la fuente oficial, como en los demás catálogos oficiales. */
    private function columnasComunes(Blueprint $table): void
    {
        $table->boolean('activo')->default(true)->index();
        $table->string('fuente')->nullable();
        $table->string('version_fuente', 100)->nullable();
        $table->timestampTz('importado_en')->nullable();
        $table->timestampsTz();
    }
};
