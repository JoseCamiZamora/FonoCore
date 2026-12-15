<?php

namespace App\Policies;

use App\Enums\EstadoExamen;
use App\Enums\Permiso;
use App\Models\Examen;
use App\Models\User;

/**
 * Exámenes (HC-F1-05). El tipo y el estado los ve quien ve pacientes; el contenido clínico, solo quien tiene
 * "hc.ver" (verClinico). Se crean solo con su orden (CrearOrden) y agendar se autoriza con CitaPolicy (HC-F2-01).
 *
 * La historia la diligencia y la cierra la profesional a la que se le asignó el examen, si sus datos
 * profesionales están activos (HC-F3-01). Un examen nunca se borra, y uno Cerrado nunca se edita (CLAUDE.md,
 * regla 1): se le agregan notas aclaratorias.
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

    /** Ver la historia clínica: cualquier profesional, para consultar los exámenes anteriores del trabajador. */
    public function verClinico(User $usuario, Examen $examen): bool
    {
        return $usuario->can(Permiso::VerHistoriaClinica->value);
    }

    /** Abrir, diligenciar y cerrar la historia. */
    public function diligenciar(User $usuario, Examen $examen): bool
    {
        return $this->atiende($usuario)
            && $examen->profesional_id === $usuario->profesional?->id
            && in_array($examen->estado, [EstadoExamen::Asignado, EstadoExamen::EnProceso], true);
    }

    /** Agregar una nota aclaratoria: también otra profesional, por si quien cerró la historia ya no está. */
    public function anotar(User $usuario, Examen $examen): bool
    {
        return $this->atiende($usuario) && $examen->estado === EstadoExamen::Cerrado;
    }

    private function atiende(User $usuario): bool
    {
        return $usuario->can(Permiso::DiligenciarHistoriaClinica->value) && $usuario->profesional?->activo === true;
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
