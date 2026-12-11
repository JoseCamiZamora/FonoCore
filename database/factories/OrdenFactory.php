<?php

namespace Database\Factories;

use App\Models\Catalogos\Enfasis;
use App\Models\Catalogos\FuenteExposicion;
use App\Models\Catalogos\RangoSalarial;
use App\Models\Catalogos\TipoEvaluacion;
use App\Models\Catalogos\TipoExamen;
use App\Models\Catalogos\Turno;
use App\Models\Orden;
use App\Models\Paciente;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * Orden de un paciente independiente, sin acompañante y sin exámenes (conTamiz() agrega uno).
 * Crea las filas de catálogo que necesita si la base de pruebas no las tiene. En las pruebas de reglas
 * se usa la Acción CrearOrden; esta fábrica es para preparar datos.
 *
 * @extends Factory<Orden>
 */
class OrdenFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'paciente_id' => Paciente::factory(),
            'fecha' => now()->toDateString(),
            'tipo_evaluacion_id' => fn () => self::tipoEvaluacion()->id,
            'cargo' => fake()->jobTitle(),
            'turno_id' => fn () => Turno::firstOrCreate(['codigo' => 'diurno'], ['nombre' => 'Diurno'])->id,
            'rango_salarial_id' => fn () => RangoSalarial::firstOrCreate(['codigo' => '1_a_2'], ['nombre' => '1 a 2 SMMLV'])->id,
            'fuente_exposicion_id' => fn () => FuenteExposicion::firstOrCreate(['codigo' => 'empresa'], ['nombre' => 'Empresa'])->id,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Orden $orden) {
            $orden->consecutivo ??= (int) DB::scalar("SELECT nextval('ordenes_consecutivo_seq')");
        });
    }

    public function conTamiz(): static
    {
        return $this->afterCreating(function (Orden $orden) {
            $orden->examenes()->create([
                'tipo_examen_id' => self::tipoExamen('tamiz')->id,
                'enfasis_id' => self::enfasis('sistema_auditivo')->id,
            ]);
        });
    }

    public static function tipoEvaluacion(string $codigo = 'periodico'): TipoEvaluacion
    {
        return TipoEvaluacion::firstOrCreate(['codigo' => $codigo], ['nombre' => ucfirst($codigo)]);
    }

    public static function tipoExamen(string $codigo): TipoExamen
    {
        return TipoExamen::firstOrCreate(['codigo' => $codigo], ['nombre' => ucfirst($codigo), 'especialidad' => 'Fonoaudiología']);
    }

    public static function enfasis(string $codigo): Enfasis
    {
        return Enfasis::firstOrCreate(['codigo' => $codigo], ['nombre' => ucfirst(str_replace('_', ' ', $codigo))]);
    }
}
