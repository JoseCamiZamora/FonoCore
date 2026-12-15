<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Portal de empresa (HC-F5-02; decisiones del 15 de diciembre de 2026).
 *
 * - Una nota aclaratoria puede corregir el certificado: guarda el resultado y las restricciones como deben quedar, y
 *   genera una versión nueva. La historia cerrada no cambia.
 * - descargas_certificado: quién de la empresa descargó cada certificado y cuándo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notas_aclaratorias', function (Blueprint $table) {
            $table->string('certificado_resultado', 20)->nullable();
            $table->text('certificado_restricciones')->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE notas_aclaratorias
                ADD CONSTRAINT notas_certificado_resultado_check CHECK (certificado_resultado IN ('normal', 'anormal', 'no_concluyente')),
                ADD CONSTRAINT notas_certificado_completo_check CHECK (certificado_resultado IS NOT NULL OR certificado_restricciones IS NULL)
            SQL);

        Schema::create('descargas_certificado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('documento_id')->constrained('documentos_examen');
            $table->foreignId('usuario_id')->constrained('users');
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->timestampTz('descargado_en');

            $table->index(['documento_id', 'descargado_en']);
        });

        // Los exámenes cerrados se listan por fecha de cierre.
        DB::statement('CREATE INDEX examenes_cerrado_en_index ON examenes (cerrado_en) WHERE cerrado_en IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS examenes_cerrado_en_index');
        Schema::dropIfExists('descargas_certificado');
        Schema::table('notas_aclaratorias', fn (Blueprint $table) => $table->dropColumn(['certificado_resultado', 'certificado_restricciones']));
    }
};
