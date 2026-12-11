<?php

namespace App\Actions\Empresas;

use App\Models\Empresa;

/**
 * Activa o desactiva una empresa (plan §4.3). Nunca la borra: lo que ya la usa la sigue mostrando.
 * El cambio queda en la auditoría como edición de "activo".
 */
class CambiarEstadoEmpresa
{
    public function __invoke(Empresa $empresa, bool $activa): Empresa
    {
        if ($empresa->activo !== $activa) {
            $empresa->forceFill(['activo' => $activa])->save();
        }

        return $empresa;
    }
}
