<?php

namespace App\Livewire\Admin\Equivalencias;

use App\Actions\Admin\Equivalencias\CambiarEstadoEquivalenciaCie;
use App\Actions\Admin\Equivalencias\GuardarEquivalenciaCie;
use App\Enums\Permiso;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Cie11;
use App\Models\EquivalenciaCie;
use App\Support\Examenes\BuscadorCie;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Equivalencias CIE-10 → CIE-11 propias (HC-F3-04; decisión del 14 de diciembre de 2026). Se aprenden al cerrar
 * historias; aquí el Super admin las revisa, corrige, agrega o desactiva.
 */
#[Title('Equivalencias CIE')]
class GestionEquivalenciasCie extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    public bool $mostrarFormulario = false;

    #[Locked]
    public ?int $editandoId = null;

    public ?int $cie10Id = null;

    public ?int $cie11Id = null;

    public string $buscarCie10 = '';

    public string $buscarCie11 = '';

    public function mount(): void
    {
        $this->authorize('viewAny', EquivalenciaCie::class);
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function nueva(): void
    {
        $this->authorize('create', EquivalenciaCie::class);
        $this->reset('editandoId', 'cie10Id', 'cie11Id', 'buscarCie10', 'buscarCie11');
        $this->resetErrorBag();
        $this->mostrarFormulario = true;
    }

    public function editar(int $id): void
    {
        $equivalencia = EquivalenciaCie::findOrFail($id);
        $this->authorize('update', $equivalencia);

        $this->editandoId = $equivalencia->id;
        $this->cie10Id = $equivalencia->cie10_id;
        $this->cie11Id = $equivalencia->cie11_id;
        $this->reset('buscarCie10', 'buscarCie11');
        $this->resetErrorBag();
        $this->mostrarFormulario = true;
    }

    public function elegir(string $catalogo, int $id): void
    {
        $catalogo === 'cie10' ? $this->cie10Id = $id : $this->cie11Id = $id;
        $this->reset($catalogo === 'cie10' ? 'buscarCie10' : 'buscarCie11');
    }

    public function guardar(): void
    {
        $equivalencia = $this->editandoId ? EquivalenciaCie::findOrFail($this->editandoId) : null;
        $equivalencia ? $this->authorize('update', $equivalencia) : $this->authorize('create', EquivalenciaCie::class);
        $this->resetErrorBag();

        try {
            app(GuardarEquivalenciaCie::class)($equivalencia, ['cie10_id' => $this->cie10Id, 'cie11_id' => $this->cie11Id], auth()->user() ?? abort(403));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        $this->mostrarFormulario = false;
        session()->flash('estado', 'Equivalencia guardada.');
    }

    public function cambiarEstado(int $id, bool $activo): void
    {
        $equivalencia = EquivalenciaCie::findOrFail($id);
        $this->authorize('cambiarEstado', $equivalencia);

        app(CambiarEstadoEquivalenciaCie::class)($equivalencia, $activo);
    }

    /** @return LengthAwarePaginator<int, EquivalenciaCie> */
    #[Computed]
    public function equivalencias(): LengthAwarePaginator
    {
        $texto = mb_strtoupper(trim($this->buscar));

        return EquivalenciaCie::query()
            ->with(['cie10', 'cie11', 'usuario'])
            ->unless(auth()->user()?->can(Permiso::GestionarInactivos->value), fn ($q) => $q->where('activo', true))
            ->when($texto !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('cie10', fn ($c) => $c->where('codigo', 'like', addcslashes($texto, '\\%_').'%'))
                ->orWhereHas('cie11', fn ($c) => $c->where('codigo', 'like', addcslashes($texto, '\\%_').'%'))))
            ->orderByDesc('activo')
            ->orderBy(Cie10::select('codigo')->whereColumn('cie10.id', 'equivalencias_cie.cie10_id'))
            ->paginate((int) config('empresas.por_pagina'));
    }

    public function render(): View
    {
        return view('livewire.admin.equivalencias.gestion-equivalencias-cie', [
            'cie10' => $this->cie10Id ? Cie10::find($this->cie10Id) : null,
            'cie11' => $this->cie11Id ? Cie11::find($this->cie11Id) : null,
            'resultados10' => BuscadorCie::buscar(Cie10::class, $this->buscarCie10),
            'resultados11' => BuscadorCie::buscar(Cie11::class, $this->buscarCie11),
        ]);
    }
}
