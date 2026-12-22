<?php

namespace App\Support\Agenda;

use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Models\Cita;
use App\Models\Examen;
use App\Support\Inicio\ResumenInicio;

/**
 * Lo que sigue al cerrar una historia (HC-F5-08; maqueta aprobada el 22 de diciembre de 2026): lo que falta de la misma
 * cita y la próxima cita de hoy de la profesional. Solo consulta: abrir la historia lo decide ella con un clic.
 *
 * @phpstan-import-type Paso from ResumenInicio
 */
final class QueSigue
{
    /** @return array{misma: array{cita: Cita, paso: Paso|null}|null, proxima: array{cita: Cita, paso: Paso|null}|null, sinCerrar: int} */
    public static function despuesDe(Examen $examen): array
    {
        $profesional = $examen->profesional;

        if ($profesional === null) {
            return ['misma' => null, 'proxima' => null, 'sinCerrar' => 0];
        }

        $porAtender = ResumenInicio::citasDeHoy($profesional)->filter(fn (Cita $cita) => $cita->id === $examen->cita_id
            ? self::falta($cita)
            : $cita->estado === EstadoCita::Programada && self::falta($cita));
        $misma = $porAtender->firstWhere('id', $examen->cita_id);
        $otras = $porAtender->where('id', '!=', $examen->cita_id);
        $hora = $examen->cita?->inicio;
        // Primero las que van después; si no hay, una anterior que quedó sin atender (el paciente llegó tarde).
        $proxima = ($hora === null ? null : $otras->first(fn (Cita $cita) => $cita->inicio->gte($hora))) ?? $otras->first();
        $conPaso = fn (?Cita $cita) => $cita === null ? null : ['cita' => $cita, 'paso' => ResumenInicio::pasoDeLaDoctora($cita)];

        return ['misma' => $conPaso($misma), 'proxima' => $conPaso($proxima), 'sinCerrar' => ResumenInicio::historiasSinCerrar($profesional)->count()];
    }

    /** @return string Lo que falta de la cita: "Voz" o "Tamiz auditivo y Voz" */
    public static function examenesQueFaltan(Cita $cita): string
    {
        return $cita->examenes->filter(fn (Examen $e) => self::abiertoOAsignado($e))->map(fn (Examen $e) => $e->tipoExamen->nombre)->join(', ', ' y ');
    }

    private static function falta(Cita $cita): bool
    {
        return $cita->examenes->contains(fn (Examen $e) => self::abiertoOAsignado($e));
    }

    private static function abiertoOAsignado(Examen $examen): bool
    {
        return in_array($examen->estado, [EstadoExamen::Asignado, EstadoExamen::EnProceso], true);
    }
}
