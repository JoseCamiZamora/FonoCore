<?php

namespace App\Livewire\Registro\Ordenes;

use App\Enums\EstadoExamen;
use App\Livewire\Agenda\CancelaCitas;
use App\Livewire\Agenda\CancelaExamenes;
use App\Livewire\Agenda\SacaExamenesDeCita;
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
    use CancelaCitas, CancelaExamenes, SacaExamenesDeCita;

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
            ->with(['tipoEvaluacion', 'empresaConvenio', 'empresaUsuaria', 'examenes.tipoExamen', 'examenes.cita.profesional.usuario', 'examenes.cita.examenes', 'consentimientos'])
            ->orderByDesc('fecha')
            ->orderByDesc('consecutivo')
            ->get();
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

    protected function alCancelar(): void
    {
        $this->recargar('Cita cancelada. La hora quedó libre.');
    }

    protected function alCancelarExamenes(): void
    {
        $this->recargar('Examen cancelado.');
    }

    protected function examenPropio(int $examenId): Examen
    {
        return Examen::whereHas('orden', fn ($q) => $q->where('paciente_id', $this->paciente->id))->findOrFail($examenId);
    }

    protected function alSacarExamen(Examen $examen): void
    {
        $this->recargar($examen->estado === EstadoExamen::Aplazado ? 'Examen aplazado. Ya se puede agendar de nuevo.' : 'Examen cancelado.');
    }

    protected function ordenPropia(int $ordenId): Orden
    {
        return $this->paciente->ordenes()->findOrFail($ordenId);
    }

    /** El aviso lo muestra la ficha, que es otro componente. */
    private function recargar(string $mensaje): void
    {
        session()->flash('estado', $mensaje);
        $this->redirectRoute('pacientes.editar', ['paciente' => $this->paciente, 'seccion' => 'ordenes'], navigate: true);
    }

    protected function citaPropia(int $citaId): Cita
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
