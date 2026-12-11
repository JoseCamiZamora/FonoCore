<?php

namespace App\Actions\Pacientes;

use App\Models\Paciente;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Corrige o completa los datos de un paciente. Un registro incompleto (importado por Excel) queda
 * completo al guardar con la foto y todos los obligatorios.
 */
class ActualizarPaciente extends GuardarPaciente
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(Paciente $paciente, array $datos, ?UploadedFile $foto = null, ?UploadedFile $certificado = null): Paciente
    {
        return $this->guardar($paciente, $datos, $foto, $certificado);
    }
}
