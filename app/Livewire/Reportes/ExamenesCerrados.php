<?php

namespace App\Livewire\Reportes;

use App\Models\Catalogos\TipoExamen;
use App\Models\Cita;
use App\Models\Empresa;
use App\Models\Examen;
use App\Support\Reportes\FiltroExamenesCerrados;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Exámenes cerrados por fecha, convenio y empresa (HC-F5-02; maqueta aprobada el 15 de diciembre de 2026), para uso
 * interno. No muestra resultados ni contenido clínico. El Excel sale con los mismos filtros.
 */
#[Title('Exámenes cerrados')]
class ExamenesCerrados extends Component
{
    use WithPagination;

    public string $desde = '';

    public string $hasta = '';

    public string $convenio = '';

    public string $usuaria = '';

    public string $examen = '';

    /** @var array<string, string> Los filtros de la última búsqueda: los que se ven y los que se exportan. */
    #[Locked]
    public array $aplicados = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Cita::class);
        $this->authorize('viewAny', Examen::class);
        $this->limpiar();
    }

    public function buscar(): void
    {
        $this->validate(FiltroExamenesCerrados::reglas(), ['hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.']);
        $this->aplicados = array_filter($this->only('desde', 'hasta', 'convenio', 'usuaria', 'examen'), fn (string $v) => $v !== '');
        $this->resetPage();
    }

    /** Lo del mes en curso. */
    public function limpiar(): void
    {
        $this->reset('convenio', 'usuaria', 'examen');
        $this->desde = today()->startOfMonth()->format('Y-m-d');
        $this->hasta = today()->format('Y-m-d');
        $this->buscar();
    }

    /** @return LengthAwarePaginator<int, Examen> */
    #[Computed]
    public function examenes(): LengthAwarePaginator
    {
        return FiltroExamenesCerrados::desde($this->aplicados)->consulta()->paginate((int) config('clinico.ordenes_por_pagina'));
    }

    public function render(): View
    {
        return view('livewire.reportes.examenes-cerrados', [
            // El enlace a la historia sale solo para quien puede abrirla; el listado no muestra nada clínico.
            'veClinico' => auth()->user()?->can('verClinico', new Examen) === true,
            'convenios' => Empresa::conOrdenes('empresa_convenio_id')->get(),
            'usuarias' => Empresa::conOrdenes('empresa_usuaria_id')->get(),
            'tiposExamen' => TipoExamen::orderBy('orden')->orderBy('nombre')->get(),
        ]);
    }
}
