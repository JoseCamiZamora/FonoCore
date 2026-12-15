<?php

namespace App\Support\Examenes;

use App\Enums\OrigenDiagnostico;
use App\Enums\TipoDiagnostico;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Cie11;
use App\Models\Diagnostico;
use App\Models\Examen;
use Carbon\CarbonImmutable;

/**
 * Diagnósticos de una historia (HC-F3-04): cómo los escribe la pantalla, cómo se validan y cómo se guardan en
 * diagnosticos. La primera fila es el principal y siempre existe.
 *
 * Codificación dual (CLAUDE.md §4): CIE-11 siempre; CIE-10 se exige mientras dure la transición
 * (config clinico.cie10_hasta), contada desde el día en que se abrió la historia.
 *
 * En la pantalla cada fila es ['cie11_id' => '12', 'cie10_id' => '', 'tipo' => '', 'origen' => '', 'observaciones' => ''].
 *
 * @phpstan-type Fila array{cie11_id: int|null, cie10_id: int|null, tipo: string|null, origen: string|null, observaciones: string|null}
 */
final class DiagnosticosHistoria
{
    public const MAX_OBSERVACIONES = 1000;

    private const CAMPOS = ['cie11_id', 'cie10_id', 'tipo', 'origen', 'observaciones'];

    /** @return array{cie11_id: string, cie10_id: string, tipo: string, origen: string, observaciones: string} */
    public static function filaVacia(): array
    {
        return ['cie11_id' => '', 'cie10_id' => '', 'tipo' => '', 'origen' => '', 'observaciones' => ''];
    }

    /** @return list<array{cie11_id: string, cie10_id: string, tipo: string, origen: string, observaciones: string}> */
    public static function formulario(Examen $examen): array
    {
        $filas = $examen->diagnosticos()->get()->map(fn (Diagnostico $d) => [
            'cie11_id' => (string) $d->cie11_id,
            'cie10_id' => (string) $d->cie10_id,
            'tipo' => $d->tipo->value ?? '',
            'origen' => $d->origen->value ?? '',
            'observaciones' => (string) $d->observaciones,
        ])->all();

        return $filas === [] ? [self::filaVacia()] : array_values($filas);
    }

    /** Mientras dure la transición se pide también la CIE-10. */
    public static function pideCie10(Examen $examen): bool
    {
        $dia = ($examen->iniciado_en ?? CarbonImmutable::now())->timezone(config('app.timezone'))->startOfDay();

        return $dia->lte(CarbonImmutable::parse((string) config('clinico.cie10_hasta'), config('app.timezone'))->startOfDay());
    }

    /**
     * Separa lo que se puede guardar de lo que está mal. Las filas vacías se descartan, salvo la principal.
     *
     * @param  array<array-key, mixed>  $filas
     * @return array{0: array<int, Fila>, 1: array<string, list<string>>} Válidas por índice de la pantalla, y errores ("diagnosticos.1.cie10_id")
     */
    public static function validar(array $filas, Examen $examen): array
    {
        $guardados = $examen->diagnosticos()->get(['cie11_id', 'cie10_id']);
        $validas = [];
        $errores = [];
        $maximo = (int) config('clinico.diagnosticos_maximo');

        foreach (array_values($filas) as $i => $fila) {
            $fila = is_array($fila) ? $fila : [];
            $limpia = array_map(fn (string $c) => is_scalar($fila[$c] ?? null) ? trim((string) $fila[$c]) : '', array_combine(self::CAMPOS, self::CAMPOS));

            if ($i > 0 && implode('', $limpia) === '') {
                continue;
            }

            if ($i >= $maximo) {
                $errores["diagnosticos.{$i}"] = ["Se admiten hasta {$maximo} diagnósticos."];

                continue;
            }

            $valida = ['cie11_id' => null, 'cie10_id' => null, 'tipo' => null, 'origen' => null, 'observaciones' => null];

            foreach (['cie11_id' => Cie11::class, 'cie10_id' => Cie10::class] as $campo => $modelo) {
                if ($limpia[$campo] === '') {
                    continue;
                }

                $id = filter_var($limpia[$campo], FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
                $usable = $id !== null && ($guardados->contains($campo, $id) || $modelo::activos()->whereKey($id)->exists());

                $usable
                    ? $valida[$campo] = $id
                    : $errores["diagnosticos.{$i}.{$campo}"] = ['Ese código ya no se puede usar. Búsquelo de nuevo.'];
            }

            foreach (['tipo' => TipoDiagnostico::class, 'origen' => OrigenDiagnostico::class] as $campo => $enum) {
                if ($limpia[$campo] !== '') {
                    $enum::tryFrom($limpia[$campo]) !== null
                        ? $valida[$campo] = $limpia[$campo]
                        : $errores["diagnosticos.{$i}.{$campo}"] = ['Elija una de las opciones.'];
                }
            }

            if ($limpia['observaciones'] !== '') {
                mb_strlen($limpia['observaciones']) <= self::MAX_OBSERVACIONES
                    ? $valida['observaciones'] = $limpia['observaciones']
                    : $errores["diagnosticos.{$i}.observaciones"] = ['Las observaciones admiten hasta '.self::MAX_OBSERVACIONES.' caracteres.'];
            }

            $validas[$i] = $valida;
        }

        return [$validas, $errores];
    }

    /**
     * Lo que falta para cerrar: el principal y, en cada diagnóstico, la CIE-11 (y la CIE-10 en la transición).
     *
     * @param  array<int, Fila>  $validas
     * @return array<string, list<string>>
     */
    public static function faltantes(array $validas, Examen $examen): array
    {
        $faltan = [];
        $pideCie10 = self::pideCie10($examen);

        foreach ($validas === [] ? [0 => null] : $validas as $i => $fila) {
            $cual = $i === 0 ? 'del diagnóstico principal' : 'del diagnóstico '.($i + 1);

            if (($fila['cie11_id'] ?? null) === null) {
                $faltan["diagnosticos.{$i}.cie11_id"] = ["Falta el código CIE-11 {$cual}."];
            }

            if ($pideCie10 && ($fila['cie10_id'] ?? null) === null) {
                $faltan["diagnosticos.{$i}.cie10_id"] = ["Falta el código CIE-10 {$cual}."];
            }
        }

        return $faltan;
    }

    /**
     * Deja en diagnosticos exactamente estas filas, en orden. Devuelve si cambió algo.
     *
     * @param  array<int, Fila>  $validas
     */
    public static function guardar(Examen $examen, array $validas): bool
    {
        $nuevas = array_values(array_filter($validas, fn (array $f) => array_filter($f, fn ($v) => $v !== null) !== []));
        $actuales = $examen->diagnosticos()->get();
        $comoEstan = $actuales->map(fn (Diagnostico $d) => [
            'cie11_id' => $d->cie11_id, 'cie10_id' => $d->cie10_id, 'tipo' => $d->tipo?->value, 'origen' => $d->origen?->value, 'observaciones' => $d->observaciones,
        ])->all();

        if ($comoEstan === $nuevas) {
            return false;
        }

        $actuales->each(fn (Diagnostico $d) => $d->delete());

        foreach ($nuevas as $posicion => $fila) {
            $examen->diagnosticos()->create(['posicion' => $posicion + 1] + $fila);
        }

        return true;
    }
}
