<?php

namespace App\Http\Controllers;

use App\Exports\AuditoriaExport;
use App\Http\Requests\ExportarAuditoriaRequest;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Auditoría en Excel, con los filtros de la pantalla (HC-F5-06). */
class ExportarAuditoriaController extends Controller
{
    public function __invoke(ExportarAuditoriaRequest $request): BinaryFileResponse
    {
        return Excel::download(new AuditoriaExport($request->filtro()), 'auditoria-'.today()->format('Y-m-d').'.xlsx', headers: [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
