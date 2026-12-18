<?php

namespace App\Http\Controllers;

use App\Exports\AuditoriaExport;
use App\Exports\ExportacionDemasiadoGrande;
use App\Http\Requests\ExportarAuditoriaRequest;
use Illuminate\Http\RedirectResponse;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Auditoría en Excel, con los filtros de la pantalla (HC-F5-06). */
class ExportarAuditoriaController extends Controller
{
    public function __invoke(ExportarAuditoriaRequest $request): BinaryFileResponse|RedirectResponse
    {
        try {
            return Excel::download(new AuditoriaExport($request->filtro()), 'auditoria-'.today()->format('Y-m-d').'.xlsx', headers: [
                'Cache-Control' => 'private, no-store',
            ]);
        } catch (ExportacionDemasiadoGrande $e) {
            return redirect()->route('admin.auditoria.index')->with(
                'aviso',
                'El Excel pasaría de '.number_format($e->maximo, 0, ',', '.').' renglones. Acote las fechas o los filtros y vuelva a exportar.',
            );
        }
    }
}
