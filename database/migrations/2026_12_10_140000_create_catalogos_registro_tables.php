<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogos del registro de pacientes (HC-F1-01, plan §4.2; decisiones del 10 de diciembre de 2026).
 *
 * Oficiales (se cargan con "catalogos:importar", nunca se borran):
 * - tipos_documento, paises, sexos y grupos_etnicos: tablas de referencia de SISPRO.
 * - departamentos y municipios: DIVIPOLA del DANE.
 *
 * Internos (CatalogosBaseSeeder; los edita el Super admin): identidades_genero, estados_civiles,
 * niveles_educativos y tipos_examen.
 *
 * eps.es_del_sistema marca las opciones propias de FonoCore ("No recuerda"), que no vienen en el
 * listado oficial y que una importación nunca desactiva.
 */
return new class extends Migration
{
    private const OFICIALES = ['tipos_documento', 'paises', 'sexos', 'grupos_etnicos', 'departamentos', 'municipios'];

    private const INTERNOS = ['identidades_genero', 'estados_civiles', 'niveles_educativos', 'tipos_examen'];

    public function up(): void
    {
        foreach (self::OFICIALES as $tabla) {
            Schema::create($tabla, function (Blueprint $table) use ($tabla) {
                $table->id();
                $table->string('codigo', 20)->unique();
                $table->string('nombre', 500);
                if ($tabla === 'municipios') {
                    $table->foreignId('departamento_id')->constrained('departamentos');
                }
                $table->boolean('activo')->default(true)->index();
                $table->string('fuente')->nullable();
                $table->string('version_fuente', 100)->nullable();
                $table->timestampTz('importado_en')->nullable();
                $table->timestampsTz();
            });

            DB::unprepared(<<<SQL
                CREATE INDEX {$tabla}_codigo_prefijo_idx ON {$tabla} (codigo varchar_pattern_ops);
                CREATE INDEX {$tabla}_nombre_busqueda_idx ON {$tabla} USING gin (f_unaccent(lower(nombre)) gin_trgm_ops);
                SQL);
        }

        DB::statement("ALTER TABLE departamentos ADD CONSTRAINT departamentos_codigo_check CHECK (codigo ~ '^[0-9]{2}$')");
        DB::statement("ALTER TABLE municipios ADD CONSTRAINT municipios_codigo_check CHECK (codigo ~ '^[0-9]{5}$')");

        foreach (self::INTERNOS as $tabla) {
            Schema::create($tabla, function (Blueprint $table) use ($tabla) {
                $table->id();
                $table->string('codigo', 50)->unique();
                $table->string('nombre', 150);
                if ($tabla === 'tipos_examen') {
                    $table->string('especialidad', 100);
                }
                $table->unsignedSmallInteger('orden')->default(0);
                $table->boolean('activo')->default(true)->index();
                $table->timestampsTz();
            });
        }

        Schema::table('eps', function (Blueprint $table) {
            $table->boolean('es_del_sistema')->default(false)->after('codigos_movilidad');
        });
    }

    public function down(): void
    {
        Schema::table('eps', function (Blueprint $table) {
            $table->dropColumn('es_del_sistema');
        });

        foreach ([...array_reverse(self::INTERNOS), ...array_reverse(self::OFICIALES)] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
