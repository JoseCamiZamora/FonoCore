<?php

namespace App\Actions\Empresas;

use App\Models\Empresa;
use Illuminate\Validation\ValidationException;

/**
 * Edita los cinco campos de una empresa. No cambia si está activa o inactiva (eso es CambiarEstadoEmpresa).
 */
class ActualizarEmpresa extends GuardarEmpresa
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(Empresa $empresa, array $datos): Empresa
    {
        return $this->guardar($empresa, $datos);
    }
}
