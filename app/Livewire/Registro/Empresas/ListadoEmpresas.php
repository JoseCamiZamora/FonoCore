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
 * Listado de empresas con búsqueda por razón social o NIT (HC-F1-02).
 * Quien tiene "inactivos.gestionar" desactiva (con deshacer) y ve la pestaña Inactivas para reactivar (HC-F1-03).
 */
#[Title('Empresas')]
class ListadoEmpresas extends Component
{
    use ConPrefijoDeArea;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    #[Url(except: 'activas')]
    public string $estado = 'activas';

    #[Locked]
    public ?int $desactivadaId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Empresa::class);
        $this->fijarPrefijoDeArea();

        if (! $this->puedeVerInactivas()) {
            $this->estado = 'activas';
        }
    }

    public function verEstado(string $estado): void
    {
        $this->estado = $estado === 'inactivas' && $this->puedeVerInactivas() ? 'inactivas' : 'activas';
        $this->desactivadaId = null;
        $this->resetPage();
    }

    public function reactivar(int $empresaId): void
    {
        $empresa = Empresa::findOrFail($empresaId);
        $this->authorize('cambiarEstado', $empresa);

        app(CambiarEstadoEmpresa::class)($empresa, true);
        session()->flash('estado', "«{$empresa->razon_social}» quedó activa de nuevo.");
    }

    /**
     * Ver y reactivar inactivas es de quien gestiona lo inactivo (HC-F1-03).
     */
    public function puedeVerInactivas(): bool
    {
        return (bool) auth()->user()?->can('cambiarEstado', new Empresa);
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
        return Empresa::query()
            ->where('activo', $this->estado === 'activas')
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
