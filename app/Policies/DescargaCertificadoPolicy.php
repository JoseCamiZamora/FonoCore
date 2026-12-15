<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\DescargaCertificado;
use App\Models\User;

/**
 * Descargas de certificados desde el portal (HC-F5-02): las ve quien ve la historia, para saber si la empresa ya tiene
 * un certificado que se va a corregir. Solo las crea RegistrarDescargaCertificado; no se editan ni se borran.
 */
class DescargaCertificadoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerHistoriaClinica->value);
    }

    public function view(User $usuario, DescargaCertificado $descarga): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, DescargaCertificado $descarga): bool
    {
        return false;
    }

    public function delete(User $usuario, DescargaCertificado $descarga): bool
    {
        return false;
    }

    public function restore(User $usuario, DescargaCertificado $descarga): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, DescargaCertificado $descarga): bool
    {
        return false;
    }
}
