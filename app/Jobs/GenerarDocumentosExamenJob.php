<?php

namespace App\Jobs;

use App\Actions\Documentos\GenerarDocumentoExamen;
use App\Models\Examen;
use App\Support\Documentos\DocumentosDeExamen;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Genera en cola los PDF que le falten a un examen cerrado (HC-F5-01). Lo encolan el cierre, cada nota aclaratoria y
 * documentos:generar. Se puede repetir sin riesgo: lo que ya existe no se vuelve a generar.
 */
class GenerarDocumentosExamenJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public Examen $examen)
    {
        $this->afterCommit();
    }

    public function handle(GenerarDocumentoExamen $generar): void
    {
        foreach (DocumentosDeExamen::pendientes($this->examen) as $tipo) {
            $generar($this->examen, $tipo);
        }
    }
}
