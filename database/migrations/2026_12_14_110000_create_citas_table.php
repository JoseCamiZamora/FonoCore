<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Citas (HC-F2-01; plan §4). Una cita atiende uno o varios exámenes de una misma orden.
 *
 * - Guarda inicio y fin (no la duración): con los dos, la base impide que una profesional tenga dos citas
 *   programadas a la misma hora, aunque dos personas agenden a la vez. Una cancelada libera su hora.
 * - Las citas no se borran: se cancelan, con su motivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('citas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_id')->constrained('ordenes');
            $table->foreignId('profesional_id')->constrained('profesionales');
            $table->timestampTz('inicio');
            $table->timestampTz('fin');
            $table->string('estado', 20)->default('programada');
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'orden_id']);
            $table->index(['profesional_id', 'inicio']);
            $table->index('orden_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE citas
                ADD CONSTRAINT citas_horas_check CHECK (fin > inicio),
                ADD CONSTRAINT citas_estado_check CHECK (estado IN ('programada', 'cancelada')),
                ADD CONSTRAINT citas_motivo_check CHECK ((estado = 'cancelada') = (motivo_cancelacion IS NOT NULL)),
                ADD CONSTRAINT citas_sin_cruces EXCLUDE USING gist (
                    profesional_id WITH =, tstzrange(inicio, fin) WITH &&
                ) WHERE (estado = 'programada')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('citas');
    }
};
