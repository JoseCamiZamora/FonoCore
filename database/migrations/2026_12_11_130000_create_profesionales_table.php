<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Datos profesionales de quien firma la historia clínica (plan §4): separados de las credenciales
 * (users). Uno por usuario. La firma es una imagen en disco privado; las anteriores no se borran,
 * porque historias ya cerradas pudieron firmarse con ellas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profesionales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->unique()->constrained('users');
            $table->string('registro_profesional', 50);
            $table->string('especialidad', 100);
            $table->string('firma_ruta')->nullable();
            $table->char('firma_sha256', 64)->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profesionales');
    }
};
