<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exámenes de una orden (HC-F1-05), en su versión mínima: orden, tipo, énfasis, estado y profesional.
 * La plantilla, las respuestas, la cita y el PDF los agregan F2 y F3 con migraciones nuevas.
 *
 * - Estado: string con CHECK (plan §3.6); las transiciones las decide App\Enums\EstadoExamen.
 * - Énfasis por examen (Tamiz → Sistema Auditivo, Voz → Sistema Fonatorio), no por orden, porque una orden
 *   puede llevar los dos (decisión del 11 de diciembre de 2026).
 * - Un mismo tipo de examen no se repite en la orden.
 * - Los exámenes no se borran (sin borrado en cascada).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_id')->constrained('ordenes');
            $table->foreignId('tipo_examen_id')->constrained('tipos_examen');
            $table->foreignId('enfasis_id')->constrained('enfasis');
            $table->string('estado', 20)->default('asignado');
            $table->foreignId('profesional_id')->nullable()->constrained('profesionales');
            $table->timestampsTz();

            $table->unique(['orden_id', 'tipo_examen_id']);
            $table->index('estado');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE examenes ADD CONSTRAINT examenes_estado_check CHECK (
                estado IN ('asignado', 'en_proceso', 'cerrado', 'no_se_presento', 'cancelado', 'aplazado')
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('examenes');
    }
};
