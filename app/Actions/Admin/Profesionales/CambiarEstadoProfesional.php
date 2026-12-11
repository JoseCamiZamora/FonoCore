<?php

namespace App\Actions\Admin\Profesionales;

use App\Models\Profesional;

/**
 * Activa o desactiva a una profesional (plan §4.3). Una inactiva no recibe citas nuevas (F2);
 * sus historias y firmas se conservan.
 */
class CambiarEstadoProfesional
{
    public function __invoke(Profesional $profesional, bool $activo): Profesional
    {
        if ($profesional->activo !== $activo) {
            $profesional->forceFill(['activo' => $activo])->save();
        }

        return $profesional;
    }
}
