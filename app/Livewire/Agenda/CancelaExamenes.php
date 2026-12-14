<?php

namespace App\Livewire\Agenda;

use App\Actions\Agenda\CancelarExamenes;
use App\Models\Examen;
use App\Models\Orden;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Ventana para cancelar exámenes sin cita vigente (HC-F2-02), compartida por las órdenes del paciente y los
 * pendientes. La vista incluye livewire.agenda.ventana-cancelar-examenes.
 */
trait CancelaExamenes
{
    #[Locked]
    public ?int $ordenPorCancelarId = null;

    public bool $mostrarCancelarExamenes = false;

    /** @var list<int|string> */
    public array $examenesPorCancelar = [];

    public string $motivoExamenes = '';

    /** La orden, si pertenece a lo que muestra esta pantalla; si no, 404. */
    abstract protected function ordenPropia(int $ordenId): Orden;

    abstract protected function alCancelarExamenes(): void;

    /**
     * @return Collection<int, Examen>
     */
    #[Computed]
    public function cancelables(): Collection
    {
        if ($this->ordenPorCancelarId === null) {
            return new Collection;
        }

        return $this->ordenPropia($this->ordenPorCancelarId)->examenes()->with(['tipoExamen', 'orden.paciente'])->orderBy('id')->get()
            ->filter(fn (Examen $examen) => $examen->sePuedeAgendar())
            ->values();
    }

    /** Abre la ventana con todos los exámenes de la orden que se pueden cancelar, o solo con uno marcado. */
    public function abrirCancelarExamenes(int $ordenId, ?int $examenId = null): void
    {
        $this->authorize('cancelar', Examen::class);

        $this->ordenPorCancelarId = $this->ordenPropia($ordenId)->id;
        unset($this->cancelables);
        $this->resetErrorBag();
        $this->motivoExamenes = '';
        $this->examenesPorCancelar = $examenId === null ? $this->cancelables()->modelKeys() : [$examenId];
        $this->mostrarCancelarExamenes = true;
    }

    public function cancelarExamenes(): void
    {
        $this->authorize('cancelar', Examen::class);
        abort_if($this->ordenPorCancelarId === null, 404);
        $this->resetErrorBag();

        app(CancelarExamenes::class)(
            $this->ordenPropia($this->ordenPorCancelarId),
            array_map(intval(...), $this->examenesPorCancelar),
            $this->motivoExamenes,
        );

        $this->mostrarCancelarExamenes = false;
        $this->ordenPorCancelarId = null;
        unset($this->cancelables);
        $this->alCancelarExamenes();
    }
}
