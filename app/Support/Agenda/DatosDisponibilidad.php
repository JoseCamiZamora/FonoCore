<?php

namespace App\Support\Agenda;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Limpieza y reglas de un espacio de disponibilidad (HC-F2-01), en un solo lugar. Las usan las Acciones.
 */
final class DatosDisponibilidad
{
    /**
     * Valida y devuelve los espacios que salen de los datos: uno, o uno por semana si se repite.
     *
     * @param  array<string, mixed>  $datos  fecha, desde, hasta, duracion, repite y repetir_hasta.
     * @return non-empty-list<array{inicio: CarbonImmutable, fin: CarbonImmutable, duracion_minutos: int}>
     *
     * @throws ValidationException
     */
    public static function espacios(array $datos): array
    {
        $repite = filter_var($datos['repite'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $semanas = (int) config('clinico.repeticion_max_semanas');

        Validator::make($datos, [
            'fecha' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'desde' => ['required', 'date_format:H:i'],
            'hasta' => ['required', 'date_format:H:i'],
            'duracion' => ['required', 'integer', 'between:'.(int) config('clinico.cita_minutos_minimo').','.(int) config('clinico.cita_minutos_maximo')],
            'repetir_hasta' => $repite ? ['bail', 'required', 'date_format:Y-m-d', 'after:fecha'] : ['nullable'],
        ], [
            'fecha.after_or_equal' => 'La fecha no puede ser anterior a hoy.',
            'repetir_hasta.after' => 'Elija una fecha posterior a la del primer espacio.',
        ], [
            'fecha' => 'fecha',
            'desde' => 'hora de inicio',
            'hasta' => 'hora de fin',
            'duracion' => 'minutos por cita',
            'repetir_hasta' => 'repetir hasta',
        ])->validate();

        $inicio = CarbonImmutable::parse("{$datos['fecha']} {$datos['desde']}");
        $fin = CarbonImmutable::parse("{$datos['fecha']} {$datos['hasta']}");
        $minutos = (int) $datos['duracion'];

        if (! in_array($inicio->dayOfWeekIso, (array) config('clinico.dias_atencion'), true)) {
            throw ValidationException::withMessages(['fecha' => 'Ese día no es de atención. Elija otro.']);
        }

        if ($fin <= $inicio) {
            throw ValidationException::withMessages(['hasta' => 'La hora de fin debe ser posterior a la de inicio.']);
        }

        if (Bloque::dividir($inicio, $fin, $minutos) === []) {
            throw ValidationException::withMessages(['hasta' => 'En ese horario no cabe ninguna cita. Revise las horas.']);
        }

        if ($fin->isPast()) {
            throw ValidationException::withMessages(['hasta' => 'Ese horario ya pasó.']);
        }

        $espacios = [['inicio' => $inicio, 'fin' => $fin, 'duracion_minutos' => $minutos]];

        if ($repite) {
            $ultimo = CarbonImmutable::parse((string) $datos['repetir_hasta'])->endOfDay();

            if ($ultimo > $inicio->addWeeks($semanas)->endOfDay()) {
                throw ValidationException::withMessages(['repetir_hasta' => "Se pueden publicar hasta {$semanas} semanas de una vez."]);
            }

            for ($n = 1; $inicio->addWeeks($n) <= $ultimo; $n++) {
                $espacios[] = ['inicio' => $inicio->addWeeks($n), 'fin' => $fin->addWeeks($n), 'duracion_minutos' => $minutos];
            }
        }

        return $espacios;
    }
}
