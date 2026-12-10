<?php

namespace App\Models\Catalogos;

/**
 * Administradoras de riesgos laborales.
 */
class Arl extends CatalogoOficial
{
    protected $table = 'arl';

    protected $fillable = ['codigo', 'nombre', 'nit', 'activo'];
}
