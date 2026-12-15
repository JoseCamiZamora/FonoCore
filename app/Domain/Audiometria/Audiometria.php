<?php

namespace App\Domain\Audiometria;

/**
 * Umbrales de vía aérea de los dos oídos, en dB HL por frecuencia. Una frecuencia sin dato es null; "no respuesta"
 * se marca aparte y, para los cálculos, vale config('clinico.audiometria.db_no_respuesta').
 */
final readonly class Audiometria
{
    public const NO_RESPUESTA = 'NR';

    /**
     * @param  array<string, array<int, int|null>>  $umbrales  oído => frecuencia => dB (null sin dato)
     * @param  array<string, list<int>>  $sinRespuesta  oído => frecuencias sin respuesta
     */
    private function __construct(
        private array $umbrales,
        private array $sinRespuesta,
    ) {}

    /**
     * @param  array<string, array<int|string, int|string|null>>  $datos  ['derecho' => [250 => 10, 4000 => 'NR'], 'izquierdo' => [...]]
     *
     * @throws UmbralesInvalidos
     */
    public static function desde(array $datos, Parametros $p): self
    {
        $umbrales = [];
        $sinRespuesta = [];

        foreach (Oido::cases() as $oido) {
            $valores = $datos[$oido->value] ?? [];
            $umbrales[$oido->value] = array_fill_keys($p->frecuencias, null);
            $sinRespuesta[$oido->value] = [];

            foreach ($valores as $frecuencia => $valor) {
                if (! in_array((int) $frecuencia, $p->frecuencias, true)) {
                    throw new UmbralesInvalidos("{$oido->etiqueta()}: {$frecuencia} Hz no se mide.");
                }

                if ($valor === self::NO_RESPUESTA) {
                    $sinRespuesta[$oido->value][] = (int) $frecuencia;
                    $umbrales[$oido->value][(int) $frecuencia] = $p->dbNoRespuesta;

                    continue;
                }

                if ($valor !== null && (! is_int($valor) || $valor < $p->dbMinimo || $valor > $p->dbMaximo || ($valor - $p->dbMinimo) % $p->pasoDb !== 0)) {
                    throw new UmbralesInvalidos("{$oido->etiqueta()}, {$frecuencia} Hz: use valores de {$p->dbMinimo} a {$p->dbMaximo}, de {$p->pasoDb} en {$p->pasoDb}.");
                }

                $umbrales[$oido->value][(int) $frecuencia] = $valor;
            }
        }

        return new self($umbrales, $sinRespuesta);
    }

    public function db(Oido $oido, int $frecuencia): ?int
    {
        return $this->umbrales[$oido->value][$frecuencia] ?? null;
    }

    /**
     * Los umbrales de esas frecuencias, o null si falta alguno.
     *
     * @param  list<int>  $frecuencias
     * @return list<int>|null
     */
    public function de(Oido $oido, array $frecuencias): ?array
    {
        $valores = array_map(fn (int $f) => $this->db($oido, $f), $frecuencias);

        return in_array(null, $valores, true) ? null : $valores;
    }

    public function sinRespuesta(Oido $oido, int $frecuencia): bool
    {
        return in_array($frecuencia, $this->sinRespuesta[$oido->value], true);
    }
}
