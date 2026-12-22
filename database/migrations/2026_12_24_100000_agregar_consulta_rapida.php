<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Consulta más rápida (HC-F5-08):
 * - examenes.traido_de_id: la historia cerrada de la que se trajeron antecedentes, para saber de dónde salieron.
 * - examenes.por_confirmar: claves de los campos traídos que la profesional todavía no confirma. Una historia no se
 *   cierra mientras quede alguna, y la base también lo impide.
 * - frases_guardadas: los textos que cada profesional repite, separados por campo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->foreignId('traido_de_id')->nullable()->constrained('examenes');
            $table->jsonb('por_confirmar')->nullable();
        });

        DB::statement("ALTER TABLE examenes ADD CONSTRAINT examenes_por_confirmar_check CHECK (estado <> 'cerrado' OR por_confirmar IS NULL)");

        Schema::create('frases_guardadas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profesional_id')->constrained('profesionales');
            $table->string('campo', 60);
            $table->text('texto');
            $table->timestampsTz();
        });

        // Por md5: un texto largo no cabe en un índice normal.
        DB::statement('CREATE UNIQUE INDEX frases_guardadas_unica ON frases_guardadas (profesional_id, campo, md5(texto))');
    }

    public function down(): void
    {
        Schema::dropIfExists('frases_guardadas');
        DB::statement('ALTER TABLE examenes DROP CONSTRAINT examenes_por_confirmar_check');

        Schema::table('examenes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('traido_de_id');
            $table->dropColumn('por_confirmar');
        });
    }
};
