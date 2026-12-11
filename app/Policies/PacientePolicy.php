<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Paciente;
use App\Models\User;

/**
 * Pacientes (HC-F1-04).
 *
 * - Ver, buscar y ver la foto o el certificado: "pacientes.ver" (Registrador y profesional).
 * - Registrar y editar: "pacientes.gestionar".
 * - El Super admin y la Empresa no ven pacientes.
 * - Borrar: nunca; tampoco se desactivan (plan §4.3).
 */
class PacientePolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerPacientes->value);
    }

    public function view(User $usuario, Paciente $paciente): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return $this->viewAny($usuario) && $usuario->can(Permiso::GestionarPacientes->value);
    }

    public function update(User $usuario, Paciente $paciente): bool
    {
        return $this->create($usuario);
    }

    public function verArchivos(User $usuario, Paciente $paciente): bool
    {
        return $this->view($usuario, $paciente);
    }

    public function delete(User $usuario, Paciente $paciente): bool
    {
        return false;
    }

    public function restore(User $usuario, Paciente $paciente): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, Paciente $paciente): bool
    {
        return false;
    }
}
