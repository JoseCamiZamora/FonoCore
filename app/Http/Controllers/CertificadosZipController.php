<?php

namespace App\Http\Controllers;

use App\Actions\Documentos\ArmarZipCertificados;
use App\Livewire\Portal\DescargarVarios;
use App\Models\DocumentoExamen;
use App\Models\User;
use App\Support\Documentos\FiltroCertificados;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Entrega el ZIP de «Descargar varios» (HC-F5-04). Solo con el permiso de un solo uso que deja la pantalla después de
 * comprobar la contraseña: abrir esta dirección sin él vuelve al portal.
 */
class CertificadosZipController extends Controller
{
    public function __invoke(Request $request, ArmarZipCertificados $armar): BinaryFileResponse|RedirectResponse
    {
        Gate::authorize('descargarVarios', DocumentoExamen::class);

        /** @var User $usuario */
        $usuario = $request->user();
        $permiso = $request->session()->pull(DescargarVarios::PERMISO);

        if (! is_array($permiso) || $permiso['usuario_id'] !== $usuario->id || $permiso['vence'] < now()->timestamp) {
            return to_route('portal.inicio');
        }

        $filtro = FiltroCertificados::validar($permiso['filtro']);
        $ruta = $armar($filtro, $usuario);

        if ($ruta === null) {
            return to_route('portal.inicio');
        }

        return response()->download($ruta, $filtro->nombreArchivo(), [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend();
    }
}
