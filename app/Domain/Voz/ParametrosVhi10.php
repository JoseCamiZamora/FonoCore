<?php

namespace App\Domain\Voz;

use InvalidArgumentException;

/**
 * Parámetros del VHI-10 (CLAUDE.md, regla 7: ningún punto de corte va en el código). Se construyen desde
 * config('clinico.vhi10') y se validan aquí.
 */
final readonly class ParametrosVhi10
{
    private function __construct(
        public bool $simulados,
        public int $corte,
    ) {}

    /** @param  array<string, mixed>  $c  config('clinico.vhi10') */
    public static function desde(array $c): self
    {
        $corte = $c['corte'] ?? null;

        if (! is_int($corte) || $corte < 0 || $corte >= CalculadoraVhi10::MAXIMO) {
            throw new InvalidArgumentException('clinico.vhi10.corte debe ser un entero de 0 a '.(CalculadoraVhi10::MAXIMO - 1).'.');
        }

        return new self(simulados: ($c['simulados'] ?? true) !== false, corte: $corte);
    }
}
