<?php

namespace App\Livewire\Forms;

use App\Actions\Ordenes\CrearOrden;
use App\Models\Orden;
use App\Models\Paciente;
use App\Support\Ordenes\DatosOrden;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Campos de la orden (HC-F1-05). Las reglas viven en DatosOrden y las aplica CrearOrden; aquí solo se
 * guardan los valores de la pantalla y se pasan los errores a cada campo ("form.<campo>").
 */
class OrdenForm extends Form
{
    public string $fecha = '';

    public int|string|null $tipo_evaluacion_id = null;

    /** @var list<int|string> */
    public array $examenes = [];

    public ?int $empresa_convenio_id = null;

    public bool $otra_empresa_usuaria = false;

    public ?int $empresa_usuaria_id = null;

    public string $cargo = '';

    public string $descripcion_cargo = '';

    public string $area = '';

    public int|string|null $turno_id = null;

    public int|string|null $rango_salarial_id = null;

    public int|string|null $fuente_exposicion_id = null;

    public bool $requiere_acompanante = false;

    public string $acompanante_nombre = '';

    public string $acompanante_documento = '';

    public string $acompanante_parentesco = '';

    public string $acompanante_telefono = '';

    public bool $responsable_es_otro = false;

    public string $responsable_nombre = '';

    public string $responsable_documento = '';

    public string $responsable_parentesco = '';

    public string $responsable_telefono = '';

    /**
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        return $this->only(DatosOrden::CAMPOS);
    }

    /**
     * @throws ValidationException
     */
    public function guardar(Paciente $paciente): Orden
    {
        try {
            return app(CrearOrden::class)($paciente, $this->datos());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())
                    ->mapWithKeys(fn (array $mensajes, string $campo) => [
                        ($campo === 'paciente' ? $campo : "form.{$campo}") => $mensajes,
                    ])
                    ->all()
            );
        }
    }
}
