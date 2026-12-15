<?php

namespace App\Jobs;

use App\Actions\Pacientes\ProcesarImportacionPacientes;
use App\Models\ImportacionPacientes;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Procesa en cola un Excel de importación de pacientes (HC-F1-07). Solo delega en la Acción: un intento, porque
 * la Acción ya marca la importación como fallida y borra el archivo si algo sale mal.
 */
class ProcesarImportacionPacientesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public ImportacionPacientes $importacion) {}

    public function handle(ProcesarImportacionPacientes $procesar): void
    {
        $procesar($this->importacion);
    }
}
