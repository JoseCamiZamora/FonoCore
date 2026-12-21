<?php

namespace App\Livewire\Registro\Pacientes;

use App\Models\Paciente;
use App\Support\Pacientes\HistorialPaciente;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Pestañas del perfil del paciente que solo muestran (decisión del 21 dic 2026): Historial, Historias clínicas y
 * Documentos. Lo clínico lo filtra HistorialPaciente por permiso; esta pantalla no cambia nada.
 */
class PerfilPaciente extends Component
{
    #[Locked]
    public Paciente $paciente;

    /** "historial", "historias" o "documentos". */
    #[Locked]
    public string $seccion = 'historial';

    /** Cuántos renglones del historial se ven; «Ver más» suma otros tantos. */
    public int $mostrar = 0;

    public function mount(Paciente $paciente, string $seccion = 'historial'): void
    {
        $this->authorize('view', $paciente);
        $this->paciente = $paciente;
        $this->seccion = in_array($seccion, ['historial', 'historias', 'documentos'], true) ? $seccion : 'historial';
        $this->mostrar = (int) config('registro.perfil.eventos_por_pagina');
    }

    public function verMas(): void
    {
        $this->mostrar += (int) config('registro.perfil.eventos_por_pagina');
    }

    public function render(): View
    {
        $this->authorize('view', $this->paciente);
        $historial = new HistorialPaciente($this->paciente, auth()->user() ?? abort(403));

        return view('livewire.registro.pacientes.perfil-paciente', [
            'historial' => $historial,
            'eventos' => $this->seccion === 'historial' ? $historial->eventos() : collect(),
        ]);
    }
}
