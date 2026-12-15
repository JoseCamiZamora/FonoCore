<?php

namespace App\Http\Controllers;

use App\Exports\PlantillaPacientesExport;
use App\Exports\RechazosImportacionExport;
use App\Models\ImportacionPacientes;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Descargas de la importación de pacientes (HC-F1-07): la plantilla de Excel y el reporte de filas rechazadas.
 */
class DescargaImportacionController extends Controller
{
    public function plantilla(): BinaryFileResponse
    {
        Gate::authorize('create', ImportacionPacientes::class);

        return Excel::download(new PlantillaPacientesExport, 'plantilla-pacientes-fonocore.xlsx');
    }

    public function rechazos(ImportacionPacientes $importacion): BinaryFileResponse
    {
        Gate::authorize('view', $importacion);
        abort_if($importacion->rechazos === [], 404);

        return Excel::download(new RechazosImportacionExport($importacion), "rechazos-importacion-{$importacion->id}.xlsx", headers: [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
