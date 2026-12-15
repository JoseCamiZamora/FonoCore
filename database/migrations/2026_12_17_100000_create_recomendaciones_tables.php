<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recomendaciones (HC-F3-04; plan §4): catálogo interno por tipo de examen, que edita el Super admin en
 * /admin/catalogos, y las que la profesional marca en cada examen. Salen en el certificado de la empresa (F5).
 * No son obligatorias para cerrar (decisión del 14 de diciembre de 2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recomendaciones', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 50)->unique();
            $table->string('nombre', 150);
            $table->foreignId('tipo_examen_id')->constrained('tipos_examen');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true)->index();
            $table->timestampsTz();
        });

        Schema::create('examen_recomendaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examen_id')->constrained('examenes');
            $table->foreignId('recomendacion_id')->constrained('recomendaciones');
            $table->timestampsTz();

            $table->unique(['examen_id', 'recomendacion_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examen_recomendaciones');
        Schema::dropIfExists('recomendaciones');
    }
};
