<?php

namespace App\Livewire\Registro\Ordenes;

use App\Actions\Agenda\CancelarCita;
use App\Models\Cita;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Paciente;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Órdenes de un paciente, en la pestaña "Órdenes" de su ficha (HC-F1-05). Muestra cada orden con sus
 * exámenes, el estado de cada uno y su cita, sin contenido clínico. La ven el Registrador y la Doctora.
 * Desde aquí se agenda, se cambia de hora o se cancela una cita (HC-F2-01).
 */
class OrdenesPaciente extends Component
{
    #[Locked]
    public Paciente $paciente;

    /** Cita que se está cancelando. */
    #[Locked]
    public ?int $cancelandoId = null;

    public bool $mostrarCancelar = false;

    public string $destino = '';

    public string $motivo = '';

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
            ->with(['tipoEvaluacion', 'empresaConvenio', 'empresaUsuaria', 'examenes.tipoExamen', 'examenes.cita.profesional.usuario', 'examenes.cita.examenes', 'consentimientos'])
            ->orderByDesc('fecha')
            ->orderByDesc('consecutivo')
            ->get();
    }

    #[Computed]
    public function cancelando(): ?Cita
    {
        return $this->cancelandoId ? $this->citaDelPaciente($this->cancelandoId) : null;
    }

    /**
     * Exámenes de una orden agrupados por cita; los que no tienen van juntos.
     *
     * @return list<array{cita: Cita|null, examenes: Collection<int, Examen>}>
     */
    public function porCita(Orden $orden): array
    {
        return $orden->examenes->sortBy('id')->groupBy('cita_id')
            ->map(fn (Collection $examenes) => ['cita' => $examenes->first()?->cita, 'examenes' => $examenes])
            ->values()
            ->all();
    }

    public function abrirCancelar(int $citaId): void
    {
        $this->authorize('update', $this->citaDelPaciente($citaId));

        $this->resetErrorBag();
        $this->reset('destino', 'motivo');
        $this->cancelandoId = $citaId;
        $this->mostrarCancelar = true;
    }

    public function cancelarCita(): void
    {
        $cita = $this->cancelando();
        abort_if($cita === null, 404);
        $this->authorize('update', $cita);
        $this->resetErrorBag();

        app(CancelarCita::class)($cita, $this->destino, $this->motivo);

        session()->flash('estado', 'Cita cancelada. La hora quedó libre.');
        $this->redirectRoute('pacientes.editar', ['paciente' => $this->paciente, 'seccion' => 'ordenes'], navigate: true);
    }

    private function citaDelPaciente(int $citaId): Cita
    {
        return Cita::whereHas('orden', fn ($q) => $q->where('paciente_id', $this->paciente->id))
            ->with('examenes.tipoExamen')
            ->findOrFail($citaId);
    }

    public function render(): View
    {
        return view('livewire.registro.ordenes.ordenes-paciente');
    }
}
