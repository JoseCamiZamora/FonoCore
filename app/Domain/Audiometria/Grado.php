<?php

namespace App\Domain\Audiometria;

/** Valor de una escala con su grado (SAL, ELI) y por qué salió así. */
final readonly class Grado
{
    public function __construct(
        public float $valor,
        public string $grado,
        public string $descripcion,
        public string $detalle,
    ) {}

    /**
     * El primer grado cuyo "hasta" alcanza el valor; si ninguno, el último.
     *
     * @param  list<array{grado: string, hasta: int|float|null, descripcion: string}>  $grados
     */
    public static function de(float $valor, array $grados, string $detalle): self
    {
        foreach ($grados as $grado) {
            if ($grado['hasta'] === null || $valor <= $grado['hasta']) {
                return new self($valor, $grado['grado'], $grado['descripcion'], $detalle);
            }
        }

        $ultimo = $grados[array_key_last($grados)];

        return new self($valor, $ultimo['grado'], $ultimo['descripcion'], $detalle);
    }
}
