<?php

namespace App\Actions\Documentos;

use App\Models\DescargaCertificado;
use App\Models\DocumentoExamen;
use App\Models\User;

/** Deja registrado quién de la empresa descargó un certificado y cuándo (HC-F5-02). */
class RegistrarDescargaCertificado
{
    public function __invoke(DocumentoExamen $documento, User $usuario): DescargaCertificado
    {
        return $documento->descargas()->create([
            'usuario_id' => $usuario->id,
            'empresa_id' => $usuario->empresa_id,
            'descargado_en' => now(),
        ]);
    }
}
