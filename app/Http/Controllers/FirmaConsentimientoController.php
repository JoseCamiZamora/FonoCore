<?php

namespace App\Http\Controllers;

use App\Models\Consentimiento;
use App\Models\Orden;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sirve la imagen de la firma del consentimiento de una orden desde el disco privado, solo a quien puede ver
 * la orden (ConsentimientoPolicy::verFirma; HC-F1-06).
 */
class FirmaConsentimientoController extends Controller
{
    public function __invoke(Orden $orden): StreamedResponse
    {
        Gate::authorize('verFirma', [Consentimiento::class, $orden]);

        $ruta = $orden->consentimientos()->value('firma_ruta');
        $disco = Storage::disk((string) config('registro.disco_archivos'));
        abort_if(! is_string($ruta) || ! $disco->exists($ruta), 404);

        return $disco->response($ruta, headers: [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
