<?php

namespace App\Console\Commands;

use App\Actions\Documentos\GenerarDocumentoExamen;
use App\Enums\EstadoExamen;
use App\Jobs\GenerarDocumentosExamenJob;
use App\Models\Examen;
use App\Support\Documentos\DocumentosDeExamen;
use Illuminate\Console\Command;
use Throwable;

/** Pide los PDF que falten de las historias cerradas: las anteriores a HC-F5-01 o las que fallaron en la cola. */
class GenerarDocumentos extends Command
{
    protected $signature = 'documentos:generar {--ahora : Los genera sin pasar por la cola}';

    protected $description = 'Genera los PDF que falten de las historias cerradas';

    public function handle(GenerarDocumentoExamen $generar): int
    {
        $total = 0;
        $fallidas = 0;

        foreach (Examen::query()->where('estado', EstadoExamen::Cerrado)->with('plantilla')->lazyById(100) as $examen) {
            $pendientes = DocumentosDeExamen::pendientes($examen);

            if ($pendientes === []) {
                continue;
            }

            if (! $this->option('ahora')) {
                GenerarDocumentosExamenJob::dispatch($examen);
                $total++;

                continue;
            }

            // Una historia que falle no detiene las demás.
            try {
                foreach ($pendientes as $tipo) {
                    $generar($examen, $tipo);
                }
                $total++;
            } catch (Throwable $e) {
                report($e);
                $this->error("Examen {$examen->id}: {$e->getMessage()}");
                $fallidas++;
            }
        }

        $this->info(match (true) {
            $total + $fallidas === 0 => 'No falta ningún documento.',
            (bool) $this->option('ahora') => "Historias con documentos nuevos: {$total}.",
            default => "Historias en cola: {$total}.",
        });

        return $fallidas === 0 ? self::SUCCESS : self::FAILURE;
    }
}
