<?php

namespace Database\Factories;

use App\Models\Disponibilidad;
use App\Models\Profesional;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Espacio de 08:00 a 12:00 del próximo lunes, en bloques de 40 minutos (6 citas).
 *
 * @extends Factory<Disponibilidad>
 */
class DisponibilidadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $lunes = CarbonImmutable::now()->startOfWeek()->addWeek();

        return [
            'profesional_id' => Profesional::factory(),
            'inicio' => $lunes->setTime(8, 0),
            'fin' => $lunes->setTime(12, 0),
            'duracion_minutos' => 40,
        ];
    }

    public function el(string $fecha, string $desde = '08:00', string $hasta = '12:00'): static
    {
        return $this->state([
            'inicio' => CarbonImmutable::parse("{$fecha} {$desde}"),
            'fin' => CarbonImmutable::parse("{$fecha} {$hasta}"),
        ]);
    }
}
