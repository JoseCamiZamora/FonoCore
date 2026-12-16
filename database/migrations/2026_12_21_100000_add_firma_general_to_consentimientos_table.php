<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Firma única del paciente (decisión del 16 de diciembre de 2026). Una fila es de una orden o del paciente:
 *
 * - Del paciente ("paciente_id"): lo que firmó una vez, al registrarse. Una por versión de cada texto.
 * - De la orden ("orden_id"): como hasta ahora. Si se heredó de la firma del paciente, "origen_id" dice de cuál.
 *
 * Lo firmado por un acompañante es siempre de una orden.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consentimientos', function (Blueprint $table) {
            $table->foreignId('orden_id')->nullable()->change();
            $table->foreignId('paciente_id')->nullable()->constrained('pacientes');
            $table->foreignId('origen_id')->nullable()->constrained('consentimientos');

            $table->unique(['paciente_id', 'texto_legal_id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE consentimientos
                ADD CONSTRAINT consentimientos_titular_check CHECK (num_nonnulls(orden_id, paciente_id) = 1),
                ADD CONSTRAINT consentimientos_general_check CHECK (paciente_id IS NULL OR (firmante = 'paciente' AND origen_id IS NULL))
            SQL);
    }

    /** Si ya hay firmas de pacientes, se detiene al exigir la orden: lo firmado no se borra. */
    public function down(): void
    {
        Schema::table('consentimientos', function (Blueprint $table) {
            $table->foreignId('orden_id')->nullable(false)->change();
        });

        DB::statement('ALTER TABLE consentimientos DROP CONSTRAINT consentimientos_titular_check, DROP CONSTRAINT consentimientos_general_check');

        Schema::table('consentimientos', function (Blueprint $table) {
            $table->dropUnique(['paciente_id', 'texto_legal_id']);
            $table->dropConstrainedForeignId('origen_id');
            $table->dropConstrainedForeignId('paciente_id');
        });
    }
};
