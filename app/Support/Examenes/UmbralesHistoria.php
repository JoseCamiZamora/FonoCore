<?php

namespace App\Support\Examenes;

use App\Domain\Audiometria\Audiometria;
use App\Domain\Audiometria\Oido;
use App\Domain\Audiometria\Parametros;
use App\Models\Examen;
use App\Models\UmbralAudiometria;

/**
 * Umbrales de vía aérea de una historia (HC-F3-03): cómo los escribe la pantalla, cómo se validan y cómo se guardan
 * en audiometria_umbrales. Lo usan la pantalla y las Acciones, igual que RevisionRespuestas con los campos.
 *
 * En la pantalla cada celda es ['db' => '25', 'modo' => 'normal' | 'enmascarado' | 'no_respuesta']. Ya validados,
 * oído => frecuencia => ['db' => int|null, 'enmascarado' => bool, 'no_respuesta' => bool], solo las celdas con dato.
 *
 * @phpstan-type Umbral array{db: int|null, enmascarado: bool, no_respuesta: bool}
 * @phpstan-type Umbrales array<string, array<int, Umbral>>
 */
final class UmbralesHistoria
{
    public const VIA = 'aerea';

    public const NORMAL = 'normal';

    public const ENMASCARADO = 'enmascarado';

    public const NO_RESPUESTA = 'no_respuesta';

    /**
     * Las celdas de la pantalla, con lo guardado en el examen.
     *
     * @return array<string, array<int, array{db: string, modo: string}>>
     */
    public static function formulario(Examen $examen, Parametros $p): array
    {
        $guardados = self::deExamen($examen);
        $celdas = [];

        foreach (Oido::cases() as $oido) {
            foreach ($p->frecuencias as $frecuencia) {
                if (! isset($guardados[$oido->value][$frecuencia])) {
                    $celdas[$oido->value][$frecuencia] = ['db' => '', 'modo' => self::NORMAL];

                    continue;
                }

                $umbral = $guardados[$oido->value][$frecuencia];
                $celdas[$oido->value][$frecuencia] = [
                    'db' => $umbral['db'] === null ? '' : (string) $umbral['db'],
                    'modo' => match (true) {
                        $umbral['no_respuesta'] => self::NO_RESPUESTA,
                        $umbral['enmascarado'] => self::ENMASCARADO,
                        default => self::NORMAL,
                    },
                ];
            }
        }

        return $celdas;
    }

    /**
     * Los umbrales guardados de un examen.
     *
     * @return Umbrales
     */
    public static function deExamen(Examen $examen): array
    {
        $umbrales = [];

        foreach ($examen->umbrales()->where('via', self::VIA)->orderBy('id')->get() as $fila) {
            $umbrales[$fila->oido][$fila->frecuencia] = ['db' => $fila->db, 'enmascarado' => $fila->enmascarado, 'no_respuesta' => $fila->no_respuesta];
        }

        return $umbrales;
    }

    /**
     * Separa lo que se puede guardar de lo que está mal escrito. Una celda vacía no es un error (en el borrador).
     *
     * @param  array<array-key, mixed>  $celdas
     * @return array{0: Umbrales, 1: array<string, list<string>>} Válidos y errores ("umbrales.derecho.4000")
     */
    public static function validar(array $celdas, Parametros $p): array
    {
        $validos = [];
        $errores = [];

        foreach (Oido::cases() as $oido) {
            foreach ($p->frecuencias as $frecuencia) {
                $celda = $celdas[$oido->value][$frecuencia] ?? [];
                $modo = is_array($celda) ? ($celda['modo'] ?? self::NORMAL) : self::NORMAL;
                $texto = is_array($celda) && is_scalar($celda['db'] ?? null) ? trim((string) $celda['db']) : '';

                if ($modo === self::NO_RESPUESTA) {
                    $validos[$oido->value][$frecuencia] = ['db' => null, 'enmascarado' => false, 'no_respuesta' => true];

                    continue;
                }

                if ($texto === '') {
                    continue;
                }

                $db = filter_var($texto, FILTER_VALIDATE_INT);

                if ($db === false || $db < $p->dbMinimo || $db > $p->dbMaximo || ($db - $p->dbMinimo) % $p->pasoDb !== 0 || ! in_array($modo, [self::NORMAL, self::ENMASCARADO], true)) {
                    $errores["umbrales.{$oido->value}.{$frecuencia}"] = ["{$oido->etiqueta()}, {$frecuencia} Hz: use un valor de {$p->dbMinimo} a {$p->dbMaximo}, de {$p->pasoDb} en {$p->pasoDb}."];

                    continue;
                }

                $validos[$oido->value][$frecuencia] = ['db' => $db, 'enmascarado' => $modo === self::ENMASCARADO, 'no_respuesta' => false];
            }
        }

        return [$validos, $errores];
    }

    /**
     * Las frecuencias sin dato, que impiden cerrar.
     *
     * @param  Umbrales  $validos
     * @return array<string, list<string>>
     */
    public static function faltantes(array $validos, Parametros $p): array
    {
        $faltan = [];

        foreach (Oido::cases() as $oido) {
            foreach ($p->frecuencias as $frecuencia) {
                if (! isset($validos[$oido->value][$frecuencia])) {
                    $faltan["umbrales.{$oido->value}.{$frecuencia}"] = ["Falta el umbral: {$oido->etiqueta()}, {$frecuencia} Hz."];
                }
            }
        }

        return $faltan;
    }

    /**
     * Deja en audiometria_umbrales exactamente estos umbrales. Devuelve si cambió algo.
     *
     * @param  Umbrales  $validos
     */
    public static function guardar(Examen $examen, array $validos): bool
    {
        $actuales = $examen->umbrales()->where('via', self::VIA)->get()->keyBy(fn (UmbralAudiometria $u) => "{$u->oido}.{$u->frecuencia}");
        $cambio = false;

        foreach ($validos as $oido => $frecuencias) {
            foreach ($frecuencias as $frecuencia => $umbral) {
                $fila = $actuales->pull("{$oido}.{$frecuencia}") ?? new UmbralAudiometria(['oido' => $oido, 'via' => self::VIA, 'frecuencia' => $frecuencia]);
                $fila->fill($umbral);

                if (! $fila->exists || $fila->isDirty()) {
                    $examen->umbrales()->save($fila);
                    $cambio = true;
                }
            }
        }

        foreach ($actuales as $sobra) {
            $sobra->delete();
            $cambio = true;
        }

        return $cambio;
    }

    /** @param  Umbrales  $validos */
    public static function audiometria(array $validos, Parametros $p): Audiometria
    {
        $datos = [];

        foreach ($validos as $oido => $frecuencias) {
            foreach ($frecuencias as $frecuencia => $umbral) {
                $datos[$oido][$frecuencia] = $umbral['no_respuesta'] ? Audiometria::NO_RESPUESTA : $umbral['db'];
            }
        }

        return Audiometria::desde($datos, $p);
    }
}
