<?php

namespace App\Actions\Examenes;

use App\Enums\EstadoExamen;
use App\Models\AudiometriaBase;
use App\Models\Examen;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Deja la audiometría de un examen cerrado como la base vigente del trabajador (HC-F3-03; plan §3.7). La anterior
 * queda reemplazada, con la fecha y la que la reemplazó; nunca se borra. La llama CerrarExamen cuando la profesional
 * decide usar el examen como base, dentro de su transacción.
 */
class CambiarAudiometriaBase
{
    public function __invoke(Examen $examen): AudiometriaBase
    {
        if ($examen->estado !== EstadoExamen::Cerrado || $examen->cerrado_en === null) {
            throw new LogicException('Solo un examen cerrado puede ser la audiometría base.');
        }

        return DB::transaction(function () use ($examen) {
            $pacienteId = $examen->orden->paciente_id;
            $anterior = AudiometriaBase::where('paciente_id', $pacienteId)->where('vigente', true)->lockForUpdate()->first();

            if ($anterior !== null) {
                $anterior->forceFill(['vigente' => false, 'reemplazada_en' => $examen->cerrado_en])->save();
            }

            $nueva = new AudiometriaBase;
            $nueva->forceFill([
                'paciente_id' => $pacienteId,
                'examen_id' => $examen->id,
                'vigente' => true,
                'vigente_desde' => $examen->cerrado_en,
            ])->save();

            $anterior?->forceFill(['reemplazada_por_id' => $nueva->id])->save();

            return $nueva;
        });
    }
}
