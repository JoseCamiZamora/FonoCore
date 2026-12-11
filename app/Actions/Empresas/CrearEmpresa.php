<?php

namespace App\Actions\Empresas;

use App\Models\Empresa;
use Illuminate\Validation\ValidationException;

/**
 * Crea una empresa activa con sus cinco campos.
 */
class CrearEmpresa extends GuardarEmpresa
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(array $datos): Empresa
    {
        return $this->guardar(new Empresa, $datos);
    }
}
