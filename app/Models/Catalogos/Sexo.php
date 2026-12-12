<?php

namespace App\Models\Catalogos;

/**
 * Sexo biológico (tabla de referencia Sexo de SISPRO): Hombre, Mujer, Indeterminado o Intersexual.
 */
class Sexo extends CatalogoOficial
{
    protected $table = 'sexos';
}
