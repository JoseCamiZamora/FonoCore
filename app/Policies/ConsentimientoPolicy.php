<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Consentimiento;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\User;

/**
 * Consentimientos (HC-F1-06).
 *
 * - Ver si una orden tiene consentimiento, ver lo firmado y descargar la firma: quien puede ver la orden
 *   ("pacientes.ver": Registrador y Doctora).
 * - Registrar la firma: quien registra pacientes ("pacientes.gestionar": Registrador y Doctora; decisión del 16 de
 *   diciembre de 2026).
 * - El Super admin y la Empresa no los ven. Lo firmado no se edita ni se borra.
 */
class ConsentimientoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerPacientes->value);
    }

    public function view(User $usuario, Consentimiento $consentimiento): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return $this->viewAny($usuario) && $usuario->can(Permiso::GestionarPacientes->value);
    }

    /** Descargar la imagen de la firma de una orden o del paciente. */
    public function verFirma(User $usuario, Orden|Paciente $titular): bool
    {
        return $usuario->can('view', $titular);
    }

    public function update(User $usuario, Consentimiento $consentimiento): bool
    {
        return false;
    }

    public function delete(User $usuario, Consentimiento $consentimiento): bool
    {
        return false;
    }

    public function restore(User $usuario, Consentimiento $consentimiento): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, Consentimiento $consentimiento): bool
    {
        return false;
    }
}
