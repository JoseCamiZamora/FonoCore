<?php

namespace App\Actions\Examenes;

use App\Enums\EstadoExamen;
use App\Models\Examen;
use Illuminate\Validation\ValidationException;

/** Bloquea el examen para escribir en su historia y comprueba que siga abierta y que nadie la guardó entretanto. */
trait HistoriaAbierta
{
    /**
     * @param  int  $revision  La que tenía la pantalla al cargar o en su último guardado.
     *
     * @throws ValidationException
     */
    private function bloquear(Examen $examen, int $revision): Examen
    {
        $vigente = Examen::whereKey($examen->id)->lockForUpdate()->firstOrFail();

        if ($vigente->estado !== EstadoExamen::EnProceso) {
            throw ValidationException::withMessages(['examen' => "Esta historia ya no se puede modificar: está en estado {$vigente->estado->etiqueta()}."]);
        }

        if ($vigente->revision !== $revision) {
            throw ValidationException::withMessages(['examen' => 'Esta historia se guardó desde otra ventana. Recargue la página para no perder esos cambios.']);
        }

        return $vigente;
    }
}
