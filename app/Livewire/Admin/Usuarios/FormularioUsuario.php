<?php

namespace App\Livewire\Admin\Usuarios;

use App\Enums\Permiso;
use App\Livewire\Forms\UsuarioForm;
use App\Models\User;
use App\Support\Usuarios\DatosUsuario;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Crear o editar un usuario (HC-F1-03). El Super admin le pone la contraseña; no se envía correo.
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

        try {
            $usuario = $this->form->guardar();
        } finally {
            // La contraseña no se devuelve al navegador, ni siquiera si la validación falla.
            $this->form->reset('password', 'password_confirmation');
        }

        session()->flash('estado', $nuevo
            ? "Usuario creado. Entregue a {$usuario->name} su correo y su contraseña; puede cambiarla en Ajustes."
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
