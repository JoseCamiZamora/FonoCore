<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Empresas (plan §4 y §5 Módulo 1): se registran antes que sus trabajadores.
 * Solo cinco campos, sin actividad económica ni dígito de verificación (decisión del 10 dic 2026).
 * Nunca se borran: se desactivan (plan §4.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            $table->string('razon_social', 200);
            $table->string('nit', 20)->unique();
            $table->string('representante_legal', 150);
            $table->string('telefono', 30);
            $table->string('direccion', 200);
            $table->boolean('activo')->default(true);
            $table->timestampsTz();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE empresas ADD CONSTRAINT empresas_nit_solo_digitos CHECK (nit ~ '^[0-9]+$');
            CREATE INDEX empresas_razon_social_busqueda_idx ON empresas USING gin (f_unaccent(lower(razon_social)) gin_trgm_ops);
            CREATE INDEX empresas_nit_prefijo_idx ON empresas (nit varchar_pattern_ops);
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('empresas');
    }
};
