<?php

namespace App\Domain\Audiometria;

/**
 * Parámetros de los cálculos de audiometría (CLAUDE.md, regla 7: ningún punto de corte va en el código). Se
 * construyen desde config('clinico.audiometria') y se validan aquí, para que un error de escritura en la
 * configuración se vea al arrancar y no como un resultado clínico equivocado.
 *
 * Grados: lista de ['grado' => 'A', 'hasta' => 16, 'descripcion' => '...'], de menor a mayor; el último sin "hasta".
 */
final readonly class Parametros
{
    /**
     * @param  list<int>  $frecuencias
     * @param  list<int>  $frecuenciasPta
     * @param  list<int>  $frecuenciasSal
     * @param  list<array{grado: string, hasta: int|float|null, descripcion: string}>  $gradosSal
     * @param  list<array{grado: string, hasta: int|float|null, descripcion: string}>  $gradosEli
     * @param  array<string, list<array{desde: int, correccion: int|float}>>  $presbiacusia  sexo => tramos de edad
     * @param  list<int>  $larsenVecinas
     * @param  list<int>  $larsenConversacionales
     * @param  list<int>  $zonaLenguaje
     * @param  list<int>  $frecuenciasComparacion
     */
    private function __construct(
        public bool $simulados,
        public array $frecuencias,
        public int $dbMinimo,
        public int $dbMaximo,
        public int $pasoDb,
        public int $dbNoRespuesta,
        public array $frecuenciasPta,
        public array $frecuenciasSal,
        public array $gradosSal,
        public int $frecuenciaEli,
        public array $gradosEli,
        public array $presbiacusia,
        public int|float $limiteNormal,
        public int $larsenCentral,
        public array $larsenVecinas,
        public array $larsenConversacionales,
        public array $zonaLenguaje,
        public int|float $limiteFuncionalPta,
        public int|float $cambioSignificativo,
        public array $frecuenciasComparacion,
    ) {}

    /** @param  array<string, mixed>  $c  config('clinico.audiometria') */
    public static function desde(array $c): self
    {
        $frecuencias = self::frecuencias($c['frecuencias'] ?? null, 'frecuencias');
        $subconjunto = function (string $clave) use ($c, $frecuencias): array {
            $lista = self::frecuencias($c[$clave] ?? null, $clave);
            if (array_diff($lista, $frecuencias) !== []) {
                throw new ParametrosInvalidos("{$clave} usa frecuencias que no se miden.");
            }

            return $lista;
        };
        $frecuencia = function (string $clave) use ($c, $frecuencias): int {
            $valor = $c[$clave] ?? null;
            if (! is_int($valor) || ! in_array($valor, $frecuencias, true)) {
                throw new ParametrosInvalidos("{$clave} debe ser una de las frecuencias que se miden.");
            }

            return $valor;
        };

        $minimo = self::entero($c, 'db_minimo');
        $maximo = self::entero($c, 'db_maximo');
        $paso = self::entero($c, 'paso_db');

        if ($minimo >= $maximo || $paso <= 0 || ($maximo - $minimo) % $paso !== 0) {
            throw new ParametrosInvalidos('Revise db_minimo, db_maximo y paso_db.');
        }

        return new self(
            simulados: ($c['simulados'] ?? true) !== false,
            frecuencias: $frecuencias,
            dbMinimo: $minimo,
            dbMaximo: $maximo,
            pasoDb: $paso,
            dbNoRespuesta: self::entero($c, 'db_no_respuesta'),
            frecuenciasPta: $subconjunto('frecuencias_pta'),
            frecuenciasSal: $subconjunto('frecuencias_sal'),
            gradosSal: self::grados($c['grados_sal'] ?? null, 'grados_sal'),
            frecuenciaEli: $frecuencia('frecuencia_eli'),
            gradosEli: self::grados($c['grados_eli'] ?? null, 'grados_eli'),
            presbiacusia: self::presbiacusia($c['correccion_presbiacusia'] ?? null),
            limiteNormal: self::numero($c, 'limite_normal_db'),
            larsenCentral: $frecuencia('larsen_frecuencia_central'),
            larsenVecinas: $subconjunto('larsen_frecuencias_vecinas'),
            larsenConversacionales: $subconjunto('larsen_frecuencias_conversacionales'),
            zonaLenguaje: $subconjunto('zona_lenguaje'),
            limiteFuncionalPta: self::numero($c, 'limite_funcional_pta_db'),
            cambioSignificativo: self::numero($c, 'cambio_significativo_db'),
            frecuenciasComparacion: $subconjunto('frecuencias_comparacion'),
        );
    }

    /** @return list<int> */
    private static function frecuencias(mixed $lista, string $clave): array
    {
        if (! is_array($lista) || $lista === [] || ! array_is_list($lista) || array_filter($lista, fn ($f) => ! is_int($f) || $f <= 0) !== []) {
            throw new ParametrosInvalidos("{$clave} debe ser una lista de frecuencias en Hz.");
        }

        $ordenada = $lista;
        sort($ordenada);

        if ($ordenada !== $lista || count(array_unique($lista)) !== count($lista)) {
            throw new ParametrosInvalidos("{$clave} debe ir de menor a mayor, sin repetir.");
        }

        return $lista;
    }

    /** @return list<array{grado: string, hasta: int|float|null, descripcion: string}> */
    private static function grados(mixed $grados, string $clave): array
    {
        if (! is_array($grados) || $grados === []) {
            throw new ParametrosInvalidos("Faltan los {$clave}.");
        }

        $lista = [];
        $anterior = null;

        foreach (array_values($grados) as $i => $grado) {
            $hasta = $grado['hasta'] ?? null;
            $ultimo = $i === count($grados) - 1;

            if (! is_string($grado['grado'] ?? null) || ! is_string($grado['descripcion'] ?? null)
                || ($ultimo ? $hasta !== null : ! is_int($hasta) && ! is_float($hasta))
                || ($anterior !== null && $hasta !== null && $hasta <= $anterior)) {
                throw new ParametrosInvalidos("{$clave}: cada grado necesita grado, descripcion y \"hasta\" creciente; el último va sin \"hasta\".");
            }

            $anterior = $hasta;
            $lista[] = ['grado' => $grado['grado'], 'hasta' => $hasta, 'descripcion' => $grado['descripcion']];
        }

        return $lista;
    }

    /** @return array<string, list<array{desde: int, correccion: int|float}>> */
    private static function presbiacusia(mixed $tabla): array
    {
        if (! is_array($tabla) || $tabla === []) {
            throw new ParametrosInvalidos('Falta correccion_presbiacusia (por sexo).');
        }

        $limpia = [];
        foreach ($tabla as $sexo => $tramos) {
            $desde = -1;
            foreach ((array) $tramos as $tramo) {
                if (! is_int($tramo['desde'] ?? null) || $tramo['desde'] <= $desde || ! is_numeric($tramo['correccion'] ?? null)) {
                    throw new ParametrosInvalidos("correccion_presbiacusia.{$sexo}: tramos con \"desde\" creciente y \"correccion\".");
                }
                $desde = $tramo['desde'];
                $limpia[(string) $sexo][] = ['desde' => $tramo['desde'], 'correccion' => $tramo['correccion'] + 0];
            }
        }

        return $limpia;
    }

    /** @param  array<string, mixed>  $c */
    private static function entero(array $c, string $clave): int
    {
        return is_int($c[$clave] ?? null) ? $c[$clave] : throw new ParametrosInvalidos("{$clave} debe ser un número entero.");
    }

    /** @param  array<string, mixed>  $c */
    private static function numero(array $c, string $clave): int|float
    {
        return is_int($c[$clave] ?? null) || is_float($c[$clave] ?? null) ? $c[$clave] : throw new ParametrosInvalidos("{$clave} debe ser un número.");
    }
}
