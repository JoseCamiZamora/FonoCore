<?php

namespace App\Livewire\Forms;

use App\Actions\Admin\Usuarios\ActualizarUsuario;
use App\Actions\Admin\Usuarios\CrearUsuario;
use App\Models\User;
use App\Support\Usuarios\DatosUsuario;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Formulario de usuario (HC-F1-03): nombre, correo, roles, empresa del portal y contraseña
 * (obligatoria al crear; al editar, vacía no la cambia).
 * Las reglas vienen de DatosUsuario; guardar lo hacen las Acciones.
 */
class UsuarioForm extends Form
{
    public ?User $usuario = null;

    public string $name = '';

    public string $email = '';

    /** @var list<string> */
    public array $roles = [];

    public ?int $empresa_id = null;

    public string $password = '';

    public string $password_confirmation = '';

    public function cargar(User $usuario): void
    {
        $this->usuario = $usuario;
        $this->name = $usuario->name;
        $this->email = $usuario->email;
        $this->roles = $usuario->getRoleNames()->values()->all();
        $this->empresa_id = $usuario->empresa_id;
    }

    /**
     * El rol Empresa va solo: al marcarlo se quitan los demás; al marcar otro se quita Empresa.
     */
    public function ajustarRoles(string $marcado): void
    {
        $empresa = DatosUsuario::rolEmpresa();

        if (! in_array($marcado, $this->roles, true)) {
            return;
        }

        $this->roles = $marcado === $empresa
            ? [$empresa]
            : array_values(array_diff($this->roles, [$empresa]));

        if (! in_array($empresa, $this->roles, true)) {
            $this->empresa_id = null;
        }
    }

    public function esEmpresa(): bool
    {
        return in_array(DatosUsuario::rolEmpresa(), $this->roles, true);
    }

    /**
     * @throws ValidationException
     */
    public function guardar(): User
    {
        $datos = $this->only(['name', 'email', 'roles', 'empresa_id', 'password', 'password_confirmation']);

        try {
            return $this->usuario
                ? app(ActualizarUsuario::class)($this->usuario, $datos)
                : app(CrearUsuario::class)($datos);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn (array $mensajes, string $campo) => ['form.'.$campo => $mensajes])->all()
            );
        }
    }
}
