<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Evaluación de la voz (HC-F4-01; plan §4): respuestas del VHI-10 y remisiones.
 *
 * Las remisiones son un catálogo interno por tipo de examen, como las recomendaciones, y las que la profesional
 * marca en cada examen llevan su motivo. El motivo es contenido clínico: no sale en el certificado de la empresa
 * (decisión del 15 de diciembre de 2026). Puede faltar en un borrador; se exige al cerrar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vhi10_respuestas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examen_id')->constrained('examenes');
            $table->unsignedSmallInteger('item');
            $table->string('dominio', 20);
            $table->unsignedSmallInteger('puntaje');
            $table->timestampsTz();

            $table->unique(['examen_id', 'item']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE vhi10_respuestas
                ADD CONSTRAINT vhi10_respuestas_item_check CHECK (item BETWEEN 1 AND 10),
                ADD CONSTRAINT vhi10_respuestas_puntaje_check CHECK (puntaje BETWEEN 0 AND 4),
                ADD CONSTRAINT vhi10_respuestas_dominio_check CHECK (dominio IN ('funcional', 'fisico', 'emocional'))
            SQL);

        Schema::create('remisiones', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 50)->unique();
            $table->string('nombre', 150);
            $table->foreignId('tipo_examen_id')->constrained('tipos_examen');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true)->index();
            $table->timestampsTz();
        });

        Schema::create('examen_remisiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examen_id')->constrained('examenes');
            $table->foreignId('remision_id')->constrained('remisiones');
            $table->text('motivo')->nullable();
            $table->timestampsTz();

            $table->unique(['examen_id', 'remision_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examen_remisiones');
        Schema::dropIfExists('remisiones');
        Schema::dropIfExists('vhi10_respuestas');
    }
};
