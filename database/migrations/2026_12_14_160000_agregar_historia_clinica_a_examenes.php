<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historia clínica de cada examen (HC-F3-01; plan §3.4 a §3.6).
 *
 * - plantilla_id: la versión exacta con la que se diligencia; debe ser del mismo tipo de examen (llave compuesta).
 * - revision: sube con cada guardado; evita que dos ventanas abiertas se pisen.
 * - encabezado: los datos heredados de la orden y del paciente, tal como estaban al cerrar. Solo se llena al
 *   cerrar, porque esos datos cambian después y una historia cerrada no.
 * - Un examen cerrado siempre tiene plantilla, profesional, respuestas, encabezado y fecha de cierre (CHECK).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->foreignId('plantilla_id')->nullable()->constrained('plantillas_examen');
            $table->jsonb('respuestas')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->jsonb('encabezado')->nullable();
            $table->timestampTz('iniciado_en')->nullable();
            $table->timestampTz('guardado_en')->nullable();
            $table->timestampTz('cerrado_en')->nullable();

            $table->foreign(['plantilla_id', 'tipo_examen_id'], 'examenes_plantilla_del_tipo_foreign')
                ->references(['id', 'tipo_examen_id'])->on('plantillas_examen');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE examenes ADD CONSTRAINT examenes_cerrado_completo_check CHECK (
                estado <> 'cerrado' OR (
                    plantilla_id IS NOT NULL AND profesional_id IS NOT NULL AND respuestas IS NOT NULL
                    AND encabezado IS NOT NULL AND cerrado_en IS NOT NULL
                )
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE examenes DROP CONSTRAINT IF EXISTS examenes_cerrado_completo_check');

        Schema::table('examenes', function (Blueprint $table) {
            $table->dropForeign('examenes_plantilla_del_tipo_foreign');
            $table->dropConstrainedForeignId('plantilla_id');
            $table->dropColumn(['respuestas', 'revision', 'encabezado', 'iniciado_en', 'guardado_en', 'cerrado_en']);
        });
    }
};
