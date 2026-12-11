<?php

namespace App\Livewire\Forms;

use App\Actions\Empresas\ActualizarEmpresa;
use App\Actions\Empresas\CrearEmpresa;
use App\Models\Empresa;
use App\Support\Empresas\DatosEmpresa;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Formulario de los cinco campos de una empresa. Lo usan la pantalla de crear/editar
 * y la ventana de creación rápida. Las reglas vienen de DatosEmpresa; guardar lo hacen las Acciones.
 */
class EmpresaForm extends Form
{
    public ?Empresa $empresa = null;

    public string $razon_social = '';

    public string $nit = '';

    public string $representante_legal = '';

    public string $telefono = '';

    public string $direccion = '';

    public function cargar(Empresa $empresa): void
    {
        $this->empresa = $empresa;
        $this->fill($empresa->only(DatosEmpresa::CAMPOS));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return DatosEmpresa::reglas($this->empresa);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return DatosEmpresa::mensajes();
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return DatosEmpresa::atributos();
    }

    /**
     * Limpia lo escrito (espacios, puntos del NIT), valida y guarda con la Acción que corresponda.
     *
     * @throws ValidationException
     */
    public function guardar(): Empresa
    {
        $this->fill(DatosEmpresa::normalizar($this->only(DatosEmpresa::CAMPOS)));
        $this->validate();

        $datos = $this->only(DatosEmpresa::CAMPOS);

        try {
            return $this->empresa
                ? app(ActualizarEmpresa::class)($this->empresa, $datos)
                : app(CrearEmpresa::class)($datos);
        } catch (ValidationException $e) {
            // La Acción valida otra vez (p. ej. dos personas con el mismo NIT a la vez): sus errores
            // vienen sin el prefijo "form." y se le agrega para que salgan bajo cada campo.
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn (array $mensajes, string $campo) => ["form.{$campo}" => $mensajes])->all()
            );
        }
    }

    /**
     * Otra empresa que ya tiene el NIT escrito, para ofrecer abrirla en vez de duplicarla.
     */
    public function empresaConMismoNit(): ?Empresa
    {
        $nit = DatosEmpresa::normalizar(['nit' => $this->nit])['nit'];

        if ($nit === '') {
            return null;
        }

        return Empresa::query()
            ->where('nit', $nit)
            ->when($this->empresa, fn ($q) => $q->whereKeyNot($this->empresa->id))
            ->first();
    }
}
