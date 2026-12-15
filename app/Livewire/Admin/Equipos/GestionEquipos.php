<?php

namespace App\Livewire\Admin\Equipos;

use App\Actions\Admin\Equipos\CambiarEstadoEquipo;
use App\Actions\Admin\Equipos\GuardarEquipo;
use App\Enums\Permiso;
use App\Models\Equipo;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Audiómetros (HC-F3-03): a la izquierda la lista, con el estado de su calibración; a la derecha el formulario para
 * crear uno o editar el elegido. Los inactivos solo los ve quien puede reactivarlos (plan §4.3).
 */
#[Title('Equipos')]
class GestionEquipos extends Component
{
    public ?int $equipoId = null;

    public bool $creando = false;

    public string $nombre = '';

    public string $serie = '';

    public string $calibrado_en = '';

    public string $vence_en = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Equipo::class);
    }

    public function nuevo(): void
    {
        $this->authorize('create', Equipo::class);
        $this->reset('equipoId', 'nombre', 'serie', 'calibrado_en', 'vence_en');
        $this->creando = true;
        $this->resetErrorBag();
    }

    public function elegir(int $id): void
    {
        $equipo = $this->equipos()->firstWhere('id', $id) ?? abort(404);
        $this->authorize('update', $equipo);

        $this->equipoId = $equipo->id;
        $this->creando = false;
        $this->nombre = $equipo->nombre;
        $this->serie = $equipo->serie;
        $this->calibrado_en = $equipo->calibrado_en->format('Y-m-d');
        $this->vence_en = $equipo->vence_en->format('Y-m-d');
        $this->resetErrorBag();
    }

    public function guardar(): void
    {
        $equipo = $this->seleccionado();
        $equipo ? $this->authorize('update', $equipo) : $this->authorize('create', Equipo::class);
        abort_if($equipo === null && ! $this->creando, 404);
        $this->resetErrorBag();

        try {
            $equipo = app(GuardarEquipo::class)($equipo, $this->only(['nombre', 'serie', 'calibrado_en', 'vence_en']));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        unset($this->equipos);
        $this->elegir($equipo->id);
        session()->flash('estado', "Equipo «{$equipo->descripcion()}» guardado.");
    }

    public function cambiarEstado(bool $activo): void
    {
        $equipo = $this->seleccionado() ?? abort(404);
        $this->authorize('cambiarEstado', $equipo);

        app(CambiarEstadoEquipo::class)($equipo, $activo);
        unset($this->equipos);
    }

    /** @return Collection<int, Equipo> */
    #[Computed]
    public function equipos(): Collection
    {
        return Equipo::query()
            ->unless(auth()->user()?->can(Permiso::GestionarInactivos->value), fn ($q) => $q->where('activo', true))
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->get();
    }

    public function seleccionado(): ?Equipo
    {
        return $this->equipoId ? $this->equipos()->firstWhere('id', $this->equipoId) : null;
    }

    public function render(): View
    {
        return view('livewire.admin.equipos.gestion-equipos', ['seleccionado' => $this->seleccionado()]);
    }
}
