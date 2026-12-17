<?php

namespace App\Livewire\Registro\Empresas;

use App\Livewire\Forms\EmpresaForm;
use App\Models\Empresa;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Modelable;
use Livewire\Component;

/**
 * Selector de empresa con creación rápida (HC-F1-02), para los formularios de paciente y orden.
 *
 * Uso: <livewire:registro.empresas.selector-empresa wire:model="empresaId" etiqueta="Empresa actual" />
 * Busca solo entre las activas; si la empresa no existe, la crea en una ventana sin salir del
 * formulario padre y la deja seleccionada. Una empresa ya elegida se muestra aunque hoy esté
 * inactiva (registros viejos, plan §4.3), pero no se puede volver a elegir una inactiva.
 */
class SelectorEmpresa extends Component
{
    #[Modelable]
    public ?int $empresaId = null;

    #[Locked]
    public string $etiqueta = 'Empresa';

    /** Solo marca el campo con asterisco: lo exige quien guarda. */
    #[Locked]
    public bool $obligatorio = false;

    public string $buscar = '';

    public bool $mostrarCrear = false;

    public EmpresaForm $form;

    public function mount(): void
    {
        $this->authorize('viewAny', Empresa::class);
    }

    /**
     * @return Collection<int, Empresa>
     */
    #[Computed]
    public function resultados(): Collection
    {
        if (mb_strlen(trim($this->buscar)) < 2) {
            return new Collection;
        }

        return Empresa::activas()
            ->buscar($this->buscar)
            ->orderBy('razon_social')
            ->limit((int) config('empresas.resultados_buscador'))
            ->get();
    }

    #[Computed]
    public function seleccionada(): ?Empresa
    {
        return $this->empresaId ? Empresa::find($this->empresaId) : null;
    }

    public function elegir(int $empresaId): void
    {
        $empresa = Empresa::activas()->findOrFail($empresaId);
        $this->authorize('view', $empresa);

        $this->seleccionar($empresa);
    }

    public function quitar(): void
    {
        $this->empresaId = null;
    }

    /**
     * Abre la ventana y aprovecha lo que ya se buscó: dígitos van al NIT, texto a la razón social.
     */
    public function abrirCrear(): void
    {
        $this->authorize('create', Empresa::class);

        $this->form->reset();
        $this->resetValidation();

        $buscado = trim($this->buscar);
        $digitos = str_replace(['.', ' '], '', $buscado);
        ctype_digit($digitos) ? $this->form->nit = $digitos : $this->form->razon_social = $buscado;

        $this->mostrarCrear = true;
    }

    public function crear(): void
    {
        $this->authorize('create', Empresa::class);

        $this->seleccionar($this->form->guardar());
        $this->form->reset();
        $this->mostrarCrear = false;
    }

    public function render(): View
    {
        return view('livewire.registro.empresas.selector-empresa');
    }

    private function seleccionar(Empresa $empresa): void
    {
        $this->empresaId = $empresa->id;
        $this->buscar = '';
        unset($this->seleccionada, $this->resultados);
    }
}
