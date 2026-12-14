<?php

namespace App\Livewire\Agenda;

use App\Actions\Agenda\CancelarCita;
use App\Models\Cita;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Ventana para cancelar una cita con su motivo (HC-F2-01), compartida por las órdenes del paciente y la agenda.
 * La vista incluye livewire.agenda.ventana-cancelar. Cada pantalla decide qué citas alcanza (citaPropia) y qué
 * hace al terminar (alCancelar).
 */
trait CancelaCitas
{
    #[Locked]
    public ?int $cancelandoId = null;

    public bool $mostrarCancelar = false;

    public string $destino = '';

    public string $motivo = '';

    /** La cita, si pertenece a lo que muestra esta pantalla; si no, 404. */
    abstract protected function citaPropia(int $citaId): Cita;

    abstract protected function alCancelar(): void;

    #[Computed]
    public function cancelando(): ?Cita
    {
        return $this->cancelandoId ? $this->citaPropia($this->cancelandoId) : null;
    }

    public function abrirCancelar(int $citaId): void
    {
        $this->authorize('update', $this->citaPropia($citaId));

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

        $this->mostrarCancelar = false;
        $this->cancelandoId = null;
        unset($this->cancelando);
        $this->alCancelar();
    }
}
