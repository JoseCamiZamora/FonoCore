<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Examen;
use App\Models\User;

/**
 * Exámenes (HC-F1-05). En esta fase solo se ven en la lista de órdenes del paciente (tipo y estado,
 * sin contenido clínico): los ve quien ve pacientes. Se crean solo con su orden (CrearOrden).
 *
 * Agendar se autoriza con CitaPolicy (HC-F2-01); abrir, diligenciar o cerrar la HC (F3) agregan aquí sus permisos. Un examen nunca se
 * borra, y uno Cerrado nunca se edita (CLAUDE.md, regla 1).
 */
class ExamenPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerPacientes->value);
    }

    public function view(User $usuario, Examen $examen): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, Examen $examen): bool
    {
        return false;
    }

    /** Cancelar exámenes sin cita vigente (HC-F2-02): los mismos que agendan y cancelan citas. */
    public function cancelar(User $usuario): bool
    {
        return $this->viewAny($usuario) && $usuario->can(Permiso::GestionarAgenda->value);
    }

    public function delete(User $usuario, Examen $examen): bool
    {
        return false;
    }

    public function restore(User $usuario, Examen $examen): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, Examen $examen): bool
    {
        return false;
    }
}
