<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Versiones publicadas de las plantillas de examen (HC-F3-01; plan §3.4). Una versión publicada no cambia.
 * El SHA-256 es el del JSON del repositorio: jsonb reordena las claves y no sirve para comparar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plantillas_examen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tipo_examen_id')->constrained('tipos_examen');
            $table->unsignedSmallInteger('version');
            $table->jsonb('definicion');
            $table->char('sha256', 64);
            $table->boolean('es_borrador');
            $table->timestampTz('publicado_en');
            $table->timestampsTz();

            $table->unique(['tipo_examen_id', 'version']);
            $table->unique(['id', 'tipo_examen_id']); // destino de la llave compuesta de examenes
        });

        DB::statement(<<<'SQL'
            ALTER TABLE plantillas_examen
                ADD CONSTRAINT plantillas_examen_version_check CHECK (version >= 1),
                ADD CONSTRAINT plantillas_examen_sha256_check CHECK (sha256 ~ '^[0-9a-f]{64}$')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('plantillas_examen');
    }
};
