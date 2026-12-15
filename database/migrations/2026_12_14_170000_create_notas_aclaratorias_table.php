<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Correcciones de una historia cerrada (HC-F3-01; CLAUDE.md, regla 1). No se editan ni se borran. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notas_aclaratorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examen_id')->constrained('examenes');
            $table->foreignId('usuario_id')->constrained('users');
            $table->string('motivo', 200);
            $table->text('texto');
            $table->timestampsTz();

            $table->index('examen_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notas_aclaratorias');
    }
};
