<?php

namespace App\Domain\Audiometria;

/**
 * Sugiere la clasificación de cada oído y la interpretación de los dos (plan §3.7). Es una sugerencia: la profesional
 * la confirma o la cambia, y queda registrado si cambió (CLAUDE.md, regla 7).
 *
 * - Normal: todas las frecuencias en el límite normal o por debajo.
 * - Normal para zona de lenguaje, con descensos: la zona de lenguaje está normal; alguna otra frecuencia no.
 * - Funcional en zona de lenguaje, con descensos: alguna frecuencia de la zona de lenguaje pasa el límite, pero su
 *   promedio no pasa el límite funcional.
 * - Hipoacusia: el promedio de la zona de lenguaje pasa el límite funcional.
 */
final class ClasificadorGatisst
{
    /** @return array{clasificacion: Clasificacion, detalle: string}|null  Null si falta algún umbral. */
    public static function oido(Audiometria $a, Oido $oido, Parametros $p): ?array
    {
        $todas = $a->de($oido, $p->frecuencias);
        $zona = $a->de($oido, $p->zonaLenguaje);

        if ($todas === null || $zona === null) {
            return null;
        }

        $limite = Escalas::numero($p->limiteNormal);
        $altas = array_values(array_filter($p->frecuencias, fn (int $f) => (int) $a->db($oido, $f) > $p->limiteNormal));
        $promedioZona = Escalas::promedio($zona);

        return match (true) {
            $altas === [] => ['clasificacion' => Clasificacion::Normal, 'detalle' => "Todas las frecuencias en {$limite} dB o menos."],
            array_intersect($altas, $p->zonaLenguaje) === [] => [
                'clasificacion' => Clasificacion::NormalZonaLenguajeConDescensos,
                'detalle' => 'Zona de lenguaje normal; descenso en '.Escalas::lista($altas).'.',
            ],
            $promedioZona <= $p->limiteFuncionalPta => [
                'clasificacion' => Clasificacion::FuncionalZonaLenguajeConDescensos,
                'detalle' => 'Descenso en '.Escalas::lista($altas).'; la zona de lenguaje promedia '.Escalas::numero($promedioZona).' dB.',
            ],
            default => [
                'clasificacion' => Clasificacion::Hipoacusia,
                'detalle' => 'La zona de lenguaje promedia '.Escalas::numero($promedioZona).' dB, más de '.Escalas::numero($p->limiteFuncionalPta).' dB.',
            ],
        };
    }

    public static function interpretacion(?Clasificacion $derecho, ?Clasificacion $izquierdo): ?Interpretacion
    {
        if ($derecho === null || $izquierdo === null) {
            return null;
        }

        $conDescenso = count(array_filter([$derecho, $izquierdo], fn (Clasificacion $c) => $c !== Clasificacion::Normal));

        return [Interpretacion::NormalBilateral, Interpretacion::DescensoUnilateral, Interpretacion::DescensoBilateral][$conDescenso];
    }
}
