<?php

namespace App\Actions\Agenda;

use App\Models\Disponibilidad;
use App\Models\Profesional;
use App\Support\Agenda\CrucesDisponibilidad;
use App\Support\Agenda\DatosDisponibilidad;
use App\Support\Agenda\Publicacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publica un espacio de atención, o uno por cada día marcado si se repite (HC-F2-01). Al repetir, los días que ya
 * tienen horas que se cruzan se saltan y se devuelven aparte (F5-10); si no queda ninguno por publicar, es un error.
 */
class PublicarDisponibilidad
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(Profesional $profesional, array $datos): Publicacion
    {
        $espacios = DatosDisponibilidad::espacios($datos);

        return DB::transaction(function () use ($profesional, $espacios) {
            // Bloquear a la profesional pone en fila los cambios de su agenda: aquí, al agendar y al reprogramar.
            Profesional::whereKey($profesional->id)->lockForUpdate()->firstOrFail();

            ['libres' => $libres, 'cruzados' => $cruzados] = CrucesDisponibilidad::separar($profesional, $espacios);

            if ($libres === []) {
                throw ValidationException::withMessages([
                    'desde' => 'Ya tiene un espacio publicado que se cruza con este horario: '.CrucesDisponibilidad::enumerar($cruzados).'.',
                ]);
            }

            $publicados = collect($libres)->map(function (array $espacio) use ($profesional) {
                $disponibilidad = new Disponibilidad($espacio);
                $disponibilidad->profesional()->associate($profesional);
                $disponibilidad->save();

                return $disponibilidad;
            });

            return new Publicacion($publicados, $cruzados);
        });
    }
}
