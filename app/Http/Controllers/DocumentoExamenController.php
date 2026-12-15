<?php

namespace App\Http\Controllers;

use App\Models\DocumentoExamen;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Entrega un PDF de un examen desde el disco privado (HC-F5-01; DocumentoExamenPolicy). Antes comprueba que sea el
 * mismo archivo que se generó.
 */
class DocumentoExamenController extends Controller
{
    public function __invoke(DocumentoExamen $documento): Response
    {
        Gate::authorize('view', $documento);

        $pdf = Storage::disk((string) config('registro.disco_archivos'))->get($documento->ruta);
        abort_if($pdf === null, 404);

        if (! hash_equals($documento->sha256, hash('sha256', $pdf))) {
            report(new RuntimeException("El archivo del documento {$documento->id} no coincide con su SHA-256."));
            abort(409, 'El archivo no coincide con el que se generó. Avise al administrador.');
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$documento->nombreArchivo().'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
