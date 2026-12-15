<?php

namespace App\Http\Controllers;

use App\Models\DocumentoExamen;
use App\Support\Documentos\EntregaDocumento;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Abre un PDF de un examen desde la historia cerrada (HC-F5-01; DocumentoExamenPolicy). */
class DocumentoExamenController extends Controller
{
    public function __invoke(DocumentoExamen $documento): Response
    {
        Gate::authorize('view', $documento);

        return EntregaDocumento::respuesta($documento);
    }
}
