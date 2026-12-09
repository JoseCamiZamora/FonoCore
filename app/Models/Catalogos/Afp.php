<?php

namespace App\Models\Catalogos;

/**
 * Administradoras de fondos de pensiones.
 */
class Afp extends CatalogoOficial
{
    protected $table = 'afp';

    protected $fillable = ['codigo', 'nombre', 'nit', 'activo'];
}
