<?php

namespace Database\Seeders;

use App\Actions\Examenes\PublicarPlantillas;
use Illuminate\Database\Seeder;

/** Publica las plantillas de examen (HC-F3-01), igual que "php artisan plantillas:publicar". Idempotente. */
class PlantillasSeeder extends Seeder
{
    public function run(): void
    {
        app(PublicarPlantillas::class)();
    }
}
