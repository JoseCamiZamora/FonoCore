<?php

namespace App\Http\Controllers;

use App\Models\Profesional;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sirve la imagen de la firma desde el disco privado, solo a quien la ProfesionalPolicy deja verla.
 */
class FirmaProfesionalController extends Controller
{
    public function __invoke(Profesional $profesional): StreamedResponse
    {
        Gate::authorize('verFirma', $profesional);

        $disco = Storage::disk((string) config('profesionales.disco_firmas'));
        abort_if($profesional->firma_ruta === null || ! $disco->exists($profesional->firma_ruta), 404);

        return $disco->response($profesional->firma_ruta, headers: [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
