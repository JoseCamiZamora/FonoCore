<?php

namespace App\Actions\Pacientes;

use App\Models\Paciente;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Registra un paciente nuevo con todos los obligatorios de §4.2 y su foto.
 */
class RegistrarPaciente extends GuardarPaciente
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(array $datos, ?UploadedFile $foto, ?UploadedFile $certificado = null): Paciente
    {
        return $this->guardar(new Paciente, $datos, $foto, $certificado);
    }
}
