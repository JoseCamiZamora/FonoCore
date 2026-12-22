<?php

namespace App\Livewire\Agenda;

use App\Actions\Agenda\MarcarNoSePresento;
use App\Models\Cita;

/** Marcar que el trabajador no llegó: desde la agenda y desde las citas por resolver de Inicio (F5-11). */
trait MarcaNoSePresento
{
    /** La cita, si pertenece a lo que muestra esta pantalla; si no, 404. */
    abstract protected function citaPropia(int $citaId): Cita;

    public function noSePresento(int $citaId): void
    {
        $cita = $this->citaPropia($citaId);
        $this->authorize('update', $cita);
        $this->resetErrorBag();

        app(MarcarNoSePresento::class)($cita);
        session()->now('estado', "{$cita->orden->paciente->nombre_completo} no se presentó. Puede volver a agendar los exámenes cuando quiera.");
    }
}
