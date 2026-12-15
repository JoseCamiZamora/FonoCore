<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audiometría de Tamiz (HC-F3-03; plan §3.7 y §4).
 *
 * - audiometria_umbrales: un umbral por examen, oído, vía y frecuencia. Lleva la vía desde el inicio, aunque el
 *   piloto solo mide la aérea. Una fila existe solo si hay dato: un nivel en dB, o "no respuesta" sin nivel.
 * - audiometria_base: la audiometría con la que se comparan las siguientes; una sola vigente por paciente (índice
 *   único parcial). Cuando se reemplaza, la anterior queda con la fecha y la que la reemplazó.
 * - sugerencias_clinicas: lo que sugirió el sistema y lo que eligió la profesional, una fila por regla al cerrar
 *   (CLAUDE.md, regla 7).
 * - examenes.calculos: PTA, SAL, ELI y Larsen tal como se calcularon al cerrar; los parámetros pueden cambiar
 *   después y una historia cerrada no.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audiometria_umbrales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examen_id')->constrained('examenes');
            $table->string('oido', 10);
            $table->string('via', 10)->default('aerea');
            $table->unsignedSmallInteger('frecuencia');
            $table->smallInteger('db')->nullable();
            $table->boolean('enmascarado')->default(false);
            $table->boolean('no_respuesta')->default(false);
            $table->timestampsTz();

            $table->unique(['examen_id', 'oido', 'via', 'frecuencia']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE audiometria_umbrales
                ADD CONSTRAINT audiometria_umbrales_oido_check CHECK (oido IN ('derecho', 'izquierdo')),
                ADD CONSTRAINT audiometria_umbrales_via_check CHECK (via IN ('aerea', 'osea')),
                ADD CONSTRAINT audiometria_umbrales_dato_check CHECK ((db IS NULL) = no_respuesta)
            SQL);

        Schema::create('audiometria_base', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes');
            $table->foreignId('examen_id')->unique()->constrained('examenes');
            $table->boolean('vigente')->default(true);
            $table->timestampTz('vigente_desde');
            $table->timestampTz('reemplazada_en')->nullable();
            $table->foreignId('reemplazada_por_id')->nullable()->constrained('audiometria_base');
            $table->timestampsTz();

            $table->index('paciente_id');
        });

        DB::statement('CREATE UNIQUE INDEX audiometria_base_una_vigente ON audiometria_base (paciente_id) WHERE vigente');
        DB::statement('ALTER TABLE audiometria_base ADD CONSTRAINT audiometria_base_reemplazo_check CHECK (vigente = (reemplazada_en IS NULL))');

        Schema::create('sugerencias_clinicas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examen_id')->constrained('examenes');
            $table->string('regla', 40);
            $table->string('sugerido', 60)->nullable();
            $table->string('elegido', 60)->nullable();
            $table->text('detalle')->nullable();
            $table->boolean('parametros_simulados');
            $table->timestampsTz();

            $table->unique(['examen_id', 'regla']);
        });

        Schema::table('examenes', function (Blueprint $table) {
            $table->jsonb('calculos')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->dropColumn('calculos');
        });

        Schema::dropIfExists('sugerencias_clinicas');
        Schema::dropIfExists('audiometria_base');
        Schema::dropIfExists('audiometria_umbrales');
    }
};
