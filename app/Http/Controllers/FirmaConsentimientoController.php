<?php

namespace App\Http\Controllers;

use App\Models\Consentimiento;
use App\Models\Orden;
use App\Models\Paciente;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sirve la imagen de la firma del consentimiento de una orden o del paciente desde el disco privado, solo a quien
 * puede verlos (ConsentimientoPolicy::verFirma; HC-F1-06).
 */
class FirmaConsentimientoController extends Controller
{
    public function orden(Orden $orden): StreamedResponse
    {
        Gate::authorize('verFirma', [Consentimiento::class, $orden]);

        return $this->imagen($orden->consentimientos()->value('firma_ruta'));
    }

    public function paciente(Paciente $paciente): StreamedResponse
    {
        Gate::authorize('verFirma', [Consentimiento::class, $paciente]);

        return $this->imagen($paciente->firmaVigente()->first()?->firma_ruta);
    }

    private function imagen(mixed $ruta): StreamedResponse
    {
        $disco = Storage::disk((string) config('registro.disco_archivos'));
        abort_if(! is_string($ruta) || ! $disco->exists($ruta), 404);

        return $disco->response($ruta, headers: [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
