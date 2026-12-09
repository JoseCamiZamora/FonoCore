<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogos propios de la operación (no vienen de una fuente oficial):
 * tipos de evaluación y énfasis. Los carga CatalogosBaseSeeder y luego los edita el Super admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['tipos_evaluacion', 'enfasis'] as $tabla) {
            Schema::create($tabla, function (Blueprint $table) {
                $table->id();
                $table->string('codigo', 50)->unique();
                $table->string('nombre', 150);
                $table->unsignedSmallInteger('orden')->default(0);
                $table->boolean('activo')->default(true)->index();
                $table->timestampsTz();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('enfasis');
        Schema::dropIfExists('tipos_evaluacion');
    }
};
