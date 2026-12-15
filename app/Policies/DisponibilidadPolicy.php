<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Disponibilidad;
use App\Models\User;

/**
 * Disponibilidad (HC-F2-01): la publica quien tiene "disponibilidad.gestionar" (Doctora) y sus datos
 * profesionales activos. Cada profesional ve, edita y quita solo la suya. El Registrador ve las horas libres
 * al agendar (CitaPolicy), no esta pantalla.
 */
class DisponibilidadPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::GestionarDisponibilidad->value);
    }

    public function view(User $usuario, Disponibilidad $disponibilidad): bool
    {
        return $this->viewAny($usuario) && $disponibilidad->profesional->usuario_id === $usuario->id;
    }

    public function create(User $usuario): bool
    {
        return $this->viewAny($usuario) && $usuario->profesional?->activo === true;
    }

    public function update(User $usuario, Disponibilidad $disponibilidad): bool
    {
        return $this->view($usuario, $disponibilidad) && $disponibilidad->profesional->activo;
    }

    /** Quitar un espacio sin citas; si tiene, la Acción no lo permite. */
    public function delete(User $usuario, Disponibilidad $disponibilidad): bool
    {
        return $this->update($usuario, $disponibilidad);
    }

    public function restore(User $usuario, Disponibilidad $disponibilidad): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, Disponibilidad $disponibilidad): bool
    {
        return false;
    }
}
