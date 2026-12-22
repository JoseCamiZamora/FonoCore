<?php

namespace App\Support\Inicio;

use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Examen;
use App\Models\Paciente;
use App\Models\Profesional;
use App\Support\Agenda\BloquesLibres;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lo que muestra Inicio (HC-F5-06; maqueta aprobada el 17 de diciembre de 2026). Solo consultas: las acciones las hacen
 * las pantallas de siempre (agenda, historia, firma), a las que Inicio lleva.
 *
 * @phpstan-type Paso array{texto: string, ruta: string|null, examen: int|null, principal: bool}
 */
final class ResumenInicio
{
    /** @return Collection<int, Cita> Las citas de hoy de una profesional, sin las canceladas. */
    public static function citasDeHoy(Profesional $profesional): Collection
    {
        return Cita::query()
            ->with(['examenes.tipoExamen', 'orden.paciente', 'orden.consentimientos'])
            ->where('profesional_id', $profesional->id)
            ->where('estado', '!=', EstadoCita::Cancelada)
            ->entre(CarbonImmutable::today(), CarbonImmutable::tomorrow())
            ->orderBy('inicio')
            ->get();
    }

    /**
     * Citas de días anteriores que siguen con algún examen Asignado: nadie dijo si el trabajador vino (F5-11). Va hasta
     * donde llegan los pendientes (config), la más vieja primero.
     *
     * @return Collection<int, Cita>
     */
    public static function citasPorResolver(Profesional $profesional): Collection
    {
        $hoy = CarbonImmutable::today();

        return Cita::programadas()
            ->with(['examenes.tipoExamen', 'orden.paciente'])
            ->where('profesional_id', $profesional->id)
            ->where('inicio', '<', $hoy)
            ->where('inicio', '>=', $hoy->subDays((int) config('clinico.pendientes_dias')))
            ->whereHas('examenes', fn ($q) => $q->where('estado', EstadoExamen::Asignado))
            ->orderBy('inicio')
            ->get();
    }

    /** @return Collection<int, Cita> Las citas programadas de hoy que no han terminado, de todas las profesionales. */
    public static function citasQueSiguen(): Collection
    {
        return Cita::programadas()
            ->with(['examenes.tipoExamen', 'orden.paciente', 'orden.consentimientos', 'profesional.usuario'])
            ->entre(CarbonImmutable::now(), CarbonImmutable::tomorrow())
            ->orderBy('inicio')
            ->get();
    }

    /**
     * Lo que le toca hacer a la profesional con la cita: seguir la historia abierta, pedir la firma, abrir la siguiente
     * o ver las cerradas.
     *
     * @return Paso|null
     */
    public static function pasoDeLaDoctora(Cita $cita): ?array
    {
        $examenes = $cita->examenes;
        $abierto = $examenes->firstWhere('estado', EstadoExamen::EnProceso);
        $pendiente = $examenes->firstWhere('estado', EstadoExamen::Asignado);

        return match (true) {
            $abierto !== null => ['texto' => 'Continuar '.self::nombreCorto($abierto), 'ruta' => route('hc.diligenciar', $abierto), 'examen' => null, 'principal' => true],
            $cita->estado === EstadoCita::Incumplida => null,
            $pendiente !== null && ! $cita->orden->tieneConsentimiento() => ['texto' => 'Firmar', 'ruta' => self::rutaFirma($cita), 'examen' => null, 'principal' => false],
            $pendiente !== null => ['texto' => 'Abrir '.self::nombreCorto($pendiente), 'ruta' => null, 'examen' => $pendiente->id, 'principal' => false],
            ($cerrado = $examenes->firstWhere('estado', EstadoExamen::Cerrado)) !== null => ['texto' => 'Ver historia', 'ruta' => route('hc.ver', $cerrado), 'examen' => null, 'principal' => false],
            default => null,
        };
    }

    /** @return array{estado: string, color: string, firmar: bool} Cómo va la cita, para el Registrador. */
    public static function estadoParaRegistro(Cita $cita): array
    {
        return match (true) {
            $cita->examenes->contains('estado', EstadoExamen::EnProceso) => ['estado' => 'En atención', 'color' => 'blue', 'firmar' => false],
            ! $cita->orden->tieneConsentimiento() => ['estado' => $cita->orden->requiere_acompanante ? 'Firma el acompañante' : 'Falta la firma', 'color' => 'amber', 'firmar' => true],
            default => ['estado' => 'Todo listo', 'color' => 'green', 'firmar' => false],
        };
    }

    public static function rutaFirma(Cita $cita): string
    {
        return route('pacientes.ordenes.consentimiento', ['paciente' => $cita->orden->paciente_id, 'orden' => $cita->orden_id]);
    }

    /** "Tamiz" o "Voz": el nombre del examen sin lo que comparten todos. */
    public static function nombreCorto(Examen $examen): string
    {
        return ucfirst($examen->tipoExamen->codigo);
    }

    /** @return Collection<int, Examen> Historias que la profesional abrió y no ha cerrado, la más vieja primero. */
    public static function historiasSinCerrar(Profesional $profesional): Collection
    {
        return Examen::with(['tipoExamen', 'orden.paciente'])
            ->where('profesional_id', $profesional->id)
            ->where('estado', EstadoExamen::EnProceso)
            ->orderBy('iniciado_en')
            ->get();
    }

    /**
     * Los próximos días de atención de la profesional, con cuántas citas tiene y cuántas horas le quedan libres.
     *
     * @return list<array{dia: CarbonImmutable, citas: int, libres: int, publicadas: bool}>
     */
    public static function proximosDias(Profesional $profesional, int $cuantos = 2): array
    {
        $dias = [];

        foreach (self::diasDeAtencion($cuantos) as $dia) {
            $desde = $dia->startOfDay();
            $hasta = $desde->addDay();

            $dias[] = [
                'dia' => $dia,
                'citas' => Cita::programadas()->where('profesional_id', $profesional->id)->entre($desde, $hasta)->count(),
                'libres' => BloquesLibres::de($profesional, $desde, $hasta)->count(),
                'publicadas' => Disponibilidad::where('profesional_id', $profesional->id)->entre($desde, $hasta)->exists(),
            ];
        }

        return $dias;
    }

    /**
     * Las horas libres de hoy y del próximo día de atención, por profesional. Hasta tres horas por día.
     *
     * @return list<array{dia: CarbonImmutable, horas: list<string>, total: int}>
     */
    public static function horasLibres(): array
    {
        $profesionales = Profesional::queAtienden()->with('usuario')->get();
        $dias = [CarbonImmutable::today(), ...self::diasDeAtencion(1)];
        $resumen = [];

        foreach ($dias as $dia) {
            $horas = [];
            $total = 0;

            foreach ($profesionales as $profesional) {
                $bloques = BloquesLibres::de($profesional, $dia->startOfDay(), $dia->startOfDay()->addDay());
                $total += $bloques->count();

                foreach ($bloques->take(3 - count($horas)) as $bloque) {
                    $horas[] = $bloque->inicio->format('H:i').' con '.$profesional->usuario->name;
                }
            }

            $resumen[] = ['dia' => $dia, 'horas' => $horas, 'total' => $total];
        }

        return $resumen;
    }

    /**
     * Lo que el Registrador tiene pendiente, de las órdenes de los últimos días de pendientes (config).
     *
     * @return array{sin_cita: int, mas_antigua: CarbonImmutable|null, no_se_presentaron: int, incompletos: int}
     */
    public static function porResolver(): array
    {
        $desde = CarbonImmutable::today()->subDays((int) config('clinico.pendientes_dias'));
        $recientes = fn () => Examen::query()->whereHas('orden', fn ($q) => $q->where('fecha', '>=', $desde));
        $sinCita = $recientes()->whereIn('examenes.estado', [EstadoExamen::Asignado, EstadoExamen::Aplazado])->whereNull('cita_id');
        $antigua = (clone $sinCita)->join('ordenes', 'ordenes.id', '=', 'examenes.orden_id')->min('ordenes.fecha');

        return [
            'sin_cita' => $sinCita->count(),
            'mas_antigua' => $antigua === null ? null : CarbonImmutable::parse((string) $antigua),
            'no_se_presentaron' => $recientes()->where('examenes.estado', EstadoExamen::NoSePresento)->count(),
            'incompletos' => Paciente::where('registro_completo', false)->count(),
        ];
    }

    /** @return list<CarbonImmutable> Los próximos días de atención después de hoy (config clinico.dias_atencion). */
    private static function diasDeAtencion(int $cuantos): array
    {
        $atiende = array_map('intval', (array) config('clinico.dias_atencion'));
        $dias = [];

        for ($dia = CarbonImmutable::tomorrow(); count($dias) < $cuantos && $dia->lte(CarbonImmutable::today()->addDays(14)); $dia = $dia->addDay()) {
            if (in_array($dia->dayOfWeekIso, $atiende, true)) {
                $dias[] = $dia;
            }
        }

        return $dias;
    }
}
