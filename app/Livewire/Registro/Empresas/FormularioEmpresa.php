<?php

namespace App\Livewire\Registro\Empresas;

use App\Livewire\Forms\EmpresaForm;
use App\Models\Empresa;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Crear o editar una empresa (HC-F1-02). Una empresa inactiva solo la edita el Super admin.
 */
class FormularioEmpresa extends Component
{
    use ConPrefijoDeArea;

    public EmpresaForm $form;

    public function mount(?Empresa $empresa = null): void
    {
        $this->fijarPrefijoDeArea();

        if ($empresa?->exists) {
            $this->authorize('update', $empresa);
            $this->form->cargar($empresa);

            return;
        }

        $this->authorize('create', Empresa::class);
    }

    public function guardar(): void
    {
        $this->form->empresa
            ? $this->authorize('update', $this->form->empresa)
            : $this->authorize('create', Empresa::class);

        $empresa = $this->form->guardar();

        session()->flash('estado', "Empresa «{$empresa->razon_social}» guardada.");
        $this->redirectRoute($this->rutaEmpresas('index'), navigate: true);
    }

    public function render(): View
    {
        $editando = $this->form->empresa !== null;
        $otra = $this->getErrorBag()->has('form.nit') ? $this->form->empresaConMismoNit() : null;

        return view('livewire.registro.empresas.formulario-empresa', [
            'editando' => $editando,
            'empresaConMismoNit' => $otra,
            'puedeAbrirla' => $otra !== null && auth()->user()?->can('update', $otra),
            'rutaListado' => route($this->rutaEmpresas('index')),
        ])->title($editando ? 'Editar empresa' : 'Nueva empresa');
    }
}
