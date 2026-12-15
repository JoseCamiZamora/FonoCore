<?php

namespace App\Livewire\Registro\Pacientes;

use App\Models\Paciente;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Listado y búsqueda de pacientes por nombre o documento, sin tildes (HC-F1-04).
 * Los pacientes no se desactivan (plan §4.3): no hay pestañas de activos e inactivos.
 */
#[Title('Pacientes')]
class ListadoPacientes extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    /** Solo pacientes con registro incompleto (importados por Excel sin foto ni todos los obligatorios; HC-F1-07). */
    #[Url(except: false)]
    public bool $incompletos = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Paciente::class);
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function updatedIncompletos(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function totalIncompletos(): int
    {
        return Paciente::query()->where('registro_completo', false)->count();
    }

    /**
     * @return LengthAwarePaginator<int, Paciente>
     */
    #[Computed]
    public function pacientes(): LengthAwarePaginator
    {
        return Paciente::query()
            ->with(['tipoDocumento', 'empresa'])
            ->buscar($this->buscar)
            ->when($this->incompletos, fn ($q) => $q->where('registro_completo', false))
            ->orderBy('primer_apellido')
            ->orderBy('segundo_apellido')
            ->orderBy('primer_nombre')
            ->paginate((int) config('registro.pacientes_por_pagina'));
    }

    public function render(): View
    {
        return view('livewire.registro.pacientes.listado-pacientes');
    }
}
