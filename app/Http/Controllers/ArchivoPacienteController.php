<?php

namespace App\Http\Controllers;

use App\Models\Paciente;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sirve la foto y el certificado de discapacidad del paciente desde el disco privado,
 * solo a quien PacientePolicy::verArchivos deja verlos (HC-F1-04).
 */
class ArchivoPacienteController extends Controller
{
    public function foto(Paciente $paciente): StreamedResponse
    {
        return $this->servir($paciente, $paciente->foto_ruta);
    }

    public function certificado(Paciente $paciente): StreamedResponse
    {
        return $this->servir($paciente, $paciente->certificado_discapacidad_ruta);
    }

    private function servir(Paciente $paciente, ?string $ruta): StreamedResponse
    {
        Gate::authorize('verArchivos', $paciente);

        $disco = Storage::disk((string) config('registro.disco_archivos'));
        abort_if($ruta === null || ! $disco->exists($ruta), 404);

        return $disco->response($ruta, headers: [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
