<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Órdenes (HC-F1-05, plan §4). La orden es cada atención del paciente: lleva el encabezado y la
 * información laboral que heredan sus exámenes (CLAUDE.md, regla 3).
 *
 * - Consecutivo: secuencia de Postgres (nunca max()+1). nextval no espera a otras transacciones, así que
 *   dos órdenes creadas a la vez nunca repiten número; si una transacción falla, su número se pierde.
 * - Empresas: convenio (pide y paga; es la que ve el certificado) y usuaria (donde trabaja; igual a la
 *   convenio por defecto). Las dos NULL si el paciente es independiente; nunca una sola (CHECK).
 * - Modalidad: el piloto solo atiende intramural (CHECK); extramural y telesalud quedan fuera de alcance.
 * - Acompañante: obligatorio si el paciente es menor de edad a la fecha de la orden (la Acción marca
 *   requiere_acompanante) o si el Registrador lo marca. El responsable va aparte solo si es otra persona.
 * - Las órdenes no se borran (sin borrado en cascada).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SEQUENCE ordenes_consecutivo_seq AS bigint START WITH 1');

        Schema::create('ordenes', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('consecutivo')->unique();
            $table->foreignId('paciente_id')->constrained('pacientes');
            $table->date('fecha');

            // Evaluación
            $table->foreignId('tipo_evaluacion_id')->constrained('tipos_evaluacion');
            $table->string('modalidad', 20)->default('intramural');

            // Empresas
            $table->foreignId('empresa_convenio_id')->nullable()->constrained('empresas');
            $table->foreignId('empresa_usuaria_id')->nullable()->constrained('empresas');

            // Información laboral
            $table->string('cargo', 150);
            $table->text('descripcion_cargo')->nullable();
            $table->string('area', 100)->nullable();
            $table->foreignId('turno_id')->constrained('turnos');
            $table->foreignId('rango_salarial_id')->constrained('rangos_salariales');
            $table->foreignId('fuente_exposicion_id')->constrained('fuentes_exposicion');

            // Acompañante y responsable
            $table->boolean('requiere_acompanante')->default(false);
            $table->string('acompanante_nombre', 150)->nullable();
            $table->string('acompanante_documento', 20)->nullable();
            $table->string('acompanante_parentesco', 60)->nullable();
            $table->string('acompanante_telefono', 30)->nullable();
            $table->boolean('responsable_es_otro')->default(false);
            $table->string('responsable_nombre', 150)->nullable();
            $table->string('responsable_documento', 20)->nullable();
            $table->string('responsable_parentesco', 60)->nullable();
            $table->string('responsable_telefono', 30)->nullable();

            $table->timestampsTz();

            $table->index(['paciente_id', 'fecha']);
            $table->index('empresa_convenio_id');
            $table->index('fecha');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE ordenes
                ALTER COLUMN consecutivo SET DEFAULT nextval('ordenes_consecutivo_seq'),
                ADD CONSTRAINT ordenes_modalidad_check CHECK (modalidad IN ('intramural')),
                ADD CONSTRAINT ordenes_empresas_check
                    CHECK ((empresa_convenio_id IS NULL) = (empresa_usuaria_id IS NULL)),
                ADD CONSTRAINT ordenes_acompanante_check CHECK (
                    NOT requiere_acompanante OR (
                        acompanante_nombre IS NOT NULL AND acompanante_documento IS NOT NULL
                        AND acompanante_parentesco IS NOT NULL AND acompanante_telefono IS NOT NULL
                    )
                ),
                ADD CONSTRAINT ordenes_responsable_check CHECK (
                    NOT responsable_es_otro OR (
                        requiere_acompanante
                        AND responsable_nombre IS NOT NULL AND responsable_documento IS NOT NULL
                        AND responsable_parentesco IS NOT NULL AND responsable_telefono IS NOT NULL
                    )
                );

            ALTER SEQUENCE ordenes_consecutivo_seq OWNED BY ordenes.consecutivo;
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ordenes');
        DB::statement('DROP SEQUENCE IF EXISTS ordenes_consecutivo_seq');
    }
};
