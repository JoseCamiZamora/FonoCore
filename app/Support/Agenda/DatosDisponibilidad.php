<?php

namespace App\Support\Agenda;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Limpieza y reglas de un espacio de disponibilidad (HC-F2-01), en un solo lugar. Las usan las Acciones.
 */
final class DatosDisponibilidad
{
    /**
     * Valida y devuelve los espacios que salen de los datos: uno, o uno por cada día
     * marcado de la semana, desde la fecha hasta «repetir_hasta» (las dos incluidas), si se repite. Al repetir, los
     * festivos se dejan por fuera salvo que se pida incluirlos (F5-10).
     *
     * @param  array<string, mixed>  $datos  fecha, desde, hasta, duracion, repite, repetir_hasta, dias (de 1, lunes, a 7) e incluir_festivos.
     * @return non-empty-list<array{inicio: CarbonImmutable, fin: CarbonImmutable, duracion_minutos: int}>
     *
     * @throws ValidationException
     */
    public static function espacios(array $datos): array
    {
        $repite = filter_var($datos['repite'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $semanas = (int) config('clinico.repeticion_max_semanas');
        $atencion = array_map(intval(...), (array) config('clinico.dias_atencion'));

        Validator::make($datos, [
            'fecha' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'desde' => ['required', 'date_format:H:i'],
            'hasta' => ['required', 'date_format:H:i'],
            'duracion' => ['required', 'integer', 'between:'.(int) config('clinico.cita_minutos_minimo').','.(int) config('clinico.cita_minutos_maximo')],
            'repetir_hasta' => $repite ? ['bail', 'required', 'date_format:Y-m-d', 'after:fecha'] : ['nullable'],
            'dias' => $repite ? ['required', 'array'] : ['nullable'],
            'dias.*' => $repite ? ['integer', Rule::in($atencion)] : ['nullable'],
        ], [
            'fecha.after_or_equal' => 'La fecha no puede ser anterior a hoy.',
            'repetir_hasta.after' => 'Elija una fecha posterior a la del primer espacio.',
            'dias.required' => 'Marque al menos un día de la semana.',
            'dias.*' => 'Ese día no es de atención.',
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

        if (! in_array($inicio->dayOfWeekIso, $atencion, true)) {
            throw ValidationException::withMessages(['fecha' => 'Ese día no es de atención. Elija otro.']);
        }

        if ($fin <= $inicio) {
            throw ValidationException::withMessages(['hasta' => 'La hora de fin debe ser posterior a la de inicio.']);
        }

        if (Bloque::dividir($inicio, $fin, $minutos) === []) {
            throw ValidationException::withMessages(['hasta' => 'En ese horario no cabe ninguna cita. Revise las horas.']);
        }

        $dias = [$inicio->startOfDay()];

        if ($repite) {
            $ultimo = CarbonImmutable::parse((string) $datos['repetir_hasta']);

            if ($ultimo > $inicio->startOfDay()->addWeeks($semanas)) {
                throw ValidationException::withMessages(['repetir_hasta' => "Se pueden publicar hasta {$semanas} semanas de una vez."]);
            }

            $dias = self::diasEntre($inicio, $ultimo, (array) $datos['dias']);

            if ($dias === []) {
                throw ValidationException::withMessages(['dias' => 'Entre esas fechas no cae ninguno de los días marcados.']);
            }

            if (! filter_var($datos['incluir_festivos'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $dias = array_values(array_filter($dias, fn (CarbonImmutable $dia) => FestivosColombia::nombre($dia) === null));
            }

            if ($dias === []) {
                throw ValidationException::withMessages(['dias' => 'Todos los días marcados entre esas fechas son festivos.']);
            }
        }

        $espacios = array_map(fn (CarbonImmutable $dia) => [
            'inicio' => $dia->setTimeFrom($inicio),
            'fin' => $dia->setTimeFrom($fin),
            'duracion_minutos' => $minutos,
        ], $dias);

        if ($espacios[0]['fin']->isPast()) {
            throw ValidationException::withMessages(['hasta' => 'Ese horario ya pasó.']);
        }

        return $espacios;
    }

    /**
     * Los días entre dos fechas (las dos incluidas) que caen en los días de la semana dados.
     *
     * @param  array<array-key, int|string>  $diasSemana  De 1 (lunes) a 7 (domingo).
     * @return list<CarbonImmutable>
     */
    public static function diasEntre(CarbonImmutable $desde, CarbonImmutable $hasta, array $diasSemana): array
    {
        $diasSemana = array_map(intval(...), $diasSemana);
        $dias = [];

        for ($dia = $desde->startOfDay(); $dia <= $hasta; $dia = $dia->addDay()) {
            if (in_array($dia->dayOfWeekIso, $diasSemana, true)) {
                $dias[] = $dia;
            }
        }

        return $dias;
    }
}
