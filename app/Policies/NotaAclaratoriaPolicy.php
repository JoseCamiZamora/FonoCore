<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\NotaAclaratoria;
use App\Models\User;

/**
 * Notas aclaratorias (HC-F3-01): contenido clínico, las ve quien ve la historia. Agregar una se autoriza con
 * ExamenPolicy::anotar; no se editan ni se borran.
 */
class NotaAclaratoriaPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerHistoriaClinica->value);
    }

    public function view(User $usuario, NotaAclaratoria $nota): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, NotaAclaratoria $nota): bool
    {
        return false;
    }

    public function delete(User $usuario, NotaAclaratoria $nota): bool
    {
        return false;
    }

    public function restore(User $usuario, NotaAclaratoria $nota): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, NotaAclaratoria $nota): bool
    {
        return false;
    }
}
