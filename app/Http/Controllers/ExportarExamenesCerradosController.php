<?php

namespace App\Http\Controllers;

use App\Exports\ExamenesCerradosExport;
use App\Http\Requests\ExportarExamenesCerradosRequest;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Exámenes cerrados en Excel, con los filtros de la pantalla (HC-F5-02). */
class ExportarExamenesCerradosController extends Controller
{
    public function __invoke(ExportarExamenesCerradosRequest $request): BinaryFileResponse
    {
        return Excel::download(new ExamenesCerradosExport($request->filtro()), 'examenes-cerrados-'.today()->format('Y-m-d').'.xlsx', headers: [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
