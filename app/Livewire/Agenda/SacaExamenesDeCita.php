<?php

namespace App\Livewire\Agenda;

use App\Actions\Agenda\SacarExamenDeCita;
use App\Models\Examen;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Ventana para pasar a otra fecha o cancelar un examen que quedó pendiente en una cita ya empezada
 * (SacarExamenDeCita). La comparten la agenda, los pendientes y las órdenes del paciente; la vista incluye
 * livewire.agenda.ventana-sacar-examen.
 */
trait SacaExamenesDeCita
{
    #[Locked]
    public ?int $examenPorSacarId = null;

    public bool $mostrarSacarExamen = false;

    public string $destinoExamen = '';

    public string $motivoSacar = '';

    /** El examen, si pertenece a lo que muestra esta pantalla; si no, 404. */
    abstract protected function examenPropio(int $examenId): Examen;

    abstract protected function alSacarExamen(Examen $examen): void;

    #[Computed]
    public function porSacar(): ?Examen
    {
        return $this->examenPorSacarId === null ? null : $this->examenPropio($this->examenPorSacarId)->load(['tipoExamen', 'orden.paciente', 'cita']);
    }

    public function abrirSacarExamen(int $examenId): void
    {
        $examen = $this->examenPropio($examenId);
        $this->authorize('cancelar', Examen::class);

        $this->examenPorSacarId = $examen->id;
        unset($this->porSacar);
        $this->resetErrorBag();
        $this->reset('destinoExamen', 'motivoSacar');
        $this->mostrarSacarExamen = true;
    }

    public function sacarExamen(): void
    {
        $this->authorize('cancelar', Examen::class);
        $examen = $this->porSacar() ?? abort(404);
        $this->resetErrorBag();

        $examen = app(SacarExamenDeCita::class)($examen, $this->destinoExamen, $this->motivoSacar);

        $this->mostrarSacarExamen = false;
        $this->examenPorSacarId = null;
        unset($this->porSacar);
        $this->alSacarExamen($examen);
    }
}
