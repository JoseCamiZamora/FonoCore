<?php

namespace App\Models\Catalogos;

/**
 * Países (tabla de referencia Pais de SISPRO). Se pregunta la nacionalidad solo si el documento no es colombiano.
 */
class Pais extends CatalogoOficial
{
    protected $table = 'paises';
}
