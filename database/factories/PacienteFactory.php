<?php

namespace Database\Factories;

use App\Enums\Zona;
use App\Models\Catalogos\Departamento;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\Municipio;
use App\Models\Catalogos\Pais;
use App\Models\Catalogos\Sexo;
use App\Models\Catalogos\TipoDocumento;
use App\Models\Empresa;
use App\Models\Paciente;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Paciente con registro completo, independiente y con cédula de ciudadanía.
 * Crea las pocas filas de catálogo que necesita si la base de pruebas no las tiene.
 *
 * @extends Factory<Paciente>
 */
class PacienteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tipo_documento_id' => fn () => self::tipoDocumento('CC')->id,
            'numero_documento' => fake()->unique()->numerify('10########'),
            'primer_nombre' => fake()->firstName(),
            'segundo_nombre' => null,
            'primer_apellido' => fake()->lastName(),
            'segundo_apellido' => fake()->lastName(),
            'sexo_id' => fn () => Sexo::firstOrCreate(['codigo' => 'M'], ['nombre' => 'Mujer'])->id,
            'nacionalidad_id' => fn () => Pais::firstOrCreate(['codigo' => (string) config('registro.pais_colombia')], ['nombre' => 'Colombia'])->id,
            'fecha_nacimiento' => fake()->dateTimeBetween('-60 years', '-18 years')->format('Y-m-d'),
            'municipio_id' => fn () => self::municipio()->id,
            'direccion' => fake()->streetAddress(),
            'zona' => Zona::Urbana,
            'telefono' => fake()->numerify('3## ### ####'),
            'eps_id' => fn () => Eps::firstOrCreate(['codigo' => 'EPS-PRUEBA'], ['nombre' => 'EPS de prueba'])->id,
            'es_independiente' => true,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Paciente $paciente) {
            $paciente->forceFill(['foto_ruta' => 'pacientes/fotos/prueba.jpg', 'registro_completo' => true]);
        });
    }

    public function deEmpresa(?Empresa $empresa = null): static
    {
        return $this->state(fn () => [
            'empresa_id' => $empresa->id ?? Empresa::factory(),
            'es_independiente' => false,
        ]);
    }

    public static function tipoDocumento(string $codigo): TipoDocumento
    {
        return TipoDocumento::firstOrCreate(['codigo' => $codigo], ['nombre' => "Documento {$codigo}"]);
    }

    public static function municipio(): Municipio
    {
        $departamento = Departamento::firstOrCreate(['codigo' => '11'], ['nombre' => 'Bogotá, D.C.']);

        return Municipio::firstOrCreate(['codigo' => '11001'], ['nombre' => 'Bogotá, D.C.', 'departamento_id' => $departamento->id]);
    }
}
