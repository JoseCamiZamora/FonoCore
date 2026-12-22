<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\FraseGuardada;
use App\Models\User;

/**
 * Frases guardadas (HC-F5-08): las usa quien diligencia historias y tiene activos sus datos profesionales. Cada una ve,
 * crea y borra solo las suyas. No se editan: se borra y se guarda otra.
 */
class FraseGuardadaPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::DiligenciarHistoriaClinica->value) && $usuario->profesional?->activo === true;
    }

    public function view(User $usuario, FraseGuardada $frase): bool
    {
        return $this->viewAny($usuario) && $frase->profesional_id === $usuario->profesional?->id;
    }

    public function create(User $usuario): bool
    {
        return $this->viewAny($usuario);
    }

    public function update(User $usuario, FraseGuardada $frase): bool
    {
        return false;
    }

    public function delete(User $usuario, FraseGuardada $frase): bool
    {
        return $this->view($usuario, $frase);
    }

    public function restore(User $usuario, FraseGuardada $frase): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, FraseGuardada $frase): bool
    {
        return false;
    }
}
