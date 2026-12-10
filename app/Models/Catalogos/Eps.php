<?php

namespace App\Models\Catalogos;

/**
 * Entidades promotoras de salud.
 */
class Eps extends CatalogoOficial
{
    protected $table = 'eps';

    protected $fillable = ['codigo', 'nombre', 'nit', 'activo'];
}
