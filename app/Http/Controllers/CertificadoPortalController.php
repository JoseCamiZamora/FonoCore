<?php

namespace App\Http\Controllers;

use App\Actions\Documentos\RegistrarDescargaCertificado;
use App\Models\DocumentoExamen;
use App\Models\User;
use App\Support\Documentos\EntregaDocumento;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Descarga de un certificado desde el portal de empresa (HC-F5-02). El de otra empresa no existe para el usuario (404,
 * CertificadosDeSuEmpresa), y la Policy lo vuelve a comprobar. Cada descarga queda registrada.
 */
class CertificadoPortalController extends Controller
{
    public function __invoke(Request $request, DocumentoExamen $documento, RegistrarDescargaCertificado $registrar): Response
    {
        Gate::authorize('descargarEnPortal', $documento);

        /** @var User $usuario */
        $usuario = $request->user();
        $respuesta = EntregaDocumento::respuesta($documento, adjunto: true);
        $registrar($documento, $usuario);

        return $respuesta;
    }
}
