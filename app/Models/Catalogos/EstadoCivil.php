<?php

namespace App\Models\Catalogos;

/**
 * Estado civil (catálogo interno, opcional en el registro).
 */
class EstadoCivil extends Catalogo
{
    protected $table = 'estados_civiles';

    protected $fillable = ['codigo', 'nombre', 'orden', 'activo'];
}
