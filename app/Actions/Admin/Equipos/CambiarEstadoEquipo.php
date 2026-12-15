<?php

namespace App\Actions\Admin\Equipos;

use App\Models\Equipo;

/**
 * Activa o desactiva un audiómetro (plan §4.3). Uno inactivo no se ofrece en historias nuevas; las que ya lo
 * usaron lo conservan.
 */
class CambiarEstadoEquipo
{
    public function __invoke(Equipo $equipo, bool $activo): Equipo
    {
        if ($equipo->activo !== $activo) {
            $equipo->forceFill(['activo' => $activo])->save();
        }

        return $equipo;
    }
}
