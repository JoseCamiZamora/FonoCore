<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\DocumentoExamen;
use App\Models\User;

/**
 * PDF de los exámenes (HC-F5-01): los descarga quien ve la historia clínica. El acceso de la empresa a sus certificados
 * llega con el portal (HC-F5-02). Solo los crea GenerarDocumentoExamen; no se editan ni se borran.
 */
class DocumentoExamenPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerHistoriaClinica->value);
    }

    public function view(User $usuario, DocumentoExamen $documento): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, DocumentoExamen $documento): bool
    {
        return false;
    }

    public function delete(User $usuario, DocumentoExamen $documento): bool
    {
        return false;
    }

    public function restore(User $usuario, DocumentoExamen $documento): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, DocumentoExamen $documento): bool
    {
        return false;
    }
}
