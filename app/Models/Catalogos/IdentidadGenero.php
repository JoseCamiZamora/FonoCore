<?php

namespace App\Models\Catalogos;

/**
 * Identidad de género (catálogo interno, opcional en el registro).
 */
class IdentidadGenero extends Catalogo
{
    protected $table = 'identidades_genero';

    protected $fillable = ['codigo', 'nombre', 'orden', 'activo'];
}
