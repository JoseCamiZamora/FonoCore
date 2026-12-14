<?php

namespace App\Actions\Agenda;

use App\Models\Cita;
use App\Models\Profesional;
use App\Support\Agenda\Bloque;
use App\Support\Agenda\BloquesLibres;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Toma un bloque libre de una profesional sin que otra persona lo tome a la vez (HC-F2-01). La comparten
 * AgendarExamenes y ReprogramarCita.
 *
 * Bloquea la fila de la profesional, comprueba que el bloque siga libre y guarda. Si aun así dos citas
 * llegaran a cruzarse, la restricción citas_sin_cruces de la base lo impide y el error vuelve como validación.
 */
abstract class ReservaBloque
{
    private const VIOLACION_DE_EXCLUSION = '23P01';

    /**
     * @param  Closure(Bloque): Cita  $guardar
     *
     * @throws ValidationException
     */
    protected function reservar(Profesional $profesional, CarbonImmutable $inicio, ?Cita $moviendo, Closure $guardar): Cita
    {
        try {
            return DB::transaction(function () use ($profesional, $inicio, $moviendo, $guardar) {
                $vigente = Profesional::whereKey($profesional->id)->lockForUpdate()->firstOrFail();

                if (! $vigente->activo || ! $vigente->usuario->activo) {
                    throw ValidationException::withMessages(['profesional' => 'Esa profesional ya no recibe citas. Elija otra.']);
                }

                $bloque = BloquesLibres::queEmpieza($vigente, $inicio, $moviendo) ?? throw $this->ocupado();

                return $guardar($bloque);
            });
        } catch (QueryException $e) {
            throw $e->getCode() === self::VIOLACION_DE_EXCLUSION ? $this->ocupado() : $e;
        }
    }

    private function ocupado(): ValidationException
    {
        return ValidationException::withMessages(['inicio' => 'Esa hora ya no está libre. Elija otra.']);
    }
}
