<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PDF de la historia y certificado de la empresa (HC-F5-01; plan §3.8; decisiones del 15 de diciembre de 2026).
 *
 * - documentos_examen: cada PDF generado, con su SHA-256. La versión de la historia sube con cada nota aclaratoria
 *   y las anteriores se conservan; el certificado tiene una sola.
 * - examenes.firma: los datos de quien firmó, como estaban al cerrar.
 * - Lo que sale en el certificado: recomendaciones.en_certificado y el destino de una remisión a «Otra».
 * - nombre en lo marcado: una historia cerrada conserva el texto aunque después se edite el catálogo.
 */
return new class extends Migration
{
    /** Recomendaciones de Tamiz que le dirían a la empresa qué tiene el trabajador. */
    private const RESERVADAS = ['tamiz_sin_insercion', 'tamiz_glicerina', 'tamiz_lavado_oido'];

    public function up(): void
    {
        Schema::create('documentos_examen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examen_id')->constrained('examenes');
            $table->string('tipo', 20);
            $table->unsignedSmallInteger('version');
            $table->string('codigo', 14)->unique();
            $table->string('ruta');
            $table->char('sha256', 64);
            $table->unsignedInteger('bytes');
            $table->boolean('es_borrador');
            $table->timestampTz('generado_en');
            $table->timestampsTz();

            $table->unique(['examen_id', 'tipo', 'version']);
        });

        DB::statement("ALTER TABLE documentos_examen ADD CONSTRAINT documentos_examen_tipo_check CHECK (tipo IN ('historia', 'certificado')), ADD CONSTRAINT documentos_examen_version_check CHECK (version >= 1)");

        Schema::table('examenes', fn (Blueprint $table) => $table->jsonb('firma')->nullable());
        Schema::table('recomendaciones', fn (Blueprint $table) => $table->boolean('en_certificado')->default(true));
        Schema::table('remisiones', fn (Blueprint $table) => $table->boolean('pide_destino')->default(false));
        Schema::table('examen_recomendaciones', fn (Blueprint $table) => $table->string('nombre', 150)->nullable());
        Schema::table('examen_remisiones', function (Blueprint $table) {
            $table->string('nombre', 150)->nullable();
            $table->string('destino', 150)->nullable();
        });

        DB::table('recomendaciones')->whereIn('codigo', self::RESERVADAS)->update(['en_certificado' => false]);
        DB::table('remisiones')->where('codigo', 'voz_otra')->update(['pide_destino' => true]);
        DB::statement('UPDATE examen_recomendaciones e SET nombre = c.nombre FROM recomendaciones c WHERE c.id = e.recomendacion_id');
        DB::statement('UPDATE examen_remisiones e SET nombre = c.nombre FROM remisiones c WHERE c.id = e.remision_id');
        DB::statement('ALTER TABLE examen_recomendaciones ALTER COLUMN nombre SET NOT NULL');
        DB::statement('ALTER TABLE examen_remisiones ALTER COLUMN nombre SET NOT NULL');
    }

    public function down(): void
    {
        Schema::table('examen_remisiones', fn (Blueprint $table) => $table->dropColumn(['nombre', 'destino']));
        Schema::table('examen_recomendaciones', fn (Blueprint $table) => $table->dropColumn('nombre'));
        Schema::table('remisiones', fn (Blueprint $table) => $table->dropColumn('pide_destino'));
        Schema::table('recomendaciones', fn (Blueprint $table) => $table->dropColumn('en_certificado'));
        Schema::table('examenes', fn (Blueprint $table) => $table->dropColumn('firma'));
        Schema::dropIfExists('documentos_examen');
    }
};
