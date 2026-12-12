<?php

namespace App\Livewire\Forms;

use App\Actions\Pacientes\ActualizarPaciente;
use App\Actions\Pacientes\RegistrarPaciente;
use App\Models\Paciente;
use App\Support\Pacientes\DatosPaciente;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Campos del paciente (plan §4.2). Las reglas viven en DatosPaciente y se aplican en las Acciones,
 * que validan campos y archivos juntos: así el formulario muestra todos los errores de una vez,
 * incluidos los de la foto y el certificado.
 */
class PacienteForm extends Form
{
    public ?Paciente $paciente = null;

    public int|string|null $tipo_documento_id = null;

    public string $numero_documento = '';

    public string $primer_nombre = '';

    public string $segundo_nombre = '';

    public string $primer_apellido = '';

    public string $segundo_apellido = '';

    public int|string|null $sexo_id = null;

    public int|string|null $nacionalidad_id = null;

    public string $fecha_nacimiento = '';

    public int|string|null $municipio_id = null;

    public string $direccion = '';

    public string $zona = '';

    public string $telefono = '';

    public string $telefono_secundario = '';

    public string $correo = '';

    public int|string|null $eps_id = null;

    public int|string|null $arl_id = null;

    public int|string|null $afp_id = null;

    public int|string|null $identidad_genero_id = null;

    public int|string|null $grupo_etnico_id = null;

    public int|string|null $estado_civil_id = null;

    public int|string|null $nivel_educativo_id = null;

    public int|string|null $cuoc_id = null;

    public string $composicion_familiar = '';

    public bool $tiene_discapacidad = false;

    public int|string|null $empresa_id = null;

    public bool $es_independiente = false;

    public function cargar(Paciente $paciente): void
    {
        $this->paciente = $paciente;

        foreach (DatosPaciente::CAMPOS as $campo) {
            $valor = $paciente->getAttribute($campo);

            $this->{$campo} = match (true) {
                $campo === 'fecha_nacimiento' => $paciente->fecha_nacimiento?->format('Y-m-d') ?? '',
                $campo === 'zona' => $paciente->zona->value ?? '',
                is_string($this->{$campo}) => (string) $valor,
                default => $valor,
            };
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        return $this->only(DatosPaciente::CAMPOS);
    }

    /**
     * Guarda con la Acción que corresponda. Los errores de los campos se muestran bajo cada campo
     * ("form.<campo>"); los de la foto y el certificado, bajo sus propios controles.
     *
     * @throws ValidationException
     */
    public function guardar(?UploadedFile $foto, ?UploadedFile $certificado): Paciente
    {
        try {
            return $this->paciente
                ? app(ActualizarPaciente::class)($this->paciente, $this->datos(), $foto, $certificado)
                : app(RegistrarPaciente::class)($this->datos(), $foto, $certificado);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())
                    ->mapWithKeys(fn (array $mensajes, string $campo) => [
                        (in_array($campo, ['foto', 'certificado'], true) ? $campo : "form.{$campo}") => $mensajes,
                    ])
                    ->all()
            );
        }
    }
}
