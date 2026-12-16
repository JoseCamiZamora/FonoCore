<?php

namespace App\Support\Documentos;

use App\Models\DocumentoExamen;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Entrega un PDF del disco privado después de comprobar que sea el mismo que se generó (HC-F5-01). No autoriza: eso lo
 * hace el controlador con DocumentoExamenPolicy.
 */
final class EntregaDocumento
{
    public static function respuesta(DocumentoExamen $documento, bool $adjunto = false): Response
    {
        return response(self::leer($documento), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($adjunto ? 'attachment' : 'inline').'; filename="'.$documento->nombreArchivo().'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** El PDF, si está y es el que se generó; si no, responde 404 o 409. */
    public static function leer(DocumentoExamen $documento): string
    {
        $pdf = Storage::disk((string) config('registro.disco_archivos'))->get($documento->ruta);

        if ($pdf === null) {
            report(new RuntimeException("Falta el archivo del documento {$documento->id}."));
            abort(404);
        }

        if (! hash_equals($documento->sha256, hash('sha256', $pdf))) {
            report(new RuntimeException("El archivo del documento {$documento->id} no coincide con su SHA-256."));
            abort(409, 'El archivo no coincide con el que se generó. Avise al administrador.');
        }

        return $pdf;
    }
}
