<?php

namespace App\Livewire\Registro\Ordenes;

use App\Models\Orden;
use App\Models\Paciente;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Órdenes de un paciente, en la pestaña "Órdenes" de su ficha (HC-F1-05). Muestra cada orden con sus
 * exámenes y el estado de cada uno, sin contenido clínico. La ven el Registrador y la Doctora.
 */
class OrdenesPaciente extends Component
{
    #[Locked]
    public Paciente $paciente;

    public function mount(Paciente $paciente): void
    {
        $this->authorize('viewAny', Orden::class);
        $this->paciente = $paciente;
    }

    /**
     * @return Collection<int, Orden>
     */
    #[Computed]
    public function ordenes(): Collection
    {
        return $this->paciente->ordenes()
            ->with(['tipoEvaluacion', 'empresaConvenio', 'empresaUsuaria', 'examenes.tipoExamen', 'consentimientos'])
            ->orderByDesc('fecha')
            ->orderByDesc('consecutivo')
            ->get();
    }

    public function render(): View
    {
        return view('livewire.registro.ordenes.ordenes-paciente');
    }
}
