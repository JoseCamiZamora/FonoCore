<?php

namespace App\Console\Commands;

use App\Actions\Examenes\PublicarPlantillas;
use App\Domain\Plantillas\PlantillaInvalida;
use Illuminate\Console\Command;

class PublicarPlantillasExamen extends Command
{
    protected $signature = 'plantillas:publicar';

    protected $description = 'Publica las versiones nuevas de las plantillas de examen (plantillas/{examen}/v{n}.json)';

    public function handle(PublicarPlantillas $publicar): int
    {
        try {
            $publicadas = $publicar();
        } catch (PlantillaInvalida $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($publicadas === [] ? 'No hay versiones nuevas.' : 'Publicadas: '.implode(', ', $publicadas).'.');

        return self::SUCCESS;
    }
}
