<?php

namespace App\Models\Catalogos;

/**
 * Nivel educativo (catálogo interno, opcional en el registro).
 */
class NivelEducativo extends Catalogo
{
    protected $table = 'niveles_educativos';

    protected $fillable = ['codigo', 'nombre', 'orden', 'activo'];
}
