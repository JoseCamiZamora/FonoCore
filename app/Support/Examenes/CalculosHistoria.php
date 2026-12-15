<?php

namespace App\Support\Examenes;

use App\Domain\Audiometria\Calculadora;
use App\Domain\Audiometria\Comparacion;
use App\Domain\Audiometria\Grado;
use App\Domain\Audiometria\Oido;
use App\Domain\Audiometria\Parametros;
use App\Domain\Plantillas\Plantilla;
use App\Domain\Plantillas\Sugerencia;
use App\Domain\Plantillas\Widget;
use App\Domain\Voz\CalculadoraVhi10;
use App\Models\AudiometriaBase;
use App\Models\Examen;
use App\Models\SugerenciaClinica;
use Carbon\CarbonImmutable;

/**
 * Lleva los cálculos de audiometría (App\Domain\Audiometria) a una historia (HC-F3-03): busca la audiometría base
 * vigente del trabajador, si esta es la de confirmación de un CUAT, su edad y su sexo, y devuelve los resultados
 * listos para mostrar y para guardar al cerrar, con la sugerencia de cada regla.
 *
 * Es audiometría de confirmación si la última historia cerrada del trabajador después de su base vigente quedó
 * con CUAT (decisión del 14 de diciembre de 2026: CUAP solo si una segunda audiometría confirma el cambio).
 *
 * Con una plantilla de Voz (HC-F4-01), los cálculos son los del VHI-10.
 *
 * @phpstan-import-type Umbrales from UmbralesHistoria
 *
 * @phpstan-type Calculos array{
 *     simulados: bool,
 *     oidos: array<string, array{pta: float|null, sal: array{valor: float, grado: string, descripcion: string, detalle: string}|null, eli: array{valor: float, grado: string, descripcion: string, detalle: string}|null, larsen: array{grado: string, detalle: string}|null}>,
 *     base: array{examen_id: int, fecha: string, umbrales: Umbrales}|null,
 *     confirma: array{examen_id: int, fecha: string}|null,
 *     comparada: bool,
 *     cambios: list<array{oido: string, frecuencia: int, base: int, diferencia: int, no_respuesta: bool}>,
 * }
 * @phpstan-type CalculosVoz array{simulados: bool, vhi10: array{total: int, respondidas: int, dominios: array<string, array{puntaje: int, maximo: int}>, corte: int}}
 * @phpstan-type Sugerido array{valor: string|null, detalle: string}
 */
final class CalculosHistoria
{
    /**
     * Los cálculos y las sugerencias que correspondan a los componentes de la plantilla.
     *
     * @param  array{umbrales?: Umbrales, vhi10?: array<int, int>, ...}  $datos  Lo válido de los componentes (WidgetsHistoria)
     * @return array{calculos: Calculos|CalculosVoz|null, sugerencias: array<string, Sugerido>}
     */
    public static function para(Plantilla $plantilla, Examen $examen, array $datos): array
    {
        return match (true) {
            $plantilla->tiene(Widget::Umbrales) => self::de($examen, $datos['umbrales'] ?? [], ParametrosClinicos::audiometria()),
            $plantilla->tiene(Widget::Vhi10) => self::vhi10($plantilla, $datos['vhi10'] ?? []),
            default => ['calculos' => null, 'sugerencias' => []],
        };
    }

    /**
     * El VHI-10 solo sugiere su propia interpretación, no el resultado de la evaluación (decisión del 15 de
     * diciembre de 2026).
     *
     * @param  array<int, int>  $respuestas
     * @return array{calculos: CalculosVoz, sugerencias: array<string, Sugerido>}
     */
    private static function vhi10(Plantilla $plantilla, array $respuestas): array
    {
        $p = ParametrosClinicos::vhi10();
        $r = CalculadoraVhi10::calcular($respuestas, Vhi10Historia::dominios($plantilla), $p);

        return [
            'calculos' => [
                'simulados' => $p->simulados,
                'vhi10' => ['total' => $r['total'], 'respondidas' => $r['respondidas'], 'dominios' => $r['dominios'], 'corte' => $p->corte],
            ],
            'sugerencias' => [
                Sugerencia::InterpretacionVhi10->value => ['valor' => $r['interpretacion']?->value, 'detalle' => $r['detalle']],
            ],
        ];
    }

    /**
     * @param  Umbrales  $umbrales  Los de la pantalla, ya validados
     * @return array{calculos: Calculos, sugerencias: array<string, Sugerido>}
     */
    public static function de(Examen $examen, array $umbrales, Parametros $p): array
    {
        $paciente = $examen->orden->paciente;
        $base = AudiometriaBase::vigenteDe($paciente->id);
        $umbralesBase = $base === null ? null : UmbralesHistoria::deExamen($base->examen);
        $confirma = $base === null ? null : self::cuatPorConfirmar($examen, $base);
        $actual = UmbralesHistoria::audiometria($umbrales, $p);
        $dia = ($examen->iniciado_en ?? CarbonImmutable::now())->timezone(config('app.timezone'));

        $r = Calculadora::calcular(
            $actual,
            $umbralesBase === null ? null : UmbralesHistoria::audiometria($umbralesBase, $p),
            $p,
            $paciente->edad($dia->startOfDay()),
            $paciente->sexo?->codigo,
            esConfirmacion: $confirma !== null,
        );

        $oidos = [];
        foreach ($r['oidos'] as $oido => $calculo) {
            $oidos[$oido] = [
                'pta' => $calculo['pta'],
                'sal' => self::grado($calculo['sal']),
                'eli' => self::grado($calculo['eli']),
                'larsen' => $calculo['larsen'],
            ];
        }

        $completa = array_reduce(Oido::cases(), fn (bool $sigue, Oido $o) => $sigue && $actual->de($o, $p->frecuenciasComparacion) !== null, true);
        $comparacion = $base === null || $completa ? $r['comparacion'] : null;
        $faltan = 'Faltan umbrales para sugerir.';

        $sugerencias = [];
        foreach (Oido::cases() as $oido) {
            $clasificacion = $r['oidos'][$oido->value]['clasificacion'];
            $regla = $oido === Oido::Derecho ? Sugerencia::ClasificacionDerecho : Sugerencia::ClasificacionIzquierdo;
            $sugerencias[$regla->value] = ['valor' => $clasificacion['clasificacion']->value ?? null, 'detalle' => $clasificacion['detalle'] ?? $faltan];
        }

        $sugerencias[Sugerencia::Interpretacion->value] = $r['interpretacion'] === null
            ? ['valor' => null, 'detalle' => $faltan]
            : ['valor' => $r['interpretacion']->value, 'detalle' => 'Según la clasificación de cada oído.'];
        $sugerencias[Sugerencia::ComparacionBase->value] = $comparacion === null
            ? ['valor' => null, 'detalle' => $faltan]
            : ['valor' => $comparacion['comparacion']->value, 'detalle' => $comparacion['detalle']];
        $sugerencias[Sugerencia::NuevaBase->value] = $comparacion === null
            ? ['valor' => null, 'detalle' => $faltan]
            : ['valor' => $comparacion['proponerComoBase'] ? 'si' : 'no', 'detalle' => self::porQueBase($comparacion['comparacion'])];

        return [
            'calculos' => [
                'simulados' => $r['simulados'],
                'oidos' => $oidos,
                'base' => $base === null ? null : ['examen_id' => $base->examen_id, 'fecha' => self::fecha($base->examen->cerrado_en ?? $base->vigente_desde), 'umbrales' => $umbralesBase],
                'confirma' => $confirma,
                'comparada' => $base !== null && $comparacion !== null,
                'cambios' => array_map(fn (array $c) => [
                    'oido' => $c['oido']->value,
                    'frecuencia' => $c['frecuencia'],
                    'base' => $c['base'],
                    'diferencia' => $c['diferencia'],
                    'no_respuesta' => $actual->sinRespuesta($c['oido'], $c['frecuencia']),
                ], $comparacion['cambios'] ?? []),
            ],
            'sugerencias' => $sugerencias,
        ];
    }

    /**
     * La historia cerrada anterior, si quedó con CUAT después de la base vigente.
     *
     * @return array{examen_id: int, fecha: string}|null
     */
    private static function cuatPorConfirmar(Examen $examen, AudiometriaBase $base): ?array
    {
        $ultima = SugerenciaClinica::query()
            ->select('sugerencias_clinicas.*', 'examenes.cerrado_en as examen_cerrado_en')
            ->join('examenes', 'examenes.id', '=', 'sugerencias_clinicas.examen_id')
            ->join('ordenes', 'ordenes.id', '=', 'examenes.orden_id')
            ->where('ordenes.paciente_id', $base->paciente_id)
            ->where('examenes.id', '<>', $examen->id)
            ->where('examenes.cerrado_en', '>', $base->vigente_desde)
            ->where('sugerencias_clinicas.regla', Sugerencia::ComparacionBase->value)
            ->orderByDesc('examenes.cerrado_en')
            ->first();

        return $ultima?->elegido === Comparacion::Cuat->value
            ? ['examen_id' => $ultima->examen_id, 'fecha' => self::fecha(CarbonImmutable::parse((string) $ultima->getAttribute('examen_cerrado_en')))]
            : null;
    }

    private static function porQueBase(Comparacion $comparacion): string
    {
        return match ($comparacion) {
            Comparacion::NoSeCompara => 'El trabajador no tiene audiometría base: esta puede serlo.',
            Comparacion::Cuap => 'La confirmación mantiene el cambio: esta pasa a ser la base.',
            Comparacion::Cuat => 'Hay un cambio por confirmar: la base sigue igual hasta la audiometría de confirmación.',
            Comparacion::SinCambios => 'Sin cambios frente a la base: la base sigue igual.',
        };
    }

    /** @return array{valor: float, grado: string, descripcion: string, detalle: string}|null */
    private static function grado(?Grado $grado): ?array
    {
        return $grado === null ? null : ['valor' => $grado->valor, 'grado' => $grado->grado, 'descripcion' => $grado->descripcion, 'detalle' => $grado->detalle];
    }

    private static function fecha(CarbonImmutable $momento): string
    {
        return $momento->timezone(config('app.timezone'))->format('d/m/Y');
    }
}
