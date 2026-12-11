<?php

namespace App\Actions\Admin\Catalogos;

use App\Models\Catalogos\Catalogo;

/**
 * Activa o desactiva una opción de cualquier catálogo (plan §4.3). Lo inactivo sale de los
 * selectores (scope activos) pero los registros que ya lo usan lo siguen mostrando.
 * Queda en la auditoría como edición de "activo".
 */
class CambiarEstadoCatalogo
{
    public function __invoke(Catalogo $opcion, bool $activo): Catalogo
    {
        if ($opcion->activo !== $activo) {
            $opcion->forceFill(['activo' => $activo])->save();
        }

        return $opcion;
    }
}
