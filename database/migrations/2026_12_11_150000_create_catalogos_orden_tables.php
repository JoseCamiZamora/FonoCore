<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogos internos de la información laboral de la orden (HC-F1-05): turno, rango salarial y fuente de la
 * exposición a riesgo. SIMEON los pide, pero el análisis no trae sus valores; se cargan unos iniciales con
 * CatalogosBaseSeeder, la profesional los valida y el Super admin los ajusta en /admin (decisión del
 * 11 de diciembre de 2026).
 */
return new class extends Migration
{
    private const TABLAS = ['turnos', 'rangos_salariales', 'fuentes_exposicion'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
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
        foreach (array_reverse(self::TABLAS) as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
