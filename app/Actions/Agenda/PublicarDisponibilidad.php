<?php

namespace App\Actions\Agenda;

use App\Models\Disponibilidad;
use App\Models\Profesional;
use App\Support\Agenda\DatosDisponibilidad;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publica un espacio de atención, o uno por cada día marcado si se repite (HC-F2-01). Si alguno se cruza
 * con otro ya publicado, no se publica ninguno y se dice en qué fechas está el cruce.
 */
class PublicarDisponibilidad
{
    /** Fechas con cruce que se nombran en el mensaje; de las demás se dice cuántas son. */
    private const FECHAS_EN_MENSAJE = 6;

    /**
     * @param  array<string, mixed>  $datos
     * @return Collection<int, Disponibilidad>
     *
     * @throws ValidationException
     */
    public function __invoke(Profesional $profesional, array $datos): Collection
    {
        $espacios = DatosDisponibilidad::espacios($datos);

        return DB::transaction(function () use ($profesional, $espacios) {
            // Bloquear a la profesional pone en fila los cambios de su agenda: aquí, al agendar y al reprogramar.
            Profesional::whereKey($profesional->id)->lockForUpdate()->firstOrFail();

            // Una sola consulta para todo el rango: al repetir pueden ser más de cien espacios.
            $publicados = Disponibilidad::where('profesional_id', $profesional->id)
                ->entre($espacios[0]['inicio'], $espacios[count($espacios) - 1]['fin'])
                ->get();

            $cruces = collect($espacios)->filter(fn (array $e) => $publicados->contains(
                fn (Disponibilidad $d) => $d->inicio < $e['fin'] && $d->fin > $e['inicio']
            ));

            if ($cruces->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'desde' => 'Ya tiene un espacio publicado que se cruza con este horario: '
                        .$cruces->take(self::FECHAS_EN_MENSAJE)->map(fn (array $e) => $e['inicio']->format('d/m/Y'))->implode(', ')
                        .($cruces->count() > self::FECHAS_EN_MENSAJE ? ' y '.($cruces->count() - self::FECHAS_EN_MENSAJE).' más' : '').'.',
                ]);
            }

            return collect($espacios)->map(function (array $espacio) use ($profesional) {
                $disponibilidad = new Disponibilidad($espacio);
                $disponibilidad->profesional()->associate($profesional);
                $disponibilidad->save();

                return $disponibilidad;
            });
        });
    }
}
