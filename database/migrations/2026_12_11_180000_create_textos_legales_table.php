<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Textos legales versionados (HC-F1-06): consentimiento informado y autorización de datos.
 *
 * Los publica TextosLegalesSeeder desde resources/textos-legales/{tipo}/v{n}.md. Una versión publicada no
 * cambia (el modelo lo impide y el seeder compara el SHA-256 del contenido); un cambio es una versión nueva.
 * Cada consentimiento firmado apunta a la versión exacta que se mostró. No se borran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('textos_legales', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 30);
            $table->unsignedSmallInteger('version');
            $table->string('titulo', 200);
            $table->text('contenido');
            $table->char('sha256', 64);
            $table->boolean('es_borrador')->default(true);
            $table->timestampTz('publicado_en');
            $table->timestampsTz();

            $table->unique(['tipo', 'version']);
            $table->unique(['id', 'tipo']); // destino de la llave compuesta de consentimientos
        });

        DB::statement(<<<'SQL'
            ALTER TABLE textos_legales
                ADD CONSTRAINT textos_legales_tipo_check CHECK (tipo IN ('consentimiento_examen', 'autorizacion_datos')),
                ADD CONSTRAINT textos_legales_version_check CHECK (version >= 1),
                ADD CONSTRAINT textos_legales_sha256_check CHECK (sha256 ~ '^[0-9a-f]{64}$')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('textos_legales');
    }
};
