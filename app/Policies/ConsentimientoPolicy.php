<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Consentimiento;
use App\Models\Orden;
use App\Models\User;

/**
 * Consentimientos (HC-F1-06).
 *
 * - Ver si una orden tiene consentimiento, ver lo firmado y descargar la firma: quien puede ver la orden
 *   ("pacientes.ver": Registrador y Doctora).
 * - Registrar la firma: quien crea órdenes ("ordenes.gestionar": Registrador).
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
        return $this->viewAny($usuario) && $usuario->can(Permiso::GestionarOrdenes->value);
    }

    /** Descargar la imagen de la firma de una orden. */
    public function verFirma(User $usuario, Orden $orden): bool
    {
        return $usuario->can('view', $orden);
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
