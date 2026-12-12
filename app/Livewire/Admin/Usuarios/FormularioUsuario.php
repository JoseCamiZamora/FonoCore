<?php

namespace App\Livewire\Admin\Usuarios;

use App\Enums\Permiso;
use App\Livewire\Forms\UsuarioForm;
use App\Models\User;
use App\Support\Usuarios\DatosUsuario;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Crear o editar un usuario (HC-F1-03). Al crearlo se le envía el enlace para crear su contraseña.
 */
class FormularioUsuario extends Component
{
    public UsuarioForm $form;

    public function mount(?User $usuario = null): void
    {
        if ($usuario?->exists) {
            $this->authorize('update', $usuario);
            $this->form->cargar($usuario);

            return;
        }

        $this->authorize('create', User::class);
    }

    public function updatedFormRoles(): void
    {
        // Livewire no dice cuál casilla cambió: se toma la última marcada.
        $ultimo = end($this->form->roles);

        if (is_string($ultimo)) {
            $this->form->ajustarRoles($ultimo);
        }
    }

    public function guardar(): void
    {
        $this->form->usuario
            ? $this->authorize('update', $this->form->usuario)
            : $this->authorize('create', User::class);

        // La validación la hace la Acción: los errores del intento anterior se limpian aquí.
        $this->resetErrorBag();

        $nuevo = $this->form->usuario === null;
        $usuario = $this->form->guardar();

        session()->flash('estado', $nuevo
            ? "Usuario creado. Enviamos a {$usuario->email} el enlace para crear su contraseña."
            : "Usuario «{$usuario->name}» guardado.");

        $this->redirectRoute('admin.usuarios.index', navigate: true);
    }

    public function render(): View
    {
        $editando = $this->form->usuario !== null;

        return view('livewire.admin.usuarios.formulario-usuario', [
            'editando' => $editando,
            'opcionesDeRoles' => DatosUsuario::opcionesDeRoles(),
            'firmaHistorias' => DatosUsuario::otorgan($this->form->roles, Permiso::DiligenciarHistoriaClinica),
        ])->title($editando ? 'Editar usuario' : 'Nuevo usuario');
    }
}
