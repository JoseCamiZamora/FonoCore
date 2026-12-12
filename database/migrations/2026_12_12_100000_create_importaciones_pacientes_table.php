<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Importaciones de pacientes desde Excel (HC-F1-07). Una fila por archivo subido: la empresa elegida, quién lo
 * subió, el avance y el resultado (creados, actualizados, rechazados con su motivo).
 *
 * - El archivo se borra al terminar (trae datos personales): ruta_archivo queda en NULL.
 * - rechazos es jsonb: lista de {fila, documento, motivos[]} para mostrar y descargar el reporte.
 * - No se borran: son la traza de qué se cargó, cuándo y quién.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('importaciones_pacientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('usuario_id')->constrained('users');
            $table->string('nombre_archivo', 255);
            $table->string('ruta_archivo')->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->unsignedInteger('total_filas')->default(0);
            $table->unsignedInteger('procesadas')->default(0);
            $table->unsignedInteger('creados')->default(0);
            $table->unsignedInteger('actualizados')->default(0);
            $table->unsignedInteger('rechazados')->default(0);
            $table->jsonb('rechazos')->default(DB::raw("'[]'::jsonb"));
            $table->text('error')->nullable();
            $table->timestampTz('terminada_en')->nullable();
            $table->timestampsTz();

            $table->index(['usuario_id', 'created_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE importaciones_pacientes ADD CONSTRAINT importaciones_pacientes_estado_check
                CHECK (estado IN ('pendiente', 'procesando', 'terminada', 'fallida'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('importaciones_pacientes');
    }
};
