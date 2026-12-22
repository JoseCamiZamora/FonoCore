<?php

namespace App\Livewire;

use App\Actions\Examenes\IniciarExamen;
use App\Enums\Permiso;
use App\Models\Cita;
use App\Models\Profesional;

/** Abrir la historia de un examen de una cita propia, como lo hace la agenda: desde Inicio y al cerrar otra historia. */
trait AbreHistorias
{
    public function abrirHistoria(int $citaId, int $examenId): void
    {
        $profesional = $this->profesional() ?? abort(403);
        $examen = Cita::where('profesional_id', $profesional->id)->findOrFail($citaId)->examenes->firstWhere('id', $examenId) ?? abort(404);
        $this->authorize('diligenciar', $examen);

        app(IniciarExamen::class)($examen, $profesional);
        $this->redirectRoute('hc.diligenciar', $examen, navigate: true);
    }

    private function profesional(): ?Profesional
    {
        $usuario = auth()->user();

        return $usuario?->can(Permiso::DiligenciarHistoriaClinica->value) ? $usuario->profesional : null;
    }
}
