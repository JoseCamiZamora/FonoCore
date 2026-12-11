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

    public function mount(): void
    {
        $this->authorize('viewAny', Paciente::class);
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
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
