<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pacientes (HC-F1-04; campos decididos el 10 de diciembre de 2026, plan §4.2).
 *
 * - Sin duplicados: único (tipo_documento_id, numero_documento).
 * - Vinculación laboral: empresa actual o marca de Independiente, exactamente una de las dos (CHECK).
 * - registro_completo: los pacientes de la importación por Excel (HC-F1-07) pueden llegar sin foto ni
 *   todos los obligatorios; por eso esas columnas admiten NULL, y un CHECK exige que estén llenas
 *   cuando el registro está completo.
 * - El certificado de discapacidad solo existe si la discapacidad está marcada (CHECK).
 * - Los pacientes no se borran ni se desactivan (plan §4.3): sin columna activo ni borrado en cascada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pacientes', function (Blueprint $table) {
            $table->id();

            // Identificación
            $table->foreignId('tipo_documento_id')->constrained('tipos_documento');
            $table->string('numero_documento', 20);
            $table->string('primer_nombre', 60);
            $table->string('segundo_nombre', 60)->nullable();
            $table->string('primer_apellido', 60);
            $table->string('segundo_apellido', 60)->nullable();
            $table->foreignId('sexo_id')->nullable()->constrained('sexos');
            $table->foreignId('nacionalidad_id')->nullable()->constrained('paises');
            $table->date('fecha_nacimiento')->nullable();
            $table->string('foto_ruta')->nullable();

            // Residencia y contacto
            $table->foreignId('municipio_id')->nullable()->constrained('municipios');
            $table->string('direccion', 200)->nullable();
            $table->string('zona', 10)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('telefono_secundario', 30)->nullable();
            $table->string('correo', 150)->nullable();

            // Seguridad social
            $table->foreignId('eps_id')->nullable()->constrained('eps');
            $table->foreignId('arl_id')->nullable()->constrained('arl');
            $table->foreignId('afp_id')->nullable()->constrained('afp');

            // Datos sociodemográficos (opcionales)
            $table->foreignId('identidad_genero_id')->nullable()->constrained('identidades_genero');
            $table->foreignId('grupo_etnico_id')->nullable()->constrained('grupos_etnicos');
            $table->foreignId('estado_civil_id')->nullable()->constrained('estados_civiles');
            $table->foreignId('nivel_educativo_id')->nullable()->constrained('niveles_educativos');
            $table->foreignId('cuoc_id')->nullable()->constrained('cuoc');
            $table->text('composicion_familiar')->nullable();

            // Discapacidad (dato sensible, Ley 1581 de 2012)
            $table->boolean('tiene_discapacidad')->default(false);
            $table->string('certificado_discapacidad_ruta')->nullable();

            // Vinculación laboral
            $table->foreignId('empresa_id')->nullable()->constrained('empresas');
            $table->boolean('es_independiente')->default(false);

            $table->boolean('registro_completo')->default(false);
            $table->timestampsTz();

            $table->unique(['tipo_documento_id', 'numero_documento']);
            $table->index('empresa_id');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE pacientes
                ADD CONSTRAINT pacientes_zona_check CHECK (zona IS NULL OR zona IN ('urbana', 'rural')),
                ADD CONSTRAINT pacientes_empresa_o_independiente_check
                    CHECK ((empresa_id IS NOT NULL) <> es_independiente),
                ADD CONSTRAINT pacientes_certificado_discapacidad_check
                    CHECK (tiene_discapacidad OR certificado_discapacidad_ruta IS NULL),
                ADD CONSTRAINT pacientes_registro_completo_check CHECK (
                    NOT registro_completo OR (
                        foto_ruta IS NOT NULL AND sexo_id IS NOT NULL AND nacionalidad_id IS NOT NULL
                        AND fecha_nacimiento IS NOT NULL AND municipio_id IS NOT NULL AND direccion IS NOT NULL
                        AND zona IS NOT NULL AND telefono IS NOT NULL AND eps_id IS NOT NULL
                    )
                );

            CREATE INDEX pacientes_documento_prefijo_idx ON pacientes (numero_documento varchar_pattern_ops);
            CREATE INDEX pacientes_nombre_busqueda_idx ON pacientes USING gin (
                f_unaccent(lower(
                    primer_nombre || ' ' || coalesce(segundo_nombre, '') || ' '
                    || primer_apellido || ' ' || coalesce(segundo_apellido, '')
                )) gin_trgm_ops
            );
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('pacientes');
    }
};
