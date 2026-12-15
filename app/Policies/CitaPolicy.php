<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Cita;
use App\Models\User;

/**
 * Citas (HC-F2-01). Las ve quien ve la agenda; las pone, cambia de hora y cancela quien tiene
 * "agenda.gestionar": el Registrador y la Doctora (decisión del 10 de diciembre de 2026). No se borran.
 * En la pantalla de la agenda, sin "agenda.ver_todas" cada profesional ve solo las suyas.
 */
class CitaPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerAgenda->value);
    }

    public function view(User $usuario, Cita $cita): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return $this->viewAny($usuario) && $usuario->can(Permiso::GestionarAgenda->value);
    }

    /** Cambiar de hora o cancelar. */
    public function update(User $usuario, Cita $cita): bool
    {
        return $this->create($usuario);
    }

    public function delete(User $usuario, Cita $cita): bool
    {
        return false;
    }

    public function restore(User $usuario, Cita $cita): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, Cita $cita): bool
    {
        return false;
    }
}
