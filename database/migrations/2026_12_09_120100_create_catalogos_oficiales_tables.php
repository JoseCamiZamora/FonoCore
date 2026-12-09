<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogos oficiales (CIE-10, CIUO-08, EPS, ARL, AFP).
 * Se cargan con "php artisan catalogos:importar" y nunca se borran:
 * lo que sale de la fuente oficial queda inactivo (activo = false) para no romper historias pasadas.
 * fuente, version_fuente e importado_en dejan la trazabilidad de cada registro.
 */
return new class extends Migration
{
    /** @var array<string, bool> tabla => lleva NIT */
    private array $tablas = [
        'cie10' => false,
        'ciuo08' => false,
        'eps' => true,
        'arl' => true,
        'afp' => true,
    ];

    public function up(): void
    {
        foreach ($this->tablas as $tabla => $llevaNit) {
            Schema::create($tabla, function (Blueprint $table) use ($llevaNit) {
                $table->id();
                $table->string('codigo', 20)->unique();
                $table->string('nombre', 500);
                if ($llevaNit) {
                    $table->string('nit', 20)->nullable();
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
    }

    public function down(): void
    {
        foreach (array_keys($this->tablas) as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
