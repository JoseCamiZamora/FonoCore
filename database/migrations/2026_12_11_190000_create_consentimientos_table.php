<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Consentimientos firmados (HC-F1-06; plan §4). Una fila por orden y documento (consentimiento del examen y
 * autorización de datos), con la versión exacta del texto que se aceptó.
 *
 * - Una sola firma para los dos documentos: las dos filas apuntan al mismo PNG del disco privado, con su SHA-256.
 * - Firma el paciente o, si la orden requiere acompañante, el acompañante; su nombre y documento se copian aquí
 *   tal como estaban al firmar.
 * - Lo firmado no se edita ni se borra (el modelo lo impide).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consentimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_id')->constrained('ordenes');
            $table->string('tipo', 30);
            $table->foreignId('texto_legal_id')->constrained('textos_legales');
            $table->string('firmante', 20);
            $table->string('firmante_nombre', 150);
            $table->string('firmante_documento', 20);
            $table->string('firma_ruta');
            $table->char('firma_sha256', 64);
            $table->timestampTz('firmado_en');
            $table->foreignId('registrado_por')->constrained('users');
            $table->timestampsTz();

            $table->unique(['orden_id', 'tipo']);

            // El documento firmado es del mismo tipo que la fila: nunca una autorización guardada como consentimiento.
            $table->foreign(['texto_legal_id', 'tipo'])->references(['id', 'tipo'])->on('textos_legales');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE consentimientos
                ADD CONSTRAINT consentimientos_tipo_check CHECK (tipo IN ('consentimiento_examen', 'autorizacion_datos')),
                ADD CONSTRAINT consentimientos_firmante_check CHECK (firmante IN ('paciente', 'acompanante')),
                ADD CONSTRAINT consentimientos_firma_sha256_check CHECK (firma_sha256 ~ '^[0-9a-f]{64}$')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('consentimientos');
    }
};
