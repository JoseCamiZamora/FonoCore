<?php

namespace Database\Factories;

use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Empresa>
 */
class EmpresaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'razon_social' => fake()->company().' S.A.S.',
            'nit' => fake()->unique()->numerify('9########'),
            'representante_legal' => fake()->name(),
            'telefono' => fake()->numerify('60# ### ####'),
            'direccion' => fake()->address(),
        ];
    }

    public function inactiva(): static
    {
        return $this->state(['activo' => false]);
    }
}
