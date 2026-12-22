<?php

namespace App\Actions\Frases;

use App\Models\FraseGuardada;

/** Borra una frase guardada (HC-F5-08). Las historias que la usaron no cambian: llevan su propia copia del texto. */
class EliminarFrase
{
    public function __invoke(FraseGuardada $frase): void
    {
        $frase->delete();
    }
}
