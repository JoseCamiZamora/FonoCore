<?php

namespace App\Livewire\Registro\Empresas;

use App\Actions\Empresas\CambiarEstadoEmpresa;
use App\Models\Empresa;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Listado de empresas activas con búsqueda por razón social o NIT (HC-F1-02).
 * Desactivar solo aparece a quien tiene "inactivos.gestionar"; se puede deshacer al momento.
 */
#[Title('Empresas')]
class ListadoEmpresas extends Component
{
    use ConPrefijoDeArea;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    #[Locked]
    public ?int $desactivadaId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Empresa::class);
        $this->fijarPrefijoDeArea();
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function desactivar(int $empresaId): void
    {
        $empresa = Empresa::findOrFail($empresaId);
        $this->authorize('cambiarEstado', $empresa);

        app(CambiarEstadoEmpresa::class)($empresa, false);
        $this->desactivadaId = $empresa->id;
    }

    public function deshacer(): void
    {
        $empresa = Empresa::findOrFail($this->desactivadaId);
        $this->authorize('cambiarEstado', $empresa);

        app(CambiarEstadoEmpresa::class)($empresa, true);
        $this->desactivadaId = null;
    }

    /**
     * @return LengthAwarePaginator<int, Empresa>
     */
    #[Computed]
    public function empresas(): LengthAwarePaginator
    {
        return Empresa::activas()
            ->buscar($this->buscar)
            ->orderBy('razon_social')
            ->paginate((int) config('empresas.por_pagina'));
    }

    #[Computed]
    public function desactivada(): ?Empresa
    {
        return $this->desactivadaId ? Empresa::find($this->desactivadaId) : null;
    }

    public function render(): View
    {
        return view('livewire.registro.empresas.listado-empresas');
    }
}
