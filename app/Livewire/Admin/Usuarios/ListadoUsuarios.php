<?php

namespace App\Livewire\Admin\Usuarios;

use App\Actions\Admin\Usuarios\CambiarEstadoUsuario;
use App\Actions\Admin\Usuarios\EnviarEnlaceBienvenida;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Usuarios del sistema con pestañas Activos | Inactivos (HC-F1-03). Nada se borra.
 */
#[Title('Usuarios')]
class ListadoUsuarios extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    #[Url(except: 'activos')]
    public string $estado = 'activos';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);

        if ($this->estado !== 'activos' && ! $this->puedeVerInactivos()) {
            $this->estado = 'activos';
        }
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function verEstado(string $estado): void
    {
        $this->estado = $estado === 'inactivos' && $this->puedeVerInactivos() ? 'inactivos' : 'activos';
        $this->resetPage();
    }

    public function cambiarEstado(int $usuarioId, bool $activo): void
    {
        $usuario = User::findOrFail($usuarioId);
        $this->authorize('cambiarEstado', $usuario);

        try {
            /** @var User $editor */
            $editor = auth()->user();
            app(CambiarEstadoUsuario::class)($editor, $usuario, $activo);
        } catch (ValidationException $e) {
            $this->addError('estado', collect($e->errors())->flatten()->first());

            return;
        }

        session()->flash('estado', $activo ? "«{$usuario->name}» quedó activo." : "«{$usuario->name}» quedó inactivo y perdió su sesión.");
    }

    public function reenviarEnlace(int $usuarioId): void
    {
        $usuario = User::findOrFail($usuarioId);
        $this->authorize('update', $usuario);

        app(EnviarEnlaceBienvenida::class)($usuario);
        session()->flash('estado', "Se envió a {$usuario->email} un enlace nuevo para crear la contraseña.");
    }

    public function puedeVerInactivos(): bool
    {
        return (bool) auth()->user()?->can('cambiarEstado', new User);
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function usuarios(): LengthAwarePaginator
    {
        $texto = trim($this->buscar);

        return User::query()
            ->with(['roles', 'empresa'])
            ->where('activo', $this->estado === 'activos')
            ->when($texto !== '', function (Builder $q) use ($texto) {
                $patron = '%'.addcslashes($texto, '\\%_').'%';
                $q->where(fn (Builder $q) => $q
                    ->whereRaw('f_unaccent(lower(name)) like f_unaccent(lower(?))', [$patron])
                    ->orWhere('email', 'ilike', $patron));
            })
            ->orderBy('name')
            ->paginate((int) config('empresas.por_pagina'));
    }

    /**
     * @return array{activos: int, inactivos: int}
     */
    #[Computed]
    public function conteos(): array
    {
        return [
            'activos' => User::where('activo', true)->count(),
            'inactivos' => User::where('activo', false)->count(),
        ];
    }

    public function render(): View
    {
        return view('livewire.admin.usuarios.listado-usuarios');
    }
}
