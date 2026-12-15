<?php

namespace App\Domain\Audiometria;

/**
 * PTA, SAL, ELI y Larsen por oído (plan §3.7). Devuelven null si faltan los umbrales que necesitan.
 *
 * - PTA: promedio de config frecuencias_pta.
 * - SAL: promedio de frecuencias_sal, ubicado en grados_sal.
 * - ELI: umbral en frecuencia_eli menos la corrección por presbiacusia (edad y sexo), ubicado en grados_eli.
 * - Larsen: según cuántas frecuencias pasan el límite normal: solo la central, la central y una vecina, o
 *   también las conversacionales.
 */
final class Escalas
{
    public static function pta(Audiometria $a, Oido $oido, Parametros $p): ?float
    {
        $valores = $a->de($oido, $p->frecuenciasPta);

        return $valores === null ? null : self::promedio($valores);
    }

    public static function sal(Audiometria $a, Oido $oido, Parametros $p): ?Grado
    {
        $valores = $a->de($oido, $p->frecuenciasSal);

        if ($valores === null) {
            return null;
        }

        $promedio = self::promedio($valores);

        return Grado::de($promedio, $p->gradosSal, 'Promedio de '.self::lista($p->frecuenciasSal).': '.self::numero($promedio).' dB.');
    }

    /** @param  string|null  $sexo  Clave de correccion_presbiacusia ("hombre", "mujer"); sin ella no hay ELI. */
    public static function eli(Audiometria $a, Oido $oido, Parametros $p, ?int $edad, ?string $sexo): ?Grado
    {
        $umbral = $a->db($oido, $p->frecuenciaEli);
        $tramos = $p->presbiacusia[(string) $sexo] ?? null;

        if ($umbral === null || $edad === null || $tramos === null) {
            return null;
        }

        $correccion = 0;
        foreach ($tramos as $tramo) {
            if ($edad >= $tramo['desde']) {
                $correccion = $tramo['correccion'];
            }
        }

        $valor = (float) ($umbral - $correccion);

        return Grado::de($valor, $p->gradosEli, "{$p->frecuenciaEli} Hz: {$umbral} dB, menos ".self::numero($correccion)." por edad ({$edad} años).");
    }

    /** @return array{grado: string, detalle: string}|null */
    public static function larsen(Audiometria $a, Oido $oido, Parametros $p): ?array
    {
        $vecinas = $a->de($oido, $p->larsenVecinas);
        $conversacionales = $a->de($oido, $p->larsenConversacionales);
        $central = $a->db($oido, $p->larsenCentral);

        if ($vecinas === null || $conversacionales === null || $central === null) {
            return null;
        }

        $pasa = fn (int $db) => $db > $p->limiteNormal;
        $limite = 'más de '.self::numero($p->limiteNormal).' dB';

        return match (true) {
            count(array_filter($conversacionales, $pasa)) > 0 => ['grado' => 'Grado III', 'detalle' => 'Hay descenso en frecuencias conversacionales ('.self::lista($p->larsenConversacionales)."), {$limite}."],
            $pasa($central) && count(array_filter($vecinas, $pasa)) > 0 => ['grado' => 'Grado II', 'detalle' => "Descenso en {$p->larsenCentral} Hz y en sus vecinas, {$limite}."],
            $pasa($central) => ['grado' => 'Grado I', 'detalle' => "Descenso solo en {$p->larsenCentral} Hz, {$limite}."],
            default => ['grado' => 'Normal', 'detalle' => "{$p->larsenCentral} Hz sin descenso."],
        };
    }

    /** @param  list<int>  $valores */
    public static function promedio(array $valores): float
    {
        return round(array_sum($valores) / count($valores), 1);
    }

    /** @param  list<int>  $frecuencias */
    public static function lista(array $frecuencias): string
    {
        return implode(', ', $frecuencias).' Hz';
    }

    public static function numero(int|float $n): string
    {
        return str_replace('.', ',', (string) round($n, 1));
    }
}
